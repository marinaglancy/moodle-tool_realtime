<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace realtimeplugin_phppoll;

use tool_realtime\channel;
use tool_realtime\plugin_base;

/**
 * Main class for the realtimeplugin_phppoll plugin
 *
 * @package     realtimeplugin_phppoll
 * @copyright   2020 Marina Glancy
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugin extends plugin_base {
    /** @var bool */
    protected static $initialised = false;
    /** @var string */
    const TABLENAME = 'realtimeplugin_phppoll';
    /** @var int How long events are kept before cleanup_task deletes them, in seconds */
    const EVENTS_LIFETIME = 5 * MINSECS;

    /**
     * Is the plugin setup completed
     *
     * @return bool
     */
    public function is_set_up(): bool {
        return true;
    }

    /**
     * Subscribe the current page to receive notifications about events
     *
     * @param channel $channel
     */
    public function subscribe(channel $channel): void {
        global $PAGE;
        if (($arguments = $this->prepare_subscription($channel)) === null) {
            return;
        }
        $this->init();
        $PAGE->requires->js_call_amd('realtimeplugin_phppoll/realtime', 'subscribe', $arguments);
    }

    #[\Override]
    public function register_subscription(channel $channel): ?array {
        if (($arguments = $this->prepare_subscription($channel)) === null) {
            return null;
        }
        return [
            'module' => 'realtimeplugin_phppoll/realtime',
            'init' => $this->get_init_arguments(),
            'subscribe' => $arguments,
        ];
    }

    /**
     * Register the channel in the session
     *
     * @param channel $channel
     * @return array|null the arguments of subscribe() in the JS module, null when the user does not receive events
     */
    protected function prepare_subscription(channel $channel): ?array {
        global $DB;
        if (!$this->can_subscribe()) {
            return null;
        }
        $fromid = (int)$DB->get_field_sql("SELECT max(id) FROM {" . self::TABLENAME . "}");
        $hash = $channel->get_hash();
        $this->remember_channel($hash, $fromid);
        return [$hash, $fromid];
    }

    /**
     * Remember in the session that the user receives the events of the channel
     *
     * poll.php returns only the events of the channel that were stored after $fromid. When the channel is in the
     * session already, the lower id is kept, so that a page that subscribed earlier still gets all its events.
     *
     * @param string $hash
     * @param int $fromid the id of the last stored event
     */
    protected function remember_channel(string $hash, int $fromid): void {
        global $SESSION;
        if (!isset($SESSION->realtimephppollchannels)) {
            $SESSION->realtimephppollchannels = [];
        }
        if (array_key_exists($hash, $SESSION->realtimephppollchannels)) {
            // Version 2.1.2 and older stored true.
            $known = $SESSION->realtimephppollchannels[$hash];
            $fromid = min(is_int($known) ? $known : 0, $fromid);
        }
        $SESSION->realtimephppollchannels[$hash] = $fromid;
    }

    /**
     * The requested channels, with the id after which their events are returned
     *
     * The page sends for each channel the id of the last event that it has. Events that were stored before the first
     * subscription to the channel in the session are never returned.
     *
     * @param string[] $hashes
     * @param int[] $fromids for each channel, with the same key, the id of the last event that the page has
     * @return array|null hash => event id, or null when a channel is not in the session
     */
    public function get_subscribed_channels(array $hashes, array $fromids): ?array {
        global $SESSION;
        $subscribed = $SESSION->realtimephppollchannels ?? [];
        $channels = [];
        foreach ($hashes as $key => $hash) {
            if (!array_key_exists($hash, $subscribed)) {
                return null;
            }
            $sessionid = is_int($subscribed[$hash]) ? $subscribed[$hash] : 0;
            $channels[$hash] = max($sessionid, (int)($fromids[$key] ?? 0));
        }
        return $channels;
    }

    /**
     * Intitialises realtime tool for Javascript subscriptions
     *
     */
    public function init(): void {
        global $PAGE;
        if (self::$initialised || !$this->can_subscribe()) {
            return;
        }
        self::$initialised = true;
        $PAGE->requires->js_call_amd('realtimeplugin_phppoll/realtime', 'init', $this->get_init_arguments());
    }

    /**
     * The arguments of init() in the JS module
     *
     * @return array
     */
    protected function get_init_arguments(): array {
        return [
            (new \moodle_url('/admin/tool/realtime/plugin/phppoll/poll.php'))->out(false),
            $this->get_delay_between_checks(),
            (int)round($this->get_request_timeout() * 1000),
            self::EVENTS_LIFETIME * 1000,
        ];
    }

    /**
     * Notifies all subscribers about an event
     *
     * @param channel $channel
     * @param array|null $payload
     */
    public function notify(channel $channel, ?array $payload = null): void {
        global $DB;
        $time = time();
        $DB->insert_record(self::TABLENAME, [
            'hash' => $channel->get_hash(),
            'payload' => json_encode($payload ?? []),
            'timecreated' => $time,
            'timemodified' => $time,
        ] + $channel->get_properties());
    }

    /**
     * Get all notifications for a given user
     *
     * Events that are older than EVENTS_LIFETIME are not returned, also when the cleanup task has not deleted them yet.
     *
     * @param array $channels hash => id: the channels to collect events from, each with the id after which its
     *     events are returned, see get_subscribed_channels()
     * @return array
     */
    public function get_all(array $channels): array {
        global $DB;
        if (empty($channels)) {
            return [];
        }

        $conditions = [];
        $params = ['mintime' => time() - self::EVENTS_LIFETIME];
        $i = 0;
        foreach ($channels as $hash => $afterid) {
            $conditions[] = "(hash = :hash{$i} AND id > :afterid{$i})";
            $params["hash{$i}"] = (string)$hash;
            $params["afterid{$i}"] = (int)$afterid;
            $i++;
        }
        $events = $DB->get_records_select(
            self::TABLENAME,
            '(' . implode(' OR ', $conditions) . ') AND timecreated > :mintime',
            $params,
            'id',
            'id, hash, contextid, component, area, itemid, channeldetails, payload'
        );

        array_walk($events, function (&$item) {
            $item->payload = @json_decode($item->payload, true);
            try {
                $context = \context::instance_by_id($item->contextid);
                $item->context = ['id' => $context->id, 'contextlevel' => $context->contextlevel,
                    'instanceid' => $context->instanceid];
            } catch (\moodle_exception $e) {
                // The context was deleted after the event was created.
                $item->context = ['id' => (int)$item->contextid];
            }
            unset($item->contextid);
        });
        return $events;
    }

    /**
     * Delay between checks (or between short poll requests), ms
     *
     * @return int sleep time between checks, in milliseconds
     */
    public function get_delay_between_checks(): int {
        $period = (int)get_config('realtimeplugin_phppoll', 'checkinterval');
        return max($period, 200);
    }

    /**
     * Maximum duration for poll requests
     *
     * @return int time in seconds
     */
    public function get_request_timeout(): float {
        $duration = get_config('realtimeplugin_phppoll', 'requesttimeout');
        return (isset($duration) && $duration !== false) ? (float)$duration : 30;
    }
}

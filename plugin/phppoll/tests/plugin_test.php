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

/**
 * File containing tests for realtimeplugin_phppoll.
 *
 * @package     realtimeplugin_phppoll
 * @category    test
 * @copyright   2020 Marina Glancy
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace realtimeplugin_phppoll;

use advanced_testcase;
use context_user;

/**
 * The realtimeplugin_phppoll test class.
 *
 * @covers     \realtimeplugin_phppoll\plugin
 * @package    realtimeplugin_phppoll
 * @copyright  2020 Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plugin_test extends advanced_testcase {
    public function test_notify_and_get_all(): void {
        global $USER;
        $this->resetAfterTest();
        /** @var plugin $plugin */
        $plugin = \tool_realtime\manager::get_plugin();
        $this->assertInstanceOf(plugin::class, $plugin);
        $this->setAdminUser();
        $context = context_user::instance($USER->id);
        $channel = new \tool_realtime\channel($context, 'testcomponent', 'testarea', 7, 'x');
        $plugin->subscribe($channel);
        $plugin->notify($channel, ['a' => 'b']);
        $results = $plugin->get_all($plugin->get_subscribed_channels([$channel->get_hash()], [0]));
        $this->assertCount(1, $results);
        $result = (array)reset($results);
        unset($result['id']);
        $this->assertEquals([
            'hash' => $channel->get_hash(),
            'component' => 'testcomponent',
            'area' => 'testarea',
            'itemid' => 7,
            'channeldetails' => 'x',
            'payload' => ['a' => 'b'],
            'context' => [
                'id' => $context->id,
                'contextlevel' => CONTEXT_USER,
                'instanceid' => $USER->id,
            ],
        ], $result);
    }

    public function test_get_all_no_channels(): void {
        $this->resetAfterTest();
        $plugin = new plugin();
        $this->assertSame([], $plugin->get_all([]));
    }

    public function test_get_all_deleted_context(): void {
        $this->resetAfterTest();
        $plugin = new plugin();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $channel = new \tool_realtime\channel($context, 'testcomponent', 'testarea');
        $plugin->notify($channel, ['a' => 'b']);
        delete_course($course, false);

        $results = $plugin->get_all([$channel->get_hash() => 0]);
        $this->assertCount(1, $results);
        $result = reset($results);
        $this->assertEquals(['id' => $context->id], $result->context);
        $this->assertEquals(['a' => 'b'], $result->payload);
    }

    public function test_notify_with_long_channel_details(): void {
        $this->resetAfterTest();
        $plugin = new plugin();
        $details = json_encode(['conversation' => str_repeat('x', 500)]);
        $channel = new \tool_realtime\channel(\context_system::instance(), 'testcomponent', 'testarea', 0, $details);
        $plugin->notify($channel, ['a' => 'b']);

        $results = $plugin->get_all([$channel->get_hash() => 0]);
        $this->assertCount(1, $results);
        $this->assertSame($details, reset($results)->channeldetails);
    }

    /**
     * Create a channel in the system context
     *
     * @param int $itemid
     * @return \tool_realtime\channel
     */
    protected function create_channel(int $itemid = 7): \tool_realtime\channel {
        return new \tool_realtime\channel(\context_system::instance(), 'testcomponent', 'testarea', $itemid);
    }

    public function test_subscribe_remembers_the_last_event_id(): void {
        global $SESSION;
        $this->resetAfterTest();
        $this->setAdminUser();
        $plugin = new plugin();
        $channel = $this->create_channel();
        $plugin->notify($channel, ['n' => 1]);
        $lastid = (int)$this->get_last_event_id();

        $plugin->subscribe($channel);
        $this->assertSame([$channel->get_hash() => $lastid], $SESSION->realtimephppollchannels);

        // Another page subscribes later: the session keeps the lower id, so that the first page gets all its events.
        $plugin->notify($channel, ['n' => 2]);
        $plugin->subscribe($channel);
        $this->assertSame([$channel->get_hash() => $lastid], $SESSION->realtimephppollchannels);
    }

    public function test_subscribe_session_from_older_version(): void {
        global $SESSION;
        $this->resetAfterTest();
        $this->setAdminUser();
        $plugin = new plugin();
        $channel = $this->create_channel();
        $plugin->notify($channel, ['n' => 1]);
        $SESSION->realtimephppollchannels = [$channel->get_hash() => true];

        $plugin->subscribe($channel);

        $this->assertSame([$channel->get_hash() => 0], $SESSION->realtimephppollchannels);
    }

    public function test_get_subscribed_channels(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $plugin = new plugin();
        $channel = $this->create_channel();
        $other = $this->create_channel(8);
        $plugin->notify($channel, ['n' => 1]);
        $plugin->subscribe($channel);

        $subscribedid = (int)$this->get_last_event_id();

        // A page that has received later events of the channel polls from the last of them.
        $this->assertSame(
            [$channel->get_hash() => $subscribedid + 5],
            $plugin->get_subscribed_channels([$channel->get_hash()], [$subscribedid + 5])
        );
        // A page never gets the events that were stored before the first subscription in the session.
        $this->assertSame(
            [$channel->get_hash() => $subscribedid],
            $plugin->get_subscribed_channels([$channel->get_hash()], [0])
        );
        // A channel that no page subscribed to in this session.
        $this->assertNull($plugin->get_subscribed_channels([$channel->get_hash(), $other->get_hash()], [0, 0]));
    }

    public function test_get_all_returns_only_events_after_the_subscription(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $plugin = new plugin();
        $channel = $this->create_channel();
        $plugin->notify($channel, ['n' => 1]);
        $plugin->subscribe($channel);
        $plugin->notify($channel, ['n' => 2]);

        // The page asks for every stored event.
        $results = $plugin->get_all($plugin->get_subscribed_channels([$channel->get_hash()], [0]));

        $this->assertEquals([['n' => 2]], array_values(array_map(fn($event) => $event->payload, $results)));
    }

    public function test_get_all_skips_events_older_than_their_lifetime(): void {
        global $DB;
        $this->resetAfterTest();
        $plugin = new plugin();
        $channel = $this->create_channel();
        $plugin->notify($channel, ['n' => 1]);
        $plugin->notify($channel, ['n' => 2]);
        // The cleanup task has not deleted the first event yet.
        $DB->set_field(
            'realtimeplugin_phppoll',
            'timecreated',
            time() - plugin::EVENTS_LIFETIME - 1,
            ['id' => $DB->get_field_sql('SELECT MIN(id) FROM {realtimeplugin_phppoll}')]
        );

        $results = $plugin->get_all([$channel->get_hash() => 0]);

        $this->assertEquals([['n' => 2]], array_values(array_map(fn($event) => $event->payload, $results)));
    }

    /**
     * The id of the last stored event
     *
     * @return int|null
     */
    protected function get_last_event_id(): ?int {
        global $DB;
        $id = $DB->get_field_sql('SELECT MAX(id) FROM {realtimeplugin_phppoll}');
        return $id ? (int)$id : null;
    }

    public function test_get_delay_between_checks(): void {
        $this->resetAfterTest();
        $plugin = new plugin();

        set_config('checkinterval', '500', 'realtimeplugin_phppoll');
        $this->assertSame(500, $plugin->get_delay_between_checks());

        // The value can not be less than 200 ms.
        set_config('checkinterval', '100', 'realtimeplugin_phppoll');
        $this->assertSame(200, $plugin->get_delay_between_checks());

        // Invalid value does not cause an error.
        set_config('checkinterval', 'abc', 'realtimeplugin_phppoll');
        $this->assertSame(200, $plugin->get_delay_between_checks());
    }
}

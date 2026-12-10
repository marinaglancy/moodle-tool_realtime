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

namespace tool_realtime;

/**
 * Tests for the channel class
 *
 * @package    tool_realtime
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_realtime\channel
 */
final class channel_test extends \advanced_testcase {
    /**
     * Create a channel in the system context
     *
     * @return channel
     */
    protected function create_channel(): channel {
        return new channel(\context_system::instance(), 'mod_forum', 'discussions', 42);
    }

    public function test_register_subscription(): void {
        global $SESSION, $DB;
        $this->resetAfterTest();
        set_config('enabled', 'phppoll', 'tool_realtime');
        $this->setUser($this->getDataGenerator()->create_user());
        $channel = $this->create_channel();
        $channel->notify(['n' => 1]);
        $lastid = (int)$DB->get_field_sql('SELECT MAX(id) FROM {realtimeplugin_phppoll}');

        $data = $channel->register_subscription();

        $plugin = new \realtimeplugin_phppoll\plugin();
        $this->assertEquals([
            'module' => 'realtimeplugin_phppoll/realtime',
            'init' => [
                (new \moodle_url('/admin/tool/realtime/plugin/phppoll/poll.php'))->out(false),
                $plugin->get_delay_between_checks(),
                (int)round($plugin->get_request_timeout() * 1000),
                \realtimeplugin_phppoll\plugin::EVENTS_LIFETIME * 1000,
            ],
            'subscribe' => [$channel->get_hash(), $lastid],
        ], $data);
        // The page can now poll for the events of the channel.
        $this->assertSame([$channel->get_hash() => $lastid], $SESSION->realtimephppollchannels);
    }

    public function test_register_subscription_guest_not_allowed(): void {
        global $SESSION;
        $this->resetAfterTest();
        set_config('enabled', 'phppoll', 'tool_realtime');
        set_config('allowguests', 0, 'tool_realtime');
        $this->setGuestUser();

        $this->assertNull($this->create_channel()->register_subscription());
        $this->assertFalse(isset($SESSION->realtimephppollchannels));
    }

    public function test_register_subscription_no_plugin(): void {
        $this->resetAfterTest();
        set_config('enabled', '', 'tool_realtime');
        $this->setUser($this->getDataGenerator()->create_user());

        $this->assertNull($this->create_channel()->register_subscription());
    }
}

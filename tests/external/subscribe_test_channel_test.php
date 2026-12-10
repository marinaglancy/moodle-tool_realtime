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

namespace tool_realtime\external;

use core_external\external_api;
use tool_realtime\channel;

/**
 * Tests for the web service that subscribes the test settings page to the test channel
 *
 * @package    tool_realtime
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_realtime\external\subscribe_test_channel
 */
final class subscribe_test_channel_test extends \advanced_testcase {
    public function test_execute(): void {
        global $SESSION;
        $this->resetAfterTest();
        set_config('enabled', 'phppoll', 'tool_realtime');
        $this->setAdminUser();

        $result = external_api::clean_returnvalue(
            subscribe_test_channel::execute_returns(),
            subscribe_test_channel::execute()
        );

        $data = json_decode($result['data'], true);
        $hash = (new channel(\context_system::instance(), 'tool_realtime', 'test', 0))->get_hash();
        $this->assertSame('realtimeplugin_phppoll/realtime', $data['module']);
        $this->assertSame($hash, $data['subscribe'][0]);
        $this->assertArrayHasKey($hash, $SESSION->realtimephppollchannels);
    }

    public function test_execute_no_plugin(): void {
        $this->resetAfterTest();
        set_config('enabled', '', 'tool_realtime');
        $this->setAdminUser();

        $result = external_api::clean_returnvalue(
            subscribe_test_channel::execute_returns(),
            subscribe_test_channel::execute()
        );

        $this->assertNull(json_decode($result['data']));
    }

    public function test_execute_requires_capability(): void {
        $this->resetAfterTest();
        set_config('enabled', 'phppoll', 'tool_realtime');
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\required_capability_exception::class);
        subscribe_test_channel::execute();
    }
}

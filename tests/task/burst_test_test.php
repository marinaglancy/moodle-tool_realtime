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

namespace tool_realtime\task;

/**
 * Tests for the ad-hoc task that sends a burst of test events
 *
 * @package    tool_realtime
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_realtime\task\burst_test
 */
final class burst_test_test extends \advanced_testcase {
    public function test_execute_stops_after_ten_minutes(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('enabled', 'phppoll', 'tool_realtime');
        // Each reading of the clock moves it one second on.
        $clock = $this->mock_clock_with_incrementing();
        $task = new burst_test();
        $task->set_custom_data(['count' => 10000, 'burstid' => 'burst', 'delay' => 0,
            'scheduledtime' => $clock->time()]);

        $this->expectOutputRegex('/stopped/');
        $task->execute();

        $sent = $DB->count_records('realtimeplugin_phppoll');
        $this->assertGreaterThan(0, $sent);
        $this->assertLessThanOrEqual(10 * MINSECS, $sent);
    }
}

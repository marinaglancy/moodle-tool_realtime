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

/**
 * Tests for the web service that sends test events for the test settings page
 *
 * @package    tool_realtime
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_realtime\external\send_test_events
 */
final class send_test_events_test extends \advanced_testcase {
    public function test_execute_queues_a_burst_of_ten_minutes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        send_test_events::execute(601, true, 'burst', 1000);

        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(\tool_realtime\task\burst_test::class));
    }

    public function test_execute_refuses_a_burst_longer_than_ten_minutes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('bursttoolong', 'tool_realtime', 10));
        send_test_events::execute(602, true, 'burst', 1000);
    }

    public function test_execute_refuses_too_many_events(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('burstcountinvalid', 'tool_realtime', 10000));
        send_test_events::execute(10001, true, 'burst', 0);
    }

    public function test_execute_refuses_a_long_delay(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('burstdelayinvalid', 'tool_realtime', 60000));
        send_test_events::execute(2, true, 'burst', 60001);
    }
}

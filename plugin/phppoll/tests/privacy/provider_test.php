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

namespace realtimeplugin_phppoll\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\types\database_table;

/**
 * Tests for the privacy provider of realtimeplugin_phppoll
 *
 * @package    realtimeplugin_phppoll
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \realtimeplugin_phppoll\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    public function test_get_metadata(): void {
        $this->assertTrue(is_subclass_of(provider::class, \core_privacy\local\metadata\provider::class));

        $items = provider::get_metadata(new collection('realtimeplugin_phppoll'))->get_collection();

        $this->assertCount(1, $items);
        $table = reset($items);
        $this->assertInstanceOf(database_table::class, $table);
        $this->assertEquals('realtimeplugin_phppoll', $table->get_name());
        $this->assertEqualsCanonicalizing(
            ['contextid', 'itemid', 'channeldetails', 'payload', 'timecreated'],
            array_keys($table->get_privacy_fields())
        );
    }

    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('enabled', 'phppoll', 'tool_realtime');
        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $plugin = new \realtimeplugin_phppoll\plugin();
        $plugin->notify(new \tool_realtime\channel($coursecontext, 'mod_forum', 'discussions', 1), ['a' => 1]);
        $plugin->notify(new \tool_realtime\channel(\context_system::instance(), 'mod_forum', 'discussions', 1), ['a' => 2]);

        provider::delete_data_for_all_users_in_context($coursecontext);

        $this->assertEquals(0, $DB->count_records('realtimeplugin_phppoll', ['contextid' => $coursecontext->id]));
        $this->assertEquals(1, $DB->count_records('realtimeplugin_phppoll'));
    }
}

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
 * External functions and service declaration for Real time events
 *
 * Documentation: {@link https://moodledev.io/docs/apis/subsystems/external/description}
 *
 * @package    tool_realtime
 * @category   webservice
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [

    'tool_realtime_send_test_events' => [
        'classname' => tool_realtime\external\send_test_events::class,
        'description' => 'Send test events for the test settings page',
        'type' => 'write',
        'ajax' => true,
    ],

    'tool_realtime_subscribe_test_channel' => [
        'classname' => tool_realtime\external\subscribe_test_channel::class,
        'description' => 'Subscribe the test settings page to the test channel after the page has loaded',
        'type' => 'write',
        'ajax' => true,
    ],
];

$services = [
];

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
 * Plugin strings are defined here.
 *
 * @package     realtimeplugin_phppoll
 * @category    string
 * @copyright   2020 Marina Glancy
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['checkinterval'] = 'Check interval, ms';
$string['checkintervaldesc'] = 'Interval between the polling requests to the server and also sleep interval between checks for new events on the server during long polling, in milliseconds, can not be less than {$a} ms';
$string['pluginname'] = 'PHP polling';
$string['privacy:metadata:realtimeplugin_phppoll'] = 'Real-time events that wait to be delivered to the users\' browsers. They are deleted after a few minutes.';
$string['privacy:metadata:realtimeplugin_phppoll:channeldetails'] = 'Additional details of the channel that the event is sent to. They are set by the plugin that sends the event.';
$string['privacy:metadata:realtimeplugin_phppoll:contextid'] = 'The context of the channel that the event is sent to.';
$string['privacy:metadata:realtimeplugin_phppoll:itemid'] = 'The ID of the item that the channel is about. Depending on the plugin that sends the event, it can be the ID of a user.';
$string['privacy:metadata:realtimeplugin_phppoll:payload'] = 'The data of the real-time event. The content depends on the plugin that sends the event and may include personal data.';
$string['privacy:metadata:realtimeplugin_phppoll:timecreated'] = 'The time when the event was sent.';
$string['requesttimeout'] = 'Maximum duration for polling requests';
$string['requesttimeoutdesc'] = 'Maximum duration of a polling request if there are no new events, set to 0 to use short polling instead of long polling';
$string['taskcleanup'] = 'Clean-up for events in PHP polling';

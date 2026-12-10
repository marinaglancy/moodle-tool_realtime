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
 * Poll for updates.
 *
 * @package     realtimeplugin_phppoll
 * @copyright   2020 Marina Glancy
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);
define('READ_ONLY_SESSION', true);
define('NO_SESSION_UPDATE', true);
// The spaces that the script writes while it waits must reach the browser, see below.
define('NO_OUTPUT_BUFFERING', true);

require_once(__DIR__ . '/../../../../../config.php'); // phpcs:ignore moodle.Files.RequireLogin.Missing

// We do not want to call require_login() here because we don't want to update 'lastaccess' and keep session alive.

/** @var realtimeplugin_phppoll\plugin $plugin */
$plugin = tool_realtime\manager::get_plugin();

if (!$plugin || !($plugin instanceof realtimeplugin_phppoll\plugin)) {
    throw new moodle_exception('realtimenotenabled', 'tool_realtime');
}

if (!$plugin->can_subscribe()) {
    throw new \require_login_exception('');
}

// List of all channels user wants to receive updates from.
$channels = optional_param_array('channels', [], PARAM_RAW);
// For each channel, the id of the last event that the page has.
$fromids = optional_param_array('fromids', [], PARAM_INT);
if (!$fromids) {
    // Pages that were loaded before each channel had its own id send one id for all channels.
    $fromid = optional_param('fromid', 0, PARAM_INT);
    $fromids = array_map(fn() => $fromid, $channels);
}

// Validate requested channels against subscriptions stored in the session.
$subscribedchannels = $plugin->get_subscribed_channels($channels, $fromids);
if ($subscribedchannels === null) {
    echo json_encode(['error' => 'Invalid channel', 'errorcode' => 'invalidchannel']);
    exit;
}

// Nothing to wait for if no channels were requested.
if (empty($channels)) {
    echo json_encode(['success' => 1, 'events' => []]);
    exit;
}

// Save session id and close the session to release the lock before the long-polling loop.
$sid = session_id();
\core\session\manager::write_close();

core_php_time_limit::raise();
$starttime = microtime(true);
$maxduration = $plugin->get_request_timeout(); // In seconds as float.
$sleepinterval = $plugin->get_delay_between_checks() * 1000; // In microseconds.

while (true) {
    // Validate that the user session is still active.
    // We check this in a loop because user session may end while we are still waiting.
    $session = \core\session\manager::get_session_by_sid($sid);
    if (
        empty($session->sid) || (!empty($session->userid) && !isguestuser($session->userid)
            && $session->timemodified < time() - $CFG->sessiontimeout)
    ) {
        throw new moodle_exception('sessionexpired');
    }

    // Collect new events from all channels.
    if ($events = $plugin->get_all($subscribedchannels)) {
        // We have some notifications for this user - return them. The JS will then create a new request.
        echo json_encode(['success' => 1, 'events' => array_values($events)]);
        exit;
    }

    // Nothing new for this user. Sleep and check again.
    if (microtime(true) - $starttime > $maxduration) {
        echo json_encode(['success' => 1, 'events' => []]);
        exit;
    }
    // PHP notices that the page has aborted the request, for example when it paused or polls again, only when it
    // writes. It then ends this script, which would otherwise hold a web server worker until the timeout. The JSON
    // that follows may start with spaces.
    echo ' ';
    flush();
    usleep($sleepinterval);
}

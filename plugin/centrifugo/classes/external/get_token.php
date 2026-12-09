<?php
// This file is part of realtimeplugin_centrifugo plugin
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

namespace realtimeplugin_centrifugo\external;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_api;
use core_external\external_value;

/**
 * Implementation of web service realtimeplugin_centrifugo_get_token
 *
 * @package    realtimeplugin_centrifugo
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_token extends external_api {
    /**
     * Describes the parameters for realtimeplugin_centrifugo_get_token
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'channels' => new external_multiple_structure(
                new external_value(PARAM_ALPHANUM, 'Channel hash'),
                'Channels of the page, to renew their subscription tokens too',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Renew the connection token and the subscription tokens of the page
     *
     * @param array $channels channel hashes
     * @return array
     */
    public static function execute(array $channels = []): array {
        ['channels' => $channels] = self::validate_parameters(self::execute_parameters(), ['channels' => $channels]);
        $context = \context_system::instance();
        self::validate_context($context);

        $plugin = \tool_realtime\manager::get_plugin();
        if (isguestuser() && $plugin && !$plugin->allow_guests()) {
            throw new \moodle_exception('noguest');
        }
        if (!$plugin || !($plugin instanceof \realtimeplugin_centrifugo\plugin) || !$plugin->is_set_up()) {
            throw new \moodle_exception('realtimenotenabled', 'tool_realtime');
        }
        return [
            'token' => $plugin->get_token(),
            'channels' => array_map(fn($channel) => [
                'channel' => $channel,
                'token' => $plugin->is_subscribed($channel) ? $plugin->get_subscription_token($channel) : '',
            ], array_values(array_unique($channels))),
        ];
    }

    /**
     * Describe the return structure for realtimeplugin_centrifugo_get_token
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'token' => new external_value(PARAM_RAW, 'Connection token'),
            'channels' => new external_multiple_structure(
                new external_single_structure([
                    'channel' => new external_value(PARAM_ALPHANUM, 'Channel hash'),
                    'token' => new external_value(
                        PARAM_RAW,
                        'Subscription token, empty when no page subscribed the user to the channel in this session'
                    ),
                ])
            ),
        ]);
    }
}

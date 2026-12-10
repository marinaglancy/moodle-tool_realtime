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

/**
 * English language pack for realtimeplugin_centrifugo
 *
 * @package    realtimeplugin_centrifugo
 * @category   string
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Strings.ForbiddenStrings.Found

defined('MOODLE_INTERNAL') || die();

$string['apikey'] = 'HTTP API key';
$string['apikey_desc'] = 'API key for authenticating server-to-Centrifugo requests (publishing events). Corresponds to `api_key` in Centrifugo server configuration. Railway template variable: `CENTRIFUGO_HTTP_API_KEY`.';
$string['cachedef_serverstatus'] = 'Time of the last failed request to the Centrifugo server';
$string['configintro'] = 'This plugin enables real-time communication via WebSockets using <a href="https://centrifugal.dev/" target="_blank">Centrifugo</a>, an open-source scalable real-time messaging server.

The easiest way to set up your own Centrifugo hosting is to use the <a href="{$a->railwayurl}" target="_blank">Railway template</a>. All secrets will be randomly generated. After deploying, copy the deployed URL and other variables into the settings below.<br><br>
Step-by-step deployment instructions are available at <a href="https://lmscloud.io/plugins/tool_realtime/" target="_blank">lmscloud.io/plugins/tool_realtime</a>.';
$string['errorrecentfailure'] = 'A request to the Centrifugo server failed less than {$a} seconds ago. The event was not sent.';
$string['host'] = 'Host';
$string['host_desc'] = "Host and port of Centrifugo, example: `abcdef.com:8000`

Do not include protocol or path. They will be added automatically, in the example above the full URLs will be `wss://abcdef.com:8000/connection/websocket` for the websocket and `https://abcdef.com:8000/api` for requesting authentication tokens.";
$string['importbody'] = 'Paste the contents of the <b>_EXPORT_TO_MOODLE</b> variable after deploying the Railway template, or paste your Centrifugo server configuration.<br><br>
Values for <b>HTTP API key</b>, <b>Token HMAC secret</b> and <b>Host</b> (if present) will be extracted and inserted into the settings form. No other settings will be used or stored. You will need to submit the settings form to save the changes.';
$string['importbutton'] = 'Import settings';
$string['importerror'] = 'Could not parse the configuration.';
$string['importtitle'] = 'Import settings';
$string['pluginname'] = 'Centrifugo';
$string['privacy:metadata:centrifugo'] = 'The Centrifugo plugin does not store any personal data in Moodle. It sends data to the external Centrifugo server, which delivers real-time events to the users\' browsers. Depending on its configuration, the Centrifugo server may keep recent events for some time.';
$string['privacy:metadata:centrifugo:payload'] = 'The data of the real-time events. It is sent to all users subscribed to the channel. The content depends on the plugin that sends the event and may include personal data.';
$string['privacy:metadata:centrifugo:userid'] = 'The ID of the user. It is included in the tokens that the user\'s browser uses to connect to the Centrifugo server and subscribe to channels.';
$string['securitycheck_failed'] = 'Could not check the settings of the Centrifugo server, because the connection failed.';
$string['securitycheck_ok'] = 'The Centrifugo server refuses subscriptions without a token and publications from browsers.';
$string['securitycheck_running'] = 'Checking that the Centrifugo server refuses subscriptions without a token and publications from browsers...';
$string['securitycheck_warning'] = 'The Centrifugo server lets browsers subscribe to channels without a token or publish to channels. A user could receive the events of other users or send fake events to them. Set these options to false in the configuration of the Centrifugo server: {$a}';
$string['tokensecret'] = 'Token HMAC secret';
$string['tokensecret_desc'] = 'HMAC secret key used to sign JWT connection and subscription tokens for WebSocket authentication. Corresponds to `token_hmac_secret_key` in Centrifugo server configuration. Railway template variable: `CENTRIFUGO_CLIENT_TOKEN_HMAC_SECRET_KEY`.';
$string['usessl'] = 'Use SSL';
$string['usessl_desc'] = 'Use SSL for the websocket connection. If disabled, the connection will be made using protocols `ws://` and `http://` instead of `wss://` and `https://`.

Warning: without SSL the HTTP API key and the users\' connection tokens are sent unencrypted. Only disable SSL if Centrifugo runs on the same server or in a trusted private network.';

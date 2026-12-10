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

namespace realtimeplugin_centrifugo;

use tool_realtime\channel;
use tool_realtime\plugin_base;

/**
 * Class plugin
 *
 * @package    realtimeplugin_centrifugo
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugin extends plugin_base {
    /** @var int Seconds a connection token stays valid */
    public const TOKEN_LIFETIME = 5 * 60;

    /** @var bool */
    protected static $initialised = false;
    /** @var int Timeout for connecting to the Centrifugo server API, in seconds */
    const API_CONNECT_TIMEOUT = 3;
    /** @var int Timeout for the whole request to the Centrifugo server API, in seconds */
    const API_TIMEOUT = 5;
    /** @var int How long notify() fails at once after a request to the Centrifugo server failed, in seconds */
    const FAIL_FAST_PERIOD = 30;

    #[\Override]
    public function is_set_up(): bool {
        return $this->get_websocket_url()
            && $this->get_api_key() !== ''
            && $this->get_token_secret() !== '';
    }

    /**
     * Get webcosket url from the settings
     *
     * @return string
     */
    protected function get_websocket_url(): string {
        $host = get_config('realtimeplugin_centrifugo', 'host');
        if (empty($host)) {
            return '';
        }
        $protocol = get_config('realtimeplugin_centrifugo', 'usessl') ? 'wss://' : 'ws://';
        return $protocol . $host . '/connection/websocket';
    }

    /**
     * Get API host from the settings (for requesting authentication tokens)
     *
     * @return string
     */
    protected function get_api_url(): string {
        $host = get_config('realtimeplugin_centrifugo', 'host');
        if (empty($host)) {
            return '';
        }
        $protocol = get_config('realtimeplugin_centrifugo', 'usessl') ? 'https://' : 'http://';
        return $protocol . $host . '/api';
    }

    /**
     * Get the HTTP API key for authenticating server-to-Centrifugo requests
     *
     * @return string
     */
    protected function get_api_key(): string {
        return (string) get_config('realtimeplugin_centrifugo', 'apikey');
    }

    /**
     * Get the HMAC secret for signing JWT connection tokens
     *
     * @return string
     */
    protected function get_token_secret(): string {
        return (string) get_config('realtimeplugin_centrifugo', 'tokensecret');
    }

    /**
     * Create the client for the Centrifugo server API
     *
     * The library is included directly and not through its composer autoloader, because a plugin's
     * composer autoloader breaks the detection of Moodle's own composer packages (MDL-89898).
     *
     * @return \phpcent\Client
     */
    protected function get_client(): \phpcent\Client {
        require_once(__DIR__ . '/../vendor/centrifugal/phpcent/src/Client.php');
        return (new \phpcent\Client($this->get_api_url()))
            ->setConnectTimeoutOption(self::API_CONNECT_TIMEOUT)
            ->setTimeoutOption(self::API_TIMEOUT);
    }

    /**
     * Intitialises realtime tool for Javascript subscriptions
     *
     */
    public function init(): void {
        global $PAGE;
        if (self::$initialised || !$this->can_subscribe()) {
            return;
        }
        self::$initialised = true;
        $PAGE->requires->js_call_amd('realtimeplugin_centrifugo/realtime', 'init', $this->get_init_arguments());
    }

    /**
     * The arguments of init() in the JS module
     *
     * @return array
     */
    protected function get_init_arguments(): array {
        return [[
            'host' => $this->get_websocket_url(),
            'token' => $this->get_token(),
            'tokenlifetime' => self::TOKEN_LIFETIME,
        ]];
    }

    /**
     * Notifies all subscribers about an event
     *
     * While the Centrifugo server is down, each request waits for the timeouts, and so does the request of the
     * user that sends the event. After the server was unavailable, notify() therefore fails at once for
     * FAIL_FAST_PERIOD seconds.
     *
     * @param channel $channel
     * @param array|null $payload
     * @throws \Exception if the event could not be sent
     */
    #[\Override]
    public function notify(channel $channel, ?array $payload = null): void {
        $cache = \cache::make('realtimeplugin_centrifugo', 'serverstatus');
        $now = \core\di::get(\core\clock::class)->time();
        $failedat = $cache->get('failedat');
        if ($failedat && $now - $failedat < self::FAIL_FAST_PERIOD) {
            throw new \moodle_exception('errorrecentfailure', 'realtimeplugin_centrifugo', '', self::FAIL_FAST_PERIOD);
        }

        $channelname = $channel->get_hash();
        $client = $this->get_client();
        $client->setApiKey($this->get_api_key());
        try {
            $client->publish($channelname, ['payload' => $payload ?? []]);
        } catch (\Exception $e) {
            if (self::is_server_unavailable($e)) {
                $cache->set('failedat', $now);
            }
            throw $e;
        }
    }

    /**
     * Whether the request failed because the Centrifugo server is unavailable
     *
     * True when the server did not answer, for example the connection was refused or timed out, or when it
     * answered with a server error, for example a proxy in front of a Centrifugo server that is down. A request
     * that the server rejected, for example because of its payload, does not stop the other events.
     *
     * @param \Exception $e exception of the phpcent client, which reports the HTTP status only in its message
     * @return bool
     */
    protected static function is_server_unavailable(\Exception $e): bool {
        if (!preg_match('/^Response code: (\d*)/', $e->getMessage(), $matches)) {
            return false;
        }
        $status = (int)$matches[1];
        return $status === 0 || $status >= 500;
    }

    #[\Override]
    public function subscribe(channel $channel): void {
        global $PAGE;
        if (($arguments = $this->prepare_subscription($channel)) === null) {
            return;
        }
        $this->init();
        $PAGE->requires->js_call_amd('realtimeplugin_centrifugo/realtime', 'subscribe', $arguments);
    }

    #[\Override]
    public function register_subscription(channel $channel): ?array {
        if (($arguments = $this->prepare_subscription($channel)) === null) {
            return null;
        }
        return [
            'module' => 'realtimeplugin_centrifugo/realtime',
            'init' => $this->get_init_arguments(),
            'subscribe' => $arguments,
        ];
    }

    /**
     * Register the channel in the session
     *
     * @param channel $channel
     * @return array|null the arguments of subscribe() in the JS module, null when the user does not receive events
     */
    protected function prepare_subscription(channel $channel): ?array {
        global $SESSION;
        if (!$this->can_subscribe()) {
            return null;
        }
        $channelhash = $channel->get_hash();

        // Remember the channel in the session, so that the page can renew its subscription token.
        if (!isset($SESSION->realtimecentrifugochannels)) {
            $SESSION->realtimecentrifugochannels = [];
        }
        $SESSION->realtimecentrifugochannels[$channelhash] = true;

        return [$channelhash, $channel->get_properties(), $this->get_subscription_token($channelhash)];
    }

    /**
     * Whether a page subscribed the current user to the channel in this session
     *
     * @param string $channelhash
     * @return bool
     */
    public function is_subscribed(string $channelhash): bool {
        global $SESSION;
        return isset($SESSION->realtimecentrifugochannels[$channelhash]);
    }

    /**
     * Generate a subscription JWT token for the current user and the given channel, valid for TOKEN_LIFETIME
     *
     * With a subscription token, the Centrifugo server lets the user subscribe to the channel even when its
     * configuration does not allow clients to subscribe by themselves, which is its default.
     *
     * Before the token expires, the page gets a new one from get_token::execute(), in the same request as the
     * connection token. It is given only for the channels in the current session. So the user stops receiving
     * the events of a channel at the latest TOKEN_LIFETIME after the session ended.
     *
     * @param string $channelhash
     * @return string
     */
    public function get_subscription_token(string $channelhash): string {
        global $USER;
        return $this->get_client()->setSecret($this->get_token_secret())->generateSubscriptionToken(
            $USER->id,
            $channelhash,
            \core\di::get(\core\clock::class)->time() + self::TOKEN_LIFETIME
        );
    }

    /**
     * Check on the test settings page that the Centrifugo server refuses what only Moodle may do
     *
     * Moodle cannot read the settings of the server, so the page asks the server to subscribe without a token and
     * to publish. The check uses new channels, so that no page receives what it publishes.
     *
     * @return string
     */
    #[\Override]
    public function render_test_settings_checks(): string {
        global $PAGE;
        $channel = 'securitycheck' . random_string(20);
        $PAGE->requires->js_call_amd('realtimeplugin_centrifugo/security_check', 'init', [[
            'host' => $this->get_websocket_url(),
            'token' => $this->get_token(),
            'channel' => $channel,
            'subscriptiontoken' => $this->get_subscription_token($channel),
            'otherchannel' => 'securitycheck' . random_string(20),
        ]]);
        return \html_writer::div(
            '',
            'alert alert-warning d-none',
            ['data-region' => 'realtimeplugin_centrifugo-security-check', 'role' => 'status']
        );
    }

    /**
     * Generate a JWT token for the current user
     *
     * @return string
     */
    public function get_token(): string {
        global $USER;
        $client = $this->get_client();
        // Generate a JWT token for the current user that is valid for 5 minutes.
        $meta = [];
        $token = $client->setSecret($this->get_token_secret())->generateConnectionToken(
            $USER->id,
            \core\di::get(\core\clock::class)->time() + self::TOKEN_LIFETIME,
            [],
            [],
            $meta
        );
        return $token;
    }
}

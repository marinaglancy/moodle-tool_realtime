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

/**
 * Tests for the centrifugo plugin
 *
 * @package    realtimeplugin_centrifugo
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \realtimeplugin_centrifugo\plugin
 */
final class plugin_test extends \advanced_testcase {
    public function test_is_set_up_with_all_settings(): void {
        $this->resetAfterTest();
        set_config('host', 'localhost:8000', 'realtimeplugin_centrifugo');
        set_config('apikey', 'testapikey', 'realtimeplugin_centrifugo');
        set_config('tokensecret', 'testsecret', 'realtimeplugin_centrifugo');

        $plugin = new plugin();
        $this->assertTrue($plugin->is_set_up());
    }

    public function test_is_set_up_missing_host(): void {
        $this->resetAfterTest();
        set_config('apikey', 'testapikey', 'realtimeplugin_centrifugo');
        set_config('tokensecret', 'testsecret', 'realtimeplugin_centrifugo');

        $plugin = new plugin();
        $this->assertFalse($plugin->is_set_up());
    }

    public function test_is_set_up_missing_apikey(): void {
        $this->resetAfterTest();
        set_config('host', 'localhost:8000', 'realtimeplugin_centrifugo');
        set_config('tokensecret', 'testsecret', 'realtimeplugin_centrifugo');

        $plugin = new plugin();
        $this->assertFalse($plugin->is_set_up());
    }

    public function test_is_set_up_missing_tokensecret(): void {
        $this->resetAfterTest();
        set_config('host', 'localhost:8000', 'realtimeplugin_centrifugo');
        set_config('apikey', 'testapikey', 'realtimeplugin_centrifugo');

        $plugin = new plugin();
        $this->assertFalse($plugin->is_set_up());
    }

    public function test_can_subscribe(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $plugin = new plugin();

        // A plugin that is not set up does not deliver events.
        $this->assertFalse($plugin->can_subscribe());

        $this->set_up_centrifugo();
        $this->assertTrue($plugin->can_subscribe());
    }

    public function test_get_token(): void {
        $this->resetAfterTest();
        set_config('host', 'localhost:8000', 'realtimeplugin_centrifugo');
        set_config('tokensecret', 'testsecret', 'realtimeplugin_centrifugo');
        $this->setUser($this->getDataGenerator()->create_user());

        $plugin = new plugin();
        $token = $plugin->get_token();

        // Token should be a valid JWT (three base64url-encoded parts separated by dots).
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $token);
    }

    /**
     * Configure the Centrifugo plugin and make it the enabled backend
     */
    protected function set_up_centrifugo(): void {
        set_config('enabled', 'centrifugo', 'tool_realtime');
        set_config('host', 'localhost:8000', 'realtimeplugin_centrifugo');
        set_config('apikey', 'testapikey', 'realtimeplugin_centrifugo');
        set_config('tokensecret', 'testsecret', 'realtimeplugin_centrifugo');
    }

    public function test_get_subscription_token(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $channel = $this->create_channel();

        $clock = $this->mock_clock_with_frozen();

        $plugin = new plugin();
        $token = $plugin->get_subscription_token($channel->get_hash());
        $payload = $this->decode_jwt($token);

        $this->assertEquals($channel->get_hash(), $payload['channel']);
        $this->assertEquals((string) $user->id, $payload['sub']);
        // The page renews the token before it expires, see get_token::execute().
        $this->assertEquals($clock->time() + plugin::TOKEN_LIFETIME, $payload['exp']);
    }

    public function test_subscribe_remembers_channel_in_session(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        $this->setUser($this->getDataGenerator()->create_user());
        $channel = $this->create_channel();
        $plugin = new plugin();
        $this->assertFalse($plugin->is_subscribed($channel->get_hash()));

        $plugin->subscribe($channel);

        $this->assertTrue($plugin->is_subscribed($channel->get_hash()));
        $other = new \tool_realtime\channel(\context_system::instance(), 'mod_forum', 'discussions', 43);
        $this->assertFalse($plugin->is_subscribed($other->get_hash()));
    }

    public function test_subscribe_guest_not_allowed_is_not_remembered(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        set_config('allowguests', 0, 'tool_realtime');
        $this->setGuestUser();
        $channel = $this->create_channel();
        $plugin = new plugin();

        $plugin->subscribe($channel);

        $this->assertFalse($plugin->is_subscribed($channel->get_hash()));
    }

    public function test_register_subscription(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->mock_clock_with_frozen();
        $channel = $this->create_channel();
        $plugin = new plugin();

        $data = $plugin->register_subscription($channel);

        $this->assertEquals([
            'module' => 'realtimeplugin_centrifugo/realtime',
            'init' => [[
                'host' => 'wss://localhost:8000/connection/websocket',
                'token' => $plugin->get_token(),
                'tokenlifetime' => plugin::TOKEN_LIFETIME,
            ]],
            'subscribe' => [
                $channel->get_hash(),
                $channel->get_properties(),
                $plugin->get_subscription_token($channel->get_hash()),
            ],
        ], $data);
        // The page can now renew the subscription token.
        $this->assertTrue($plugin->is_subscribed($channel->get_hash()));
    }

    public function test_register_subscription_guest_not_allowed(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        set_config('allowguests', 0, 'tool_realtime');
        $this->setGuestUser();
        $channel = $this->create_channel();
        $plugin = new plugin();

        $this->assertNull($plugin->register_subscription($channel));
        $this->assertFalse($plugin->is_subscribed($channel->get_hash()));
    }

    public function test_subscribe_passes_subscription_token(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        $this->setUser($this->getDataGenerator()->create_user());
        $channel = $this->create_channel();
        $this->mock_clock_with_frozen();

        $plugin = new plugin();
        $plugin->subscribe($channel);

        $token = $plugin->get_subscription_token($channel->get_hash());
        $this->assertStringContainsString(json_encode($token), $this->get_page_amd_js());
    }

    public function test_init_passes_token_lifetime(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        $this->setUser($this->getDataGenerator()->create_user());
        // Another test may have initialised the plugin already.
        (new \ReflectionProperty(plugin::class, 'initialised'))->setValue(null, false);

        (new plugin())->init();

        // The page renews all its tokens in one request, and reuses it for half of the lifetime of the tokens.
        $this->assertStringContainsString('"tokenlifetime":' . plugin::TOKEN_LIFETIME, $this->get_page_amd_js());
    }

    public function test_render_test_settings_checks(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        $this->setAdminUser();
        $this->mock_clock_with_frozen();
        $plugin = new plugin();

        $html = $plugin->render_test_settings_checks();

        $this->assertStringContainsString('data-region="realtimeplugin_centrifugo-security-check"', $html);
        $js = $this->get_page_amd_js();
        $this->assertStringContainsString('realtimeplugin_centrifugo/security_check', $js);
        // The check subscribes with a token to a new channel, which no page uses.
        $this->assertMatchesRegularExpression('/"channel":"(securitycheck\w+)"/', $js);
        preg_match('/"channel":"(securitycheck\w+)"/', $js, $matches);
        $this->assertStringContainsString(json_encode($plugin->get_subscription_token($matches[1])), $js);
        $this->assertFalse($plugin->is_subscribed($matches[1]));
    }

    /**
     * Returns the AMD javascript code queued on the current page
     *
     * @return string
     */
    protected function get_page_amd_js(): string {
        global $PAGE;
        $requires = $PAGE->requires;
        $property = new \ReflectionProperty($requires, 'amdjscode');
        return implode("\n", $property->getValue($requires));
    }

    public function test_notify_server_unavailable(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        // Nothing listens on this port, the connection is refused.
        set_config('host', '127.0.0.1:1', 'realtimeplugin_centrifugo');

        $channel = new \tool_realtime\channel(\context_system::instance(), 'testcomponent', 'testarea');
        $this->expectException(\Exception::class);
        (new plugin())->notify($channel, ['a' => 'b']);
    }

    /**
     * Call notify() and return the exception that it threw
     *
     * @param plugin $plugin
     * @return \Throwable|null
     */
    protected function notify_and_catch(plugin $plugin): ?\Throwable {
        $channel = new \tool_realtime\channel(\context_system::instance(), 'testcomponent', 'testarea');
        try {
            $plugin->notify($channel, ['a' => 'b']);
        } catch (\Exception $e) {
            return $e;
        }
        return null;
    }

    public function test_notify_fails_fast_after_failure(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        // Nothing listens on this port, the connection is refused.
        set_config('host', '127.0.0.1:1', 'realtimeplugin_centrifugo');
        $clock = $this->mock_clock_with_frozen();
        // A plugin that counts the requests to the Centrifugo server.
        $plugin = new class extends plugin {
            /** @var int */
            public int $requests = 0;

            #[\Override]
            protected function get_client(): \phpcent\Client {
                $this->requests++;
                return parent::get_client();
            }
        };

        // The first notify() calls the server and fails.
        $this->assertNotNull($this->notify_and_catch($plugin));
        $this->assertEquals(1, $plugin->requests);

        // For the next 30 seconds, notify() fails without calling the server.
        $clock->bump(29);
        $e = $this->notify_and_catch($plugin);
        $this->assertInstanceOf(\moodle_exception::class, $e);
        $this->assertEquals('errorrecentfailure', $e->errorcode);
        $this->assertEquals(1, $plugin->requests);

        // Then it calls the server again.
        $clock->bump(2);
        $this->assertNotNull($this->notify_and_catch($plugin));
        $this->assertEquals(2, $plugin->requests);
    }

    public function test_notify_fails_fast_only_when_server_is_unavailable(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        $clock = $this->mock_clock_with_frozen();
        require_once(__DIR__ . '/../vendor/centrifugal/phpcent/src/Client.php');

        // HTTP status of the failed request => number of requests that two calls of notify() make.
        $cases = [
            0 => 1, // The server did not answer.
            503 => 1, // A proxy answered that the server is unavailable.
            400 => 2, // The server rejected this request.
            401 => 2,
        ];
        foreach ($cases as $status => $expectedrequests) {
            $clock->bump(plugin::FAIL_FAST_PERIOD + 1);
            // A plugin whose client fails every request with the given status, as phpcent reports it.
            $plugin = new class extends plugin {
                /** @var int */
                public int $requests = 0;
                /** @var int */
                public int $status = 0;

                #[\Override]
                protected function get_client(): \phpcent\Client {
                    $this->requests++;
                    $client = new class ('http://localhost') extends \phpcent\Client {
                        /** @var int */
                        public int $status = 0;

                        #[\Override]
                        public function publish($channel, $data, $skiphistory = false) {
                            throw new \Exception('Response code: ' . $this->status . PHP_EOL . 'cURL error: ' . PHP_EOL);
                        }
                    };
                    $client->status = $this->status;
                    return $client;
                }
            };
            $plugin->status = $status;

            $this->assertNotNull($this->notify_and_catch($plugin));
            $this->assertNotNull($this->notify_and_catch($plugin));
            $this->assertEquals($expectedrequests, $plugin->requests, "HTTP status $status");
        }
    }

    public function test_subscribe(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        $this->setUser($this->getDataGenerator()->create_user());

        $channel = new \tool_realtime\channel(\context_system::instance(), 'testcomponent', 'testarea');
        (new plugin())->subscribe($channel);

        $this->assertStringContainsString('amd.subscribe(' . json_encode($channel->get_hash()), $this->get_page_amd_js());
    }

    public function test_subscribe_guest_not_allowed(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        set_config('allowguests', 0, 'tool_realtime');
        $this->setGuestUser();

        $channel = new \tool_realtime\channel(\context_system::instance(), 'testcomponent', 'testarea');
        (new plugin())->subscribe($channel);

        $this->assertStringNotContainsString('realtimeplugin_centrifugo/realtime', $this->get_page_amd_js());
    }

    public function test_subscribe_guest_allowed(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        set_config('allowguests', 1, 'tool_realtime');
        $this->setGuestUser();

        $channel = new \tool_realtime\channel(\context_system::instance(), 'testcomponent', 'testarea');
        (new plugin())->subscribe($channel);

        $this->assertStringContainsString('amd.subscribe(' . json_encode($channel->get_hash()), $this->get_page_amd_js());
    }

    /**
     * Create a channel in the system context.
     *
     * @return \tool_realtime\channel
     */
    private function create_channel(): \tool_realtime\channel {
        return new \tool_realtime\channel(\context_system::instance(), 'mod_forum', 'discussions', 42);
    }

    /**
     * Decode a JWT payload, without verifying the signature.
     *
     * @param string $jwt
     * @return array
     */
    private function decode_jwt(string $jwt): array {
        $parts = explode('.', $jwt);
        $this->assertCount(3, $parts);
        return json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
    }
}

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

use core_external\external_api;
use realtimeplugin_centrifugo\plugin;

/**
 * Tests for the web service realtimeplugin_centrifugo_get_token
 *
 * @package    realtimeplugin_centrifugo
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \realtimeplugin_centrifugo\external\get_token
 */
final class get_token_test extends \advanced_testcase {
    /**
     * Configure the Centrifugo plugin and make it the enabled backend
     */
    protected function set_up_centrifugo(): void {
        set_config('enabled', 'centrifugo', 'tool_realtime');
        set_config('host', 'localhost:8000', 'realtimeplugin_centrifugo');
        set_config('apikey', 'testapikey', 'realtimeplugin_centrifugo');
        set_config('tokensecret', 'testsecret', 'realtimeplugin_centrifugo');
    }

    /**
     * Create a channel in the system context
     *
     * @param int $itemid
     * @return \tool_realtime\channel
     */
    protected function create_channel(int $itemid = 42): \tool_realtime\channel {
        return new \tool_realtime\channel(\context_system::instance(), 'mod_forum', 'discussions', $itemid);
    }

    /**
     * Call the external function and clean its result
     *
     * @param array $channels channel hashes
     * @return array
     */
    protected function execute(array $channels = []): array {
        $result = get_token::execute($channels);
        return external_api::clean_returnvalue(get_token::execute_returns(), $result);
    }

    /**
     * Decode a token that was signed with the token secret
     *
     * @param string $token
     * @return array the claims
     */
    protected function decode(string $token): array {
        return (array)\Firebase\JWT\JWT::decode($token, new \Firebase\JWT\Key('testsecret', 'HS256'));
    }

    public function test_execute(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $clock = $this->mock_clock_with_frozen();

        $result = $this->execute();

        $this->assertEquals(
            ['sub' => (string)$user->id, 'exp' => $clock->time() + plugin::TOKEN_LIFETIME],
            $this->decode($result['token'])
        );
        $this->assertSame([], $result['channels']);
    }

    public function test_execute_renews_subscription_tokens(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $clock = $this->mock_clock_with_frozen();
        $channel = $this->create_channel();
        (new plugin())->subscribe($channel);
        $other = $this->create_channel(43);

        $result = $this->execute([$channel->get_hash(), $other->get_hash()]);

        $this->assertEquals(
            ['sub' => (string)$user->id, 'exp' => $clock->time() + plugin::TOKEN_LIFETIME],
            $this->decode($result['token'])
        );
        $this->assertCount(2, $result['channels']);
        $this->assertSame($channel->get_hash(), $result['channels'][0]['channel']);
        $this->assertEquals([
            'channel' => $channel->get_hash(),
            'sub' => (string)$user->id,
            'exp' => $clock->time() + plugin::TOKEN_LIFETIME,
        ], $this->decode($result['channels'][0]['token']));
        // The page did not subscribe the user to the other channel in this session.
        $this->assertSame(['channel' => $other->get_hash(), 'token' => ''], $result['channels'][1]);
    }

    public function test_execute_not_enabled(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        set_config('enabled', 'phppoll', 'tool_realtime');
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('realtimenotenabled', 'tool_realtime'));
        $this->execute();
    }

    public function test_execute_guest_not_allowed(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        set_config('allowguests', 0, 'tool_realtime');
        $this->setGuestUser();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('noguest', 'error'));
        $this->execute();
    }

    public function test_execute_guest_allowed(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();
        set_config('allowguests', 1, 'tool_realtime');
        $this->setGuestUser();
        $channel = $this->create_channel();
        (new plugin())->subscribe($channel);

        $result = $this->execute([$channel->get_hash()]);

        $this->assertEquals((string)guest_user()->id, $this->decode($result['token'])['sub']);
        $this->assertEquals($channel->get_hash(), $this->decode($result['channels'][0]['token'])['channel']);
    }

    public function test_execute_not_logged_in(): void {
        $this->resetAfterTest();
        $this->set_up_centrifugo();

        $this->expectException(\require_login_exception::class);
        $this->execute();
    }
}

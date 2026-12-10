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

namespace tool_realtime;

/**
 * Class plugin_base
 *
 * @package     tool_realtime
 * @copyright   2020 Marina Glancy
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class plugin_base {
    /**
     * Name of this plugin
     *
     * @return string
     */
    public function get_name(): string {
        $parts = preg_split("|\\\\|", get_class($this), -1, PREG_SPLIT_NO_EMPTY);
        return substr($parts[0], strlen(manager::PLUGINTYPE) + 1);
    }

    /**
     * Is current plugin enabled
     *
     * @return bool
     */
    public function is_enabled(): bool {
        return $this->get_name() === manager::get_enabled_plugin_name();
    }

    /**
     * Instance of this plugin
     *
     * Can be overridden to return singleton
     *
     * @return static
     */
    public static function get_instance() {
        return new static();
    }

    /**
     * Is the plugin setup completed
     *
     * @return bool
     */
    abstract public function is_set_up(): bool;

    /**
     * Whether guest users are allowed to subscribe to realtime events
     *
     * @return bool
     */
    public function allow_guests(): bool {
        return (bool)get_config('tool_realtime', 'allowguests');
    }

    /**
     * Whether the current user receives events on the pages that subscribe to them
     *
     * The plugin must be set up, and the user must be logged in and must not be a guest, unless guests are allowed.
     *
     * @return bool
     */
    public function can_subscribe(): bool {
        return $this->is_set_up() && isloggedin() && (!isguestuser() || $this->allow_guests());
    }

    /**
     * Subscribe the current page to receive notifications about events
     *
     * @param channel $channel
     */
    abstract public function subscribe(channel $channel): void;

    /**
     * Register the channel in the session and return what a page that has loaded needs to subscribe to it
     *
     * The caller needs a writable session.
     *
     * @param channel $channel
     * @return array|null null when the user does not receive events, or the plugin does not support this, otherwise
     *     'module': the AMD module of the plugin, 'init' and 'subscribe': the arguments of its init() and subscribe()
     */
    public function register_subscription(channel $channel): ?array {
        return null;
    }

    /**
     * Add the checks of the plugin to the test settings page
     *
     * @return string HTML to show on the page
     */
    public function render_test_settings_checks(): string {
        return '';
    }

    /**
     * Notifies all subscribers about an event
     *
     * @param channel $channel
     * @param array|null $payload
     * @throws \Exception if the event could not be sent, for example when the realtime server is not available
     */
    abstract public function notify(channel $channel, ?array $payload = null): void;
}

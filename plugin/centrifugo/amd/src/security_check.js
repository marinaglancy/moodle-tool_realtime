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
 * Check on the test settings page that the Centrifugo server refuses what only Moodle may do
 *
 * Moodle cannot read the settings of the Centrifugo server, so the page asks the server, with a connection of its
 * own, to subscribe without a token and to publish. It uses new channels, so that no page receives what it publishes.
 *
 * @module     realtimeplugin_centrifugo/security_check
 * @copyright  Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {Centrifuge} from './centrifuge-lazy';

/** @var {Number} How long to wait for an answer of the server, in milliseconds */
const TIMEOUT = 5000;

/**
 * Whether the server accepted a request
 *
 * @param {Promise} request
 * @returns {Promise<Boolean>}
 */
const accepted = (request) => request.then(() => true, () => false);

/**
 * List the options of the server that let a browser subscribe without a token or publish
 *
 * @param {Object} params
 * @param {String} params.host the URL of the websocket
 * @param {String} params.token the connection token
 * @param {String} params.channel a new channel that the user may subscribe to
 * @param {String} params.subscriptiontoken the subscription token for this channel
 * @param {String} params.otherchannel a new channel without a subscription token
 * @returns {Promise<String[]>} rejected when the check could not connect
 */
export const check = async(params) => {
    const client = new Centrifuge(params.host, {token: params.token, timeout: TIMEOUT});
    try {
        client.connect();
        await client.ready(TIMEOUT);
        const options = [];
        if (await accepted(client.publish(params.otherchannel, {}))) {
            options.push('allow_publish_for_client');
        }
        const withoutToken = client.newSubscription(params.otherchannel);
        withoutToken.subscribe();
        if (await accepted(withoutToken.ready(TIMEOUT))) {
            options.push('allow_subscribe_for_client');
        }
        if (!options.includes('allow_publish_for_client')) {
            // A subscriber may publish only on the channel that it subscribed to.
            const withToken = client.newSubscription(params.channel, {token: params.subscriptiontoken});
            withToken.subscribe();
            await withToken.ready(TIMEOUT);
            if (await accepted(withToken.publish({}))) {
                options.push('allow_publish_for_subscriber');
            }
        }
        return options;
    } finally {
        client.disconnect();
    }
};

/**
 * Run the check and show its result
 *
 * @param {Object} params see check()
 */
export const init = async(params) => {
    const region = document.querySelector('[data-region="realtimeplugin_centrifugo-security-check"]');
    let type = 'warning';
    let message;
    try {
        const options = await check(params);
        if (options.length) {
            message = await getString('securitycheck_warning', 'realtimeplugin_centrifugo', options.join(', '));
        } else {
            type = 'success';
            message = await getString('securitycheck_ok', 'realtimeplugin_centrifugo');
        }
    } catch (error) {
        message = await getString('securitycheck_failed', 'realtimeplugin_centrifugo');
    }
    region.classList.replace('alert-info', 'alert-' + type);
    region.textContent = message;
};

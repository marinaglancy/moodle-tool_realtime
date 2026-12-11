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
/** @var {Number} The error code of Centrifugo when it refuses a request */
const PERMISSION_DENIED = 103;
/** @var {String} The page that explains the warning and how to fix it */
const TROUBLESHOOTING_URL = 'https://lmscloud.io/plugins/tool_realtime/troubleshooting';

/**
 * Whether the server accepted a request
 *
 * @param {Promise} request
 * @returns {Promise<Boolean>} false when the server refused it, rejected when the server did not answer
 */
const accepted = async(request) => {
    try {
        await request;
        return true;
    } catch (error) {
        if (error?.code === PERMISSION_DENIED) {
            return false;
        }
        throw error;
    }
};

/**
 * Whether the server accepted a subscription
 *
 * @param {Object} sub
 * @returns {Promise<Boolean>} false when the server refused it, rejected when the server did not answer
 */
const subscribed = (sub) => new Promise((resolve, reject) => {
    const timer = setTimeout(() => reject(new Error('The server did not answer the subscription')), TIMEOUT);
    sub.on('subscribed', () => {
        clearTimeout(timer);
        resolve(true);
    });
    sub.on('unsubscribed', (ctx) => {
        clearTimeout(timer);
        if (ctx.code === PERMISSION_DENIED) {
            resolve(false);
        } else {
            reject(new Error(ctx.reason));
        }
    });
    sub.subscribe();
});

/**
 * List the options of the server that let a browser subscribe without a token or publish
 *
 * Only a refusal of the server counts as a refusal. An option whose request the server did not answer is not
 * listed.
 *
 * @param {Object} params
 * @param {String} params.host the URL of the websocket
 * @param {String} params.token the connection token
 * @param {String} params.channel a new channel that the user may subscribe to
 * @param {String} params.subscriptiontoken the subscription token for this channel
 * @param {String} params.otherchannel a new channel without a subscription token
 * @returns {Promise<String[]|null>} the options that let a request through, null when the browser could not connect
 */
export const check = async(params) => {
    const client = new Centrifuge(params.host, {token: params.token, timeout: TIMEOUT});
    const options = [];
    /**
     * Send a request, and record the option when the server accepts it
     *
     * @param {String} option
     * @param {Function} request returns whether the server accepted it
     * @returns {Promise<Boolean>} whether the server answered
     */
    const step = async(option, request) => {
        try {
            if (await request()) {
                options.push(option);
            }
            return true;
        } catch {
            return false;
        }
    };
    try {
        client.connect();
        await client.ready(TIMEOUT);
    } catch {
        client.disconnect();
        return null;
    }
    const answered = await step('allow_publish_for_client', () => accepted(client.publish(params.otherchannel, {})));
    await step('allow_subscribe_for_client', () => subscribed(client.newSubscription(params.otherchannel)));
    // A subscriber may publish only on the channel that it subscribed to. Without the answer to the first request,
    // a publication by a subscriber does not tell which option let it through.
    if (answered && !options.includes('allow_publish_for_client')) {
        await step('allow_publish_for_subscriber', async() => {
            const sub = client.newSubscription(params.channel, {token: params.subscriptiontoken});
            if (!await subscribed(sub)) {
                throw new Error('The server refused the subscription with a token');
            }
            return accepted(sub.publish({}));
        });
    }
    client.disconnect();
    return options;
};

/**
 * Run the check and show a warning when the browser could not connect to the server, or when the server lets
 * browsers do what only Moodle may do
 *
 * @param {Object} params see check()
 */
export const init = async(params) => {
    const options = await check(params);
    let message;
    if (options === null) {
        message = await getString('connectfailed', 'realtimeplugin_centrifugo', params.host);
    } else if (options.length) {
        message = await getString('securitycheck_warning', 'realtimeplugin_centrifugo',
            {options: options.join(', '), url: TROUBLESHOOTING_URL});
    } else {
        return;
    }
    const region = document.querySelector('[data-region="realtimeplugin_centrifugo-security-check"]');
    region.innerHTML = message;
    region.classList.remove('d-none');
};

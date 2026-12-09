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
 * Real time events using Centrifugo
 *
 * @module     realtimeplugin_centrifugo/realtime
 * @copyright  2025 Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as PubSub from 'core/pubsub';
import * as RealTimeEvents from 'tool_realtime/events';
import * as Ajax from 'core/ajax';
import {Centrifuge, UnauthorizedError} from './centrifuge-lazy';

let params;
let centrifuge;
let wasConnected = false;

/**
 * Initialise plugin
 *
 * @param {Array} initParams
 */
export function init(initParams) {
    params = initParams;
    centrifuge = new Centrifuge(params.host, {token: params.token, getToken: getToken});
    centrifuge.on('disconnected', function() {
        PubSub.publish(RealTimeEvents.CONNECTION_LOST);
    });
    // When a socket drops, Centrifuge reconnects by itself. The subscriptions have no recovery, so the
    // publications that were sent in between are not delivered. The subscribe commands are already sent
    // when 'connected' is emitted, so the page may load its state at once.
    centrifuge.on('connected', function() {
        if (wasConnected) {
            PubSub.publish(RealTimeEvents.RESYNC);
        }
        wasConnected = true;
    });
}

const getToken = async() => {
    try {
        const response = await Ajax.call([{
            methodname: 'realtimeplugin_centrifugo_get_token',
            args: {},
        }])[0];
        params.token = response?.token;
    } catch (error) {
        params.token = null;
    }
    if (!params.token) {
        throw new UnauthorizedError();
    }
    return params.token;
};

/**
 * Request a subscription token for a channel
 *
 * @param {Object} ctx
 * @param {String} ctx.channel
 * @returns {Promise<String>}
 */
const getSubscriptionToken = async(ctx) => {
    let token;
    try {
        const response = await Ajax.call([{
            methodname: 'realtimeplugin_centrifugo_get_subscription_token',
            args: {channel: ctx.channel},
        }])[0];
        token = response?.token;
    } catch (error) {
        token = null;
    }
    if (!token) {
        throw new UnauthorizedError();
    }
    return token;
};

/**
 * Subscribe to events
 *
 * @param {String} hash
 * @param {Object} properties
 * @param {String|null} subscriptionToken
 */
export function subscribe(hash, properties, subscriptionToken = null) {
    if (!centrifuge) {
        // The plugin was not initialised, for example, guest access is not allowed.
        return;
    }

    // Allocate Subscription to a channel.
    const sub = centrifuge.newSubscription(hash, {token: subscriptionToken, getToken: getSubscriptionToken});

    // React on channel real-time publications.
    sub.on('publication', async(ctx) => {
        const payload = ctx.data.payload;
        var dataToSend = {...properties, payload};
        PubSub.publish(RealTimeEvents.EVENT, dataToSend);
    });

    // Trigger subscribe process.
    sub.subscribe();

    // Trigger actual connection establishment (does nothing if already connected or connecting).
    centrifuge.connect();
}

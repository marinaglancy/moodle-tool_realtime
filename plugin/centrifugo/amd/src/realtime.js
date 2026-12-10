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
import {setImplementation} from 'tool_realtime/api';
import {Centrifuge, SubscriptionState, UnauthorizedError, disconnectedCodes, subscribingCodes, unsubscribedCodes}
    from './centrifuge-lazy';

/** @var {Number} How long subscribe() waits for a subscription to start while the page is not paused, in ms */
const SUBSCRIBE_TIMEOUT = 10000;
/**
 * @var {String[]} The errors of the token request after which no token is renewed: the session ended
 *
 * Not 'requireloginerror': the token request gets it in maintenance mode, which is temporary.
 */
const FINAL_ERRORS = ['servicerequireslogin', 'invalidsesskey', 'noguest', 'realtimenotenabled'];

let params;
let centrifuge;
/** @var {Boolean} mayHaveMissedEvents the page may have missed events before the next connection */
let mayHaveMissedEvents = false;
/** @var {Boolean} resyncPending the page has connected again and gets RESYNC once its subscriptions have started */
let resyncPending = false;
let connectionLost = false;
let paused = false;
/** @var {Number} When the page was last resumed */
let resumedAt = 0;
/** @var {Set<String>} channels the hashes of the channels that the page receives events from */
const channels = new Set();
/**
 * @var {Object|null} renewal the last request that renewed the tokens: when it started, its channels and its promise
 */
let renewal = null;
/** @var {Set<Function>} waiting the callbacks of subscribe() that wait for their subscription to start */
const waiting = new Set();

/**
 * Tell the page once that it does not receive events any more
 */
const reportConnectionLost = () => {
    if (!connectionLost) {
        connectionLost = true;
        waiting.forEach((done) => done(false));
        PubSub.publish(RealTimeEvents.CONNECTION_LOST);
    }
};

/**
 * Publish RESYNC after the page has connected again, once all its subscriptions have started
 *
 * A subscription whose token expired while the page was disconnected starts later than the connection, after its
 * token was renewed.
 */
const resyncWhenSubscribed = () => {
    if (resyncPending && Object.values(centrifuge.subscriptions())
            .every((sub) => sub.state !== SubscriptionState.Subscribing)) {
        resyncPending = false;
        PubSub.publish(RealTimeEvents.RESYNC);
    }
};

/**
 * Initialise plugin
 *
 * @param {Array} initParams
 */
export function init(initParams) {
    if (centrifuge) {
        // The page subscribes to a channel after it has loaded.
        return;
    }
    params = initParams;
    centrifuge = new Centrifuge(params.host, {token: params.token, getToken: getToken});
    centrifuge.on('disconnected', (ctx) => {
        // A pause disconnects on purpose.
        if (ctx.code !== disconnectedCodes.disconnectCalled) {
            reportConnectionLost();
        }
    });
    // When a socket drops, Centrifuge reconnects by itself. The subscriptions have no recovery, so the
    // publications that were sent in between, or during a pause, are not delivered.
    centrifuge.on('connected', function() {
        if (mayHaveMissedEvents) {
            resyncPending = true;
            resyncWhenSubscribed();
        }
        mayHaveMissedEvents = true;
    });
    setImplementation({pause, resume, unsubscribe});
}

/**
 * Disconnect until resume(), called through tool_realtime/api
 *
 * The subscriptions are kept. Their tokens and the connection token are not renewed during the pause.
 */
function pause() {
    paused = true;
    mayHaveMissedEvents = true;
    centrifuge.disconnect();
}

/**
 * Connect again after pause(), called through tool_realtime/api
 *
 * Once connected, the page gets RESYNC, because the events that were sent during the pause are not delivered.
 * Expired tokens are renewed when connecting. After CONNECTION_LOST the page stays disconnected.
 */
function resume() {
    if (!paused) {
        return;
    }
    paused = false;
    resumedAt = Date.now();
    if (!connectionLost) {
        centrifuge.connect();
    }
}

/**
 * Get new tokens for the connection and for all channels of the page
 *
 * All tokens of the page expire at the same time, so Centrifuge asks for them together, and one request
 * renews them all: the tokens of a request are used until half of their lifetime has passed, or until the page
 * subscribes to a channel that the request did not have. The request
 * does not extend the session. When the session ended, the tokens are not renewed. Other errors, for example
 * a dropped network connection or a running upgrade, are retried later.
 *
 * @returns {Promise<Object>} the connection token and the tokens of the channels
 */
const renewTokens = async() => {
    if (!renewal || Date.now() - renewal.time > params.tokenlifetime * 1000 / 2 ||
            [...channels].some((hash) => !renewal.channels.includes(hash))) {
        const requested = [...channels];
        const promise = Promise.resolve(Ajax.call([{
            methodname: 'realtimeplugin_centrifugo_get_token',
            args: {channels: requested},
        }], true, true, true)[0]);
        renewal = {time: Date.now(), channels: requested, promise};
        // The next attempt after a failed request sends a new one.
        promise.catch(() => {
            if (renewal?.promise === promise) {
                renewal = null;
            }
        });
    }
    try {
        return await renewal.promise;
    } catch (error) {
        if (FINAL_ERRORS.includes(error?.errorcode)) {
            throw new UnauthorizedError();
        }
        throw error;
    }
};

/**
 * Get a new connection token, before the current one expires
 *
 * @returns {Promise<String>}
 */
const getToken = async() => {
    const response = await renewTokens();
    if (!response?.token) {
        throw new UnauthorizedError();
    }
    return response.token;
};

/**
 * Get a new token for a subscription, before its token expires
 *
 * The server gives a token only for the channels that a page subscribed to in the current session.
 * Without a token, the subscription ends.
 *
 * @param {Object} ctx
 * @param {String} ctx.channel
 * @returns {Promise<String>}
 */
const getSubscriptionToken = async(ctx) => {
    const response = await renewTokens();
    const token = response?.channels?.find((item) => item.channel === ctx.channel)?.token;
    if (!token) {
        throw new UnauthorizedError();
    }
    return token;
};

/**
 * Wait until a subscription has started
 *
 * During a pause, the subscription starts after resume(). When it has not started SUBSCRIBE_TIMEOUT after
 * subscribe() or resume(), for example because the server does not answer, the result is false. The subscription
 * keeps trying, and the page receives its events once it has started.
 *
 * @param {Object} sub
 * @returns {Promise<Boolean>} true once subscribed, false when the subscription or the connection ended, or on timeout
 */
const started = (sub) => new Promise((resolve) => {
    let timer = null;
    const done = (result) => {
        clearTimeout(timer);
        waiting.delete(done);
        resolve(result);
    };
    const expire = () => {
        const wait = paused ? SUBSCRIBE_TIMEOUT : resumedAt + SUBSCRIBE_TIMEOUT - Date.now();
        if (wait > 0) {
            timer = setTimeout(expire, wait);
        } else {
            done(false);
        }
    };
    timer = setTimeout(expire, SUBSCRIBE_TIMEOUT);
    waiting.add(done);
    sub.ready().then(() => done(true), () => done(false));
});

/**
 * Subscribe to events
 *
 * @param {String} hash
 * @param {Object} properties
 * @param {String|null} subscriptionToken the token that allows the user to subscribe to the channel
 * @returns {Promise<Boolean>} true once the page receives the events of the channel
 */
export function subscribe(hash, properties, subscriptionToken = null) {
    if (!centrifuge || connectionLost) {
        // The plugin was not initialised, for example, guest access is not allowed.
        return Promise.resolve(false);
    }
    const existing = centrifuge.getSubscription(hash);
    if (existing) {
        return started(existing);
    }

    // Allocate Subscription to a channel.
    channels.add(hash);
    const sub = centrifuge.newSubscription(hash, {token: subscriptionToken, getToken: getSubscriptionToken});

    // The subscription ended for good, for example the server refused to renew its token.
    sub.on('unsubscribed', (ctx) => {
        channels.delete(hash);
        if (ctx.code !== unsubscribedCodes.unsubscribeCalled) {
            reportConnectionLost();
        }
        resyncWhenSubscribed();
    });
    // The server ended the subscription on a working connection, for example because its token expired while the
    // token request failed, and Centrifuge subscribes again.
    sub.on('subscribing', (ctx) => {
        if (ctx.code !== subscribingCodes.subscribeCalled && ctx.code !== subscribingCodes.transportClosed) {
            resyncPending = true;
        }
    });
    sub.on('subscribed', resyncWhenSubscribed);

    // React on channel real-time publications.
    sub.on('publication', async(ctx) => {
        const payload = ctx.data.payload;
        var dataToSend = {...properties, payload};
        PubSub.publish(RealTimeEvents.EVENT, dataToSend);
    });

    // Trigger subscribe process.
    sub.subscribe();

    // Trigger actual connection establishment (does nothing if already connected or connecting).
    if (!paused) {
        centrifuge.connect();
    }
    return started(sub);
}

/**
 * Stop receiving the events of a channel, called through tool_realtime/api
 *
 * @param {String} hash
 */
function unsubscribe(hash) {
    centrifuge.removeSubscription(centrifuge.getSubscription(hash));
}

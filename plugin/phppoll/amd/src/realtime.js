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
 * Real time events
 *
 * @module     realtimeplugin_phppoll/realtime
 * @copyright  2020 Marina Glancy
 */

import * as PubSub from 'core/pubsub';
import * as RealTimeEvents from 'tool_realtime/events';
import {setImplementation} from 'tool_realtime/api';

/** @var {Number} The longest wait before polling again after errors, in milliseconds */
const MAX_RETRY_DELAY = 30000;
/** @var {String[]} The errors of poll.php after which the page stops polling: the session ended */
const FINAL_ERRORS = ['invalidchannel', 'requireloginerror', 'sessionexpired', 'realtimenotenabled'];
/** @var {Number} How much longer than the longest poll a request may take, in milliseconds */
const REQUEST_TIMEOUT_MARGIN = 10000;
/**
 * @var {Number} How much earlier than the events lifetime the page asks for a resync, in milliseconds
 *
 * The page measures the gap between polls in the browser, while the server deletes events by the time they were
 * stored. The two differ by the time that the requests take.
 */
const RESYNC_MARGIN = 30000;

var params;
/** @var {Array} The channels of the page, each with its hash and the id of the last event that the page has */
var channels = [];
var requestscounter = [];
var pollURL;
var ajax = new XMLHttpRequest();
var pollTimer = null;
/** @var {Number} The wait before polling again after errors, 0 when the last poll succeeded */
var retryDelay = 0;
/** @var {Number} When the last poll that succeeded ended, or when the page was initialised */
var lastSuccess = Date.now();
/** @var {Number} When the current request was sent */
var requestStart = null;
/** @var {Boolean} Paused by tool_realtime/api */
var paused = false;
/** @var {Boolean} The connection was lost and polling stopped for good */
var stopped = false;

/**
 * Stop polling for good and tell the page
 */
function connectionLost() {
    stopped = true;
    PubSub.publish(RealTimeEvents.CONNECTION_LOST);
}

/**
 * Make sure we don't send requests too often
 *
 * @returns {Boolean}
 */
function checkRequestCounter() {
    var curDate = new Date(),
        curTime = curDate.getTime();
    requestscounter.push(curTime);
    requestscounter = requestscounter.slice(-10);
    // The page waits at least the check interval between requests. If there were 10 requests in less than
    // 5 check intervals, it must be an error. Stop polling.
    if (requestscounter.length >= 10 && curTime - requestscounter[0] < params.timeout * 5) {
        connectionLost();
        return false;
    }
    return true;
}

/**
 * Schedule the next poll if one is not already scheduled or in-flight
 *
 * @param {Number} delay in milliseconds, the check interval by default
 */
function schedulePoll(delay = params.timeout) {
    if (pollTimer === null && !paused && !stopped) {
        pollTimer = setTimeout(poll, delay);
    }
}

/**
 * The request failed on the network, timed out, the server did not answer with JSON, or it answered with
 * a temporary error: poll again later
 *
 * The wait doubles after each error, from the check interval up to MAX_RETRY_DELAY. Polling again at the
 * check interval could trip the guard of checkRequestCounter() on a site with a short check interval.
 */
function onError() {
    retryDelay = retryDelay ? Math.min(retryDelay * 2, MAX_RETRY_DELAY) : params.timeout;
    schedulePoll(retryDelay);
}

/**
 * The server answered
 */
function onLoad() {
    let json = null;
    if (this.status === 200) {
        try {
            json = JSON.parse(this.responseText);
        } catch {
            json = null;
        }
    }
    if (!json) {
        onError();
        return;
    }
    if (json.success !== 1) {
        if (FINAL_ERRORS.includes(json.errorcode)) {
            connectionLost();
        } else {
            // A temporary error, for example during an upgrade of the site.
            onError();
        }
        return;
    }
    retryDelay = 0;
    if (params.eventslifetime && requestStart - lastSuccess > params.eventslifetime - RESYNC_MARGIN) {
        // The events that were stored since the last poll may have been deleted before this poll asked for them.
        PubSub.publish(RealTimeEvents.RESYNC);
    }
    lastSuccess = Date.now();

    // Process results - trigger all necessary Javascript/jQuery events.
    for (const event of json.events) {
        const channel = channels.find((item) => item.hash === event.hash);
        if (channel) {
            channel.fromid = Math.max(channel.fromid, event.id);
        }
        delete event.hash;
        PubSub.publish(RealTimeEvents.EVENT, event);
    }
    schedulePoll();
}

/**
 * Abort any in-flight request and pending timer
 */
function stopRequest() {
    if (pollTimer !== null) {
        clearTimeout(pollTimer);
        pollTimer = null;
    }
    // Abort in-flight request so it doesn't reschedule on completion.
    if (ajax.readyState !== 0 && ajax.readyState !== 4) {
        ajax.abort();
    }
}

/**
 * Abort any in-flight request and pending timer, then schedule a fresh poll
 */
function restartPoll() {
    stopRequest();
    schedulePoll();
}

/**
 * Stop polling until resume(), called through tool_realtime/api
 *
 * A request that waits for events holds a web worker on the server for as long as it lasts.
 */
function pause() {
    paused = true;
    stopRequest();
}

/**
 * Poll again after pause(), called through tool_realtime/api
 *
 * When the pause was longer than the time that events are kept, the next poll that succeeds publishes RESYNC.
 */
function resume() {
    if (!paused) {
        return;
    }
    paused = false;
    // Poll at once, but not sooner than the check interval after the last request, so that switching
    // tabs quickly does not trip the guard of checkRequestCounter().
    schedulePoll(requestStart === null ? 0 : Math.max(0, requestStart + params.timeout - Date.now()));
}

/**
 * Polls for events, schedules the next poll
 */
function poll() {
    pollTimer = null;
    if (!checkRequestCounter()) {
        // Too many requests, stop polling.
        return;
    }

    if (channels.length <= 0) {
        return;
    }

    ajax.onload = onLoad;
    ajax.onerror = onError;
    ajax.ontimeout = onError;
    // An aborted request is not polled again: the code that aborts it schedules the next poll.
    ajax.onabort = null;

    const query = channels.map((channel, i) => `channels[${i}]=` + encodeURIComponent(channel.hash) +
        `&fromids[${i}]=` + encodeURIComponent(channel.fromid)).join('&');

    ajax.open('POST', pollURL, true);
    ajax.timeout = params.maxduration + params.timeout + REQUEST_TIMEOUT_MARGIN;
    ajax.setRequestHeader("Content-type", "application/x-www-form-urlencoded");
    requestStart = Date.now();
    ajax.send(query);
}

/**
 * Initialise plugin
 *
 * @param {String} pollURLParam
 * @param {Number} timeout the check interval, in milliseconds
 * @param {Number} maxDuration the longest time that poll.php waits for events, in milliseconds
 * @param {Number} eventsLifetime how long the server keeps events, in milliseconds
 */
export function init(pollURLParam, timeout, maxDuration, eventsLifetime) {
    if (params) {
        // Log console dev error.
    } else {
        params = {
            timeout: timeout,
            maxduration: maxDuration,
            eventslifetime: eventsLifetime,
        };
        lastSuccess = Date.now();
    }
    pollURL = pollURLParam;
    setImplementation({pause, resume, unsubscribe});
}

/**
 * Subscribe to events
 *
 * Each channel is polled from its own last event, starting with the last event at its subscription.
 *
 * @param {String} hash
 * @param {Number} fromId the last event id when the channel was subscribed
 * @return {Boolean} false after CONNECTION_LOST
 */
export function subscribe(hash, fromId) {
    if (stopped) {
        return false;
    }
    if (!channels.length) {
        // The page did not poll while it had no channels, so it did not miss events.
        lastSuccess = Date.now();
    }
    if (!channels.some((channel) => channel.hash === hash)) {
        channels.push({hash, fromid: fromId});
    }
    restartPoll();
    return true;
}

/**
 * Stop polling for the events of a channel, called through tool_realtime/api
 *
 * Without channels, the page stops polling until the next subscription.
 *
 * @param {String} hash
 */
function unsubscribe(hash) {
    channels = channels.filter((channel) => channel.hash !== hash);
    restartPoll();
}

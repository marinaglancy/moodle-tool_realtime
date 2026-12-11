# Changeslog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.2.0] - 2026-12-11

### Added
- Support for pages that stay open for a long time: an event that tells the page that events may have been
  missed, pausing while the tab is hidden, and a check whether the current user receives events.
- Centrifugo backend works with the default configuration of the Centrifugo server. It no longer needs
  `allow_subscribe_for_client`.
- Pages can subscribe to a channel after they have loaded, and unsubscribe from it.
- The test settings page checks that the browser can connect to the Centrifugo server, and that the server refuses
  subscriptions without a token and publications from browsers.
- Centrifugo settings page links to the test settings page.

### Fixed
- PHP polling no longer stops receiving events after a network error, such as dropped wifi or a laptop that slept.
- PHP polling no longer occasionally misses an event on pages that listen to several real-time channels.
- While the Centrifugo server is unavailable, sending an event no longer waits for it every time.
- Privacy information for the PHP polling backend now declares the events that it keeps in the database
  for a few minutes.
- Centrifugo backend stops sending a channel's events to users a few minutes after their session ends, instead of never.
  This needs `allow_subscribe_for_client` to be off on the Centrifugo server, which 2.1.2 required to be on.
- Centrifugo backend no longer keeps the user's session alive while a page is open.
- PHP polling no longer returns events that were stored before the page subscribed to the channel.
- Privacy API of PHP polling deletes the stored events of a context when all its data is deleted.
- Open pages no longer stop receiving events for good after a temporary error of the site, such as a running upgrade.
- PHP polling no longer stops by itself when the check interval is shorter than half a second.
- PHP polling frees the web server worker when the user leaves the page, instead of holding it until the request timeout.
- PHP polling no longer fails to send an event when the channel details are longer than 100 characters.
- Test settings page refuses a burst of events that would take longer than 10 minutes.

## [2.1.2] - 2026-10-02

### Added
- Support for Moodle 5.2 and 5.3.

### Fixed
- Centrifugo backend no longer breaks the site administration pages in Moodle 5.3.
- Centrifugo backend now respects the "Allow guest users" setting. Previously guests could
  connect and receive real-time events even when this setting was disabled.
- A slow or unreachable Centrifugo server no longer makes page requests hang when real-time events are sent.
- Centrifugo backend no longer reports a lost connection several times on pages with multiple subscriptions.
- PHP polling "Check interval" setting only accepts numbers. Other values broke pages that use real-time events.
- Privacy information for the Centrifugo backend now declares the user id and event data sent to the Centrifugo server.

## [2.1.1] - 2026-03-06

### Fixed
- Recompiled stale JS files for phppoll.

## [2.1.0] - 2026-03-06

### Changed
- PHP polling plugin uses session-based authentication instead of user keys.
- Client-to-server push uses a direct AJAX endpoint instead of a web service.

### Added
- Setting to allow guest users to subscribe to realtime events.
- Test settings page shows links to plugin settings and management pages.

## [2.0.0] - 2026-02-19

### Changed
- Minimum required Moodle version raised to 4.5.

### Added
- Centrifugo subplugin.
- Test settings page.

### Removed
- Pusher subplugin.

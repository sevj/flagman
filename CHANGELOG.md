# Changelog

All notable changes to **Flagman** are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Signals from the products through switchyard-contracts 0.3: `SignalEvent`s heard on the event dispatcher (and
  evaluated through Messenger when it is there), `SignalState`s asked on every tick, and the alert type catalog.
  The health checks of the suite are a state source of their own (`switchyard.health.check`).
- Rules stored in the database: alert type, filters on attributes, a count within a window for events, a duration
  and an optional threshold for states, severity, grouping by subject or for the whole rule, recipients (users,
  roles, addresses, channels) and whether to say when it is resolved.
- Alerts: one open alert per key with its occurrences and timeline, acknowledgement, resolution by hand or by
  itself (state back to normal, or a quiet window for events), silences of everything, a rule or one alert.
- Notifications on opening and resolution: emails through Mailer, chat channels through Notifier DSN, webhooks;
  three attempts, then the failure is recorded. User preferences (minimum severity, muted products) never hold
  back a critical alert. Emails carry a signed link to acknowledge.
- Commands `flagman:setup`, `flagman:evaluate`, `flagman:prune`, `flagman:channel:test`; Headway runs the
  evaluation every minute and the pruning every night when it is installed.

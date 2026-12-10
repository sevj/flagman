# Changelog

All notable changes to **Flagman** are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.6.0] - 2026-12-10

### Added
- Digests: recurring emails that sum up a period across the installed products, every day or every week at a set
  time and timezone, configured on a new screen (`/switchyard/flagman/digests`) with their sections and their
  recipients (users, roles, addresses). Each product offers its sections through switchyard-contracts'
  `Digest\DigestSectionProviderInterface`; Flagman gives the alerts of the period. A section with nothing to say is
  left out, and a digest whose sections are all empty is not sent unless asked. Users get their copy in their
  language, without the products they muted. `flagman:evaluate` sends the digests that are due, once even after a
  pause, and tries failed sends again for the same period. The editor shows a preview of the email, and "Send it to
  me" sends the latest period to oneself. They replace Fluxx's daily recap, removed in Fluxx 2.8.

### Changed
- Alert emails look like the suite: dark, the amber accent, the alert's tone on the message's left edge, drawn with
  switchyard-ui's email layout. Acknowledge is the primary button; when there is nothing to acknowledge (a
  resolution, a test), Open the alert is. The text version does not change.

### Upgrade notes
- Run `bin/console switchyard:setup` (or `flagman:setup`, `--dump-sql` for a migration): a `flagman_digest` table,
  and a `digest_id` column with its index and foreign key on `flagman_delivery`.
- Requires switchyard-contracts 1.8 for the digest contracts.
- Requires switchyard-ui 1.10 for its email layout. A host that overrides `@Flagman/email/alert.html.twig` keeps its
  own template.

## [1.5.0] - 2026-12-09

### Added
- `flagman_list_alerts`, `flagman_get_alert` and `flagman_list_silences`, offered to coding agents through the
  suite's MCP server (switchyard-kit 1.10) to users who can open Flagman: the open alerts worst first (and those
  resolved in a window), one alert with its rule, its timeline, the silence over it and the tool that follows the
  object it is about, and the silences in force with the alerts each one hides. Nothing to configure; the tools
  appear once the kit's MCP server is on and the dashboard is.

## [1.4.0] - 2026-12-06

### Added
- Every route of Flagman carries the suite's route zone in its defaults, `_zone: Switchyard` and `_subzone: Flagman`, so a tool
  that groups the application's routes, such as Hotbox, files them under Switchyard › Flagman with nothing for the host to declare.

### Changed
- Flagman's home page tells the day, in the form every Switchyard product now shares: the verdict (the open alerts
  nobody has taken and the critical checks, red when one is critical) with the alerts opened today and those taken or
  silenced; the alerts opened hour by hour since midnight with the critical ones in red (switchyard-ui's
  `sy_pulse()`); the alerts to handle, the gravest first, then the oldest (five, then a link to all of them); and,
  under "Right now", the silences going on then the latest event of each alert (opened, acknowledged, resolved). The
  day is counted by hour in one grouped query, the alerts resolved last in one limited query; the open alerts are
  those already read.

### Upgrade notes
- The home page needs switchyard-ui 1.8 (`sy_pulse()`, `Switchyard\Ui\Chart\DayPulse`).

### Fixed
- The silences screen names a silenced rule from the rules read once for the request, not with one query per silence.
- A Flagman page no longer reads the rules, the active silences, the last tick, the open alerts and their counts twice, once for itself and once for
  the product's health in the suite's shell: the storage keeps what it read for the request (a write, the end of the
  request or five seconds forget it).

## [1.3.3] - 2026-12-04

### Changed
- Far fewer queries on Flagman's home and on the suite's general page. The "Signal sources" check says what the last
  evaluation found, instead of reading every product's signals again each time a page shows it; until the first
  evaluation, it still reads them. The open alerts are counted once per page.

## [1.3.2] - 2026-12-04

### Changed
- Fewer queries: the alerts' screens and the home page read the active silences once instead of once per open alert,
  the rules' screen reads the last alert of every rule together, and the suite's pages that show several alerts, or the
  alerts about several objects (the steps of a run), read them in one query each (switchyard-kit 1.7.1).
- Requires switchyard-kit 1.7.1.

### Fixed
- "My notifications" was a 500 in a host that signs its own users in instead of turning the suite's users on: the page
  linked to an account page that does not exist there.

## [1.3.1] - 2026-12-04

### Fixed
- The "Create an alert" link other products show on their pages no longer runs every health check of the suite to
  know whether its alert type exists: on a page of an API in Tollbooth, that was some fifty queries. The checks run
  only in the rule editor of the health check type, which lists them; the other screens and the evaluation read the
  catalog without them.

## [1.3.0] - 2026-12-01

### Added
- Flagman's part of the suite's activity page (switchyard-kit 1.6): the alerts that fired over the last week and
  those resolved since, each as the subject of its line, for a user who may view Flagman. An alert stays on its own
  line: it is folded into a run only once signals name their object.

### Changed
- An alert's message, the empty alert lists and the rules' notice show the mark of each product they name ("No
  Fluxx worker reads the queue").

### Upgrade notes
- Requires switchyard-kit 1.6, switchyard-ui 1.7 and switchyard-contracts 1.6.

## [1.2.0] - 2026-12-01

### Added
- An alert can be linked from another product: `flagman:alert:<id>` resolves to the alert's page, named after
  its rule (or its alert type once the rule is deleted), through the resolver Flagman already registers for its
  rules (`switchyard.reference_resolver`).
- The alerts another product's object raised are listed for that object's page: Flagman registers
  `Flagman\Dashboard\Suite\FlagmanCausedAlerts`, tagged `switchyard.caused_objects_provider`
  (switchyard-contracts' `CausedObjectsProviderInterface`). Asked for a Fluxx step, a Headway execution or a
  Tollbooth call, it returns the alerts, open or resolved, whose subject is exactly that object, and the
  grouped alerts that received a signal about it, the latest opened first, as `flagman:alert:<id>` references.

### Upgrade notes
- Two indexes make that lookup fast: `flagman_alert_by_subject` (subject, opened_at) on the alerts and
  `flagman_entry_by_subject` (subject) on their timeline. Run `bin/console switchyard:setup` (or
  `flagman:setup`) to add them; no row is converted, and Flagman works without them in the meantime.

## [1.1.0] - 2026-11-30

### Added
- The "mailer" health check warns when no sender is configured: neither `flagman.sender` nor a `From` header or
  envelope sender for every email in `framework.mailer`. Every alert email failed then ("An email must have a From
  or a Sender header") without any check saying so.

## [1.0.0] - 2026-11-30

### Added
- The suite's links (switchyard-contracts' experimental `Link`, drawn by switchyard-kit's yard plan): each enabled
  rule declares that it watches the signals of its alert type's product, or of one object when its filter names
  exactly one (a Tollbooth source, a Fluxx workflow, a Headway job). `flagman:rule:<id>` resolves to the rule.
- `AlertRuleLinkInterface` (switchyard-contracts 1.4): products ask Flagman for the address of a new rule on one of
  their objects, and show "Create an alert" only when Flagman answers (switchyard-kit's `sy_alert_rule_url()`).
  The rule editor takes `filters[<attribute>]=<value>` in its address: the object becomes the filter and is added
  to the name; an attribute or value the type does not declare is ignored. Nothing for a user who may not edit rules.
- A home page, the entry of Flagman (`/switchyard/flagman/`, first item of the menu and the product's home route).
  It says in one large sentence how Flagman is doing, and holds links only, no actions:
  - when something needs someone: the open alerts nobody has taken (neither acknowledged nor silenced) and the
    critical checks, such as an evaluation that stopped, each with its message and time, and one button to the
    alerts;
  - else "Nothing to report.", whether the open alerts are all taken, and the last alert resolved.

  No figures: they stay on the alerts, rules and channels screens. A failing channel is a warning of the health
  page. It refreshes itself with the live indicator.

### Changed
- **Typed columns (breaking for anything that reads the tables directly).** Times are date columns
  (`utc_datetime_immutable` from switchyard-kit: `timestamp` on PostgreSQL, `datetime` on MySQL), always UTC,
  instead of `Y-m-d H:i:s` strings; the rules' recipients and filters and the alerts' and signals' attributes
  are `json` columns. Foreign keys tie entries and deliveries to their alert and pending states to their rule
  (`ON DELETE CASCADE`). An alert keeps its rule id after the rule is deleted, so that column has none.
- The tables are declared to switchyard-kit (`Storage\FlagmanSchema`, tag `switchyard.schema`):
  `bin/console switchyard:setup` creates and updates them with every other product's, and `flagman:setup` still
  does Flagman's only. On an existing install, the upgrade step `0.3-typed-columns` runs once: it deletes the
  entries, deliveries and pending states whose alert or rule is gone (they would block the foreign keys),
  empties blank dates and JSON, then converts the columns, keeping every row. Requires switchyard-kit with
  `switchyard:setup` (branch `feature/storage`).
- The Health page is gone, and so is its menu item: Flagman's health is its block of the Switchyard suite's
  general page (`/switchyard#flagman`, switchyard-kit's `ProductHealthDetailsProviderInterface`), where
  `/health` leads with a 301. The block shows the open alerts and the age of the last evaluation in its head,
  the checks (channels and silences lead to their screens), and who watches the watcher as a fact. The home
  page's critical checks lead to the block.
- From the UI audit:
  - a filter with many choices (the suite's health checks) is folded per product, without the product repeated;
  - times out of today carry their day: notifications, timeline, acknowledged, last alert of a rule;
  - the past silences say from, to, how long, whether ended early, then the reason and who;
  - the suggestions line up with the rules table;
  - every way to a new rule reads "New rule…".
- No descriptive line under the page titles: the line under a title only holds identifiers and figures.
- An open rule has a header and tabs: **Configuration** (the editor and the rule in words) and **Alerts** (what it
  opened in the last 30 days, the open count on the tab). The header silences the rule or deletes it.
- The alerts list, an alert, the channels and the health page refresh themselves with switchyard-ui's live
  indicator (`sy_live()`).
- A send that fails is tried again later instead of three times in a row: 1, 5 then 15 minutes after, by
  `flagman:evaluate`, then failed for good. Meanwhile it shows as **retrying** with the time of the next try,
  on the alert and the channels. A silence that starts in between holds it back; a test still answers at once.

### Upgrade
- Run `bin/console flagman:setup` again (or `--dump-sql` for a migration): the delivery table gets a `retry_at`
  column and an index.

## [0.2.2] - 2026-11-28

### Changed
- Product marks everywhere a product is named: the product filter of the alerts, recipient roles ("fluxx
  operators"), the subjects of alerts and timelines; the suite's health checks show as "suite".
- Confirmations say what they do: a short question, what happens, the object and a button named after the
  action, through switchyard-ui's `data-confirm-*` attributes (its dialog replaces the browser's `confirm()`).

## [0.2.1] - 2026-11-28

### Fixed
- The links health check reads `framework.router.default_uri` instead of the current request, and accepts
  `localhost` addresses: it warned in every host that had set it, the demo included.

## [0.2.0] - 2026-11-28

### Changed
- Requires switchyard-kit 1.0 and switchyard-ui 1.0. The launcher line is `tagline()`; recipients are read
  through the kit's `UserManager`; the asset route is imported as the `switchyard_ui` route type.

### Added
- Tests with the suite users and a firewall: recipients by role, permissions of the screens, My notifications,
  and the acknowledge link of an email working without signing in.

## [0.1.0] - 2026-11-28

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
- Screens under `/switchyard/flagman` on switchyard-kit and switchyard-ui, in English and French: alerts, alert
  (timeline, notifications sent, acknowledge with a note, resolve, silence), rules with suggestions from the
  installed products, rule editor, silences, channels with Send a test, health. "My notifications" at
  `/switchyard/me/notifications` (minimum severity, muted products). Permissions from `ROLE_FLAGMAN_VIEWER`,
  `ROLE_FLAGMAN_OPERATOR` and `ROLE_SWITCHYARD_ADMIN`.
- Suite providers: product, navigation, health, home summary, and with switchyard-kit 0.4 the critical alerts in
  the suite bar and "My notifications" in the user menu.
- Commands `flagman:setup`, `flagman:evaluate`, `flagman:prune`, `flagman:channel:test`, `flagman:rule:create`; Headway runs the
  evaluation every minute and the pruning every night when it is installed.

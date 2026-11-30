# Flagman

Symfony bundle that turns what the Switchyard products detect into alerts sent to people: rules, grouped alerts, acknowledgement, silences, channels. Fifth product of the Switchyard suite.

Design: `docs/design/flagman.md` in the switchyard repository (`../switchyard`), with `docs/design/suite.md` for the suite's conventions, extension points and roles. Screens mockup: `docs/mockup/build.py` (writes `screens.html`; run with `py -3`). Read the design's section before starting a feature.

Decided with the user (2026-11-28): rules live in the database and are edited from the screens; no rule is created at install (the rules screen offers suggestions from the installed products); thresholds of measured states are set in the rule; channels (chat, webhook) are declared in configuration with their DSN in the environment; recipients are users or roles, free email addresses and channels; users have preferences (minimum severity, muted products) that never hold back a critical alert; no escalation for now; the acknowledge link of an email works without signing in (signed, 7 days, one POST button).

## Workflow

- One feature or fix per branch, cut from `main`: `feature/<name>`, `fix/<name>`. Never commit feature work on `main`.
- A branch is merged into `main` with `git merge --no-ff` once the feature is complete and `composer qa` is green.
- Releasing needs a check in a real host first (the suite demo, owned by the orchestrator session).
- Git over SSH only (`git@github.com:sevj/flagman.git`).
- The branch fills the `[Unreleased]` section of `CHANGELOG.md` as it goes. At merge time, the release commit on `main` turns `[Unreleased]` into the new version with its date, then the version is tagged `vX.Y.Z`.
- Commit messages in English, imperative mood, one concern per commit.
- switchyard-contracts, switchyard-kit, switchyard-ui and Fluxx belong to the orchestrator session: propose changes on a branch, never commit on their `main`.

## Running things

PHP is not installed on the host: everything runs in Docker. `vendor/` and the caches live in Docker volumes, never on the Windows bind mount. The `php` service is capped at 2 CPUs.

```
docker compose run --rm php composer install
docker compose run --rm php composer qa        # cs, stan, deptrac, test
docker compose run --rm php composer cs-fix
```

To see a page, drive headless Edge over CDP as `../tollbooth/scripts/browse.ts` does, on a port no other project uses (Flagman: 9481). Never open a visible browser window.

## Architecture

- `FlagmanBundle` extends `AbstractBundle`; configuration under `flagman:`.
- Modules under `src/`, boundaries enforced by `deptrac.yaml`:

  | Module | Role |
  | --- | --- |
  | `Signal` | Catalog of alert types, listening for `SignalEvent`, collecting `SignalState`s, the kit's health checks as a state source |
  | `Rule` | Rules, their conditions, filters and recipients, storage, suggestions |
  | `Alert` | Alerts, occurrences, silences, storage |
  | `Evaluation` | Turning signals into alerts: on each event, and on the tick (states, windows, automatic resolution) |
  | `Notification` | Who gets what (recipients, user preferences), sending through Mailer and Notifier, the delivery log |
  | `Dashboard` | Screens, suite providers, access |
  | `Health`, `Command` | Health checks, console commands |
- Times are date columns (`utc_datetime_immutable` from switchyard-kit), written as UTC `Y-m-d H:i:s`. JSON in `json` columns. Storage with DBAL only; the tables are declared in `Storage\FlagmanSchema` for `switchyard:setup`, and a change of a column's type comes with an upgrade step.
- Listeners and handlers stay thin. Logic lives in small services named after their intent. Constructor injection, `final` classes, `readonly` wherever possible.

## Suite conventions

- Everything Flagman puts in the host is prefixed `flagman`: services, parameters, routes (`flagman_*`), tables (`flagman_*`), transports, commands (`flagman:*`), translation domain `flagman`.
- Back office under `/switchyard/flagman/...`, pages extending switchyard-kit's `@SwitchyardKit/shell.html.twig`, drawn only with switchyard-ui components (`sy-*` classes, `sy_*` helpers).
- Severities map to tones (critical bad, warning warning, info info); alert states too (open neutral, acknowledged waiting, resolved ok, silenced off). Never colours.
- Roles: `ROLE_FLAGMAN_VIEWER`, `ROLE_FLAGMAN_OPERATOR`, plus `ROLE_SWITCHYARD_ADMIN` (rules, silences of everything).
- Shortcuts shown: `Ctrl K` (suite search), `/` (page filter). Never show `⌘`.
- Every visible string in English and French.

## Code style

- PHP 8.4. `declare(strict_types=1)`, constructor promotion, enums, `readonly`.
- Everything in English: code, config keys, translation keys, commits.
- No comments. PHPDoc only when it carries information PHP types cannot express.
- php-cs-fixer with the `@Symfony` rule set, PHPStan at level max.

## Tests

- Unit tests for code that carries logic (conditions, grouping, resolution, recipients and preferences). No tests for getters or trivial wiring.
- Functional tests through a test kernel for the event flow and the screens.
- Layout: `tests/Unit`, `tests/Functional`, `tests/Fixtures`.

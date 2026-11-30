# Flagman

Symfony bundle that turns what the Switchyard products detect into alerts sent to people: rules, grouped alerts, acknowledgement, silences, channels. Part of the [Switchyard](https://github.com/sevj/switchyard) suite.

This file guides an agent that develops Flagman itself. To use Flagman in an application, read `README.md`.

Design: `docs/design/flagman.md` in the switchyard repository (`../switchyard`), with `docs/design/suite.md` for the suite's conventions, extension points and roles, and `docs/storage.md` for storage. Screens mockup: `docs/mockup/build.py` (writes `screens.html`; run with `py -3`). Read the relevant section before starting a feature.

Decided with the user (2026-11-28): rules live in the database and are edited from the screens; no rule is created at install (the rules screen offers suggestions from the installed products); thresholds of measured states are set in the rule; channels (chat, webhook) are declared in configuration with their DSN in the environment; recipients are users or roles, free email addresses and channels; users have preferences (minimum severity, muted products) that never hold back a critical alert; no escalation for now; the acknowledge link of an email works without signing in (signed, 7 days, one POST button).

## Workflow

- Default branch: `main`. One feature or fix per branch, cut from it: `feature/<name>`, `fix/<name>`. Never commit on the default branch.
- A branch is merged with `git merge --no-ff` once the feature is complete and `composer qa` is green.
- Merging into the default branch, pushing it, tagging and releasing are asked to the user first. Feature branches can be pushed.
- Git over SSH only (`git@github.com:sevj/flagman.git`).
- `CHANGELOG.md` follows Keep a Changelog 1.1.0. The branch fills `[Unreleased]` as it goes, with *Upgrade notes* whenever the host application has something to do; entries are written for the host developer, in full sentences. The release commit turns `[Unreleased]` into the version with its date, then the version is tagged `vX.Y.Z`.
- Commit messages in English, imperative mood, one concern per commit.
- A change another Switchyard package needs (switchyard-kit, switchyard-ui, switchyard-contracts, another product) goes on a branch of that package, never on its default branch.
- A branch that needs an unreleased version of another Switchyard package declares it in `composer.json`, with that package's `vcs` repository (`"no-api": true`): `"sevj/switchyard-kit": "dev-feature/storage as 1.4.0"`, the version being the one it will be released as. `composer install` then works from a fresh clone; the release replaces it with the released constraint.

## Running things

PHP is not installed on the host: everything runs in Docker. `vendor/` and the caches (test kernel, PHPStan, php-cs-fixer) live in Docker volumes, never on the Windows bind mount: it is slow, and it makes Symfony's glob discovery skip classes in kernel tests (false "Cannot autowire" failures). Containers are capped at 2 CPUs.

```
docker compose run --rm php composer install
docker compose run --rm php composer qa        # cs, stan, deptrac, test
docker compose run --rm php composer test      # PHPUnit only
docker compose run --rm php composer cs-fix
```

- Read the exit code of the command itself (`composer qa; echo $?`), never through a pipe.
- `FlagmanSchemaTest` also runs the conversion on PostgreSQL when `FLAGMAN_TEST_POSTGRES_URL` holds a connection URL.
- To see a page, drive headless Edge over CDP as `../tollbooth/scripts/browse.ts` does, on this repository's own port (9481). Never open a visible browser window.

## Architecture

- `FlagmanBundle` extends `AbstractBundle`; configuration under `flagman:`.
- Modules under `src/`, boundaries enforced by `deptrac.yaml`:

  | Module | Role |
  | --- | --- |
  | `Signal` | Catalog of alert types, listening for `SignalEvent`, collecting `SignalState`s, the kit's health checks as a state source |
  | `Rule` | Rules, their conditions, filters and recipients, suggestions |
  | `Alert` | Alerts, occurrences, silences |
  | `Evaluation` | Turning signals into alerts: on each event (through Messenger when it is there), and on the tick (states, windows, automatic resolution) |
  | `Notification` | Who gets what (recipients, user preferences), sending through Mailer and Notifier, the delivery log and its retries |
  | `Storage` | The DBAL storage of rules, alerts and deliveries, and `FlagmanSchema` |
  | `Dashboard` | Screens, suite providers, access |
  | `Health`, `Command` | Health checks, console commands |

- Products never depend on Flagman: they emit through switchyard-contracts' `Signal` interfaces (`SignalEvent`, `SignalStateProviderInterface`, `AlertTypeProviderInterface`), and Flagman picks the services up by autoconfiguration.

## Storage

Tables follow the suite's conventions (`docs/storage.md` in switchyard): dates in switchyard-kit's `utc_datetime_immutable` (written and read in UTC), structured data in `json`, flags in `boolean`, foreign keys inside the product only (entries and deliveries to their alert, pending states to their rule, all `ON DELETE CASCADE`; none from an alert to its rule, so an alert keeps its history when the rule goes). The tables are declared in `Storage\FlagmanSchema` for `switchyard:setup` and `flagman:setup`; a change that converts existing rows is an `UpgradeStep` there, named after the version (unique within the product). Hand-written SQL takes table names from the configurable prefix, never literals.

## Suite conventions

- Everything Flagman puts in the host is prefixed `flagman`: services, parameters, routes (`flagman_*`), tables (`flagman_*`), transports, cache pools, commands (`flagman:*`), translation domain `flagman`.
- Back office under `/switchyard/flagman/...`, pages extending switchyard-kit's `@SwitchyardKit/shell.html.twig`, drawn only with switchyard-ui components (`sy-*` classes, `sy_*` helpers, `--sy-*` tokens). Check `../switchyard/docs/design/ui-catalog.html` and `suite-pages.html` before drawing a screen.
- States map to tones (ok, running, waiting, warning, bad, neutral, info, off), never to colours. Severities: critical bad, warning warning, info info. Alert states: open neutral, acknowledged waiting, resolved ok, silenced off.
- A product named on a screen shows its mark (`sy_product()`). Confirmations use `sy-dialog`, never the browser's `alert()` or `confirm()`.
- Roles: `ROLE_FLAGMAN_VIEWER`, `ROLE_FLAGMAN_OPERATOR`, plus `ROLE_SWITCHYARD_ADMIN` (rules, silences of everything).
- Shortcuts shown: `Ctrl K` (suite search), `/` (page filter). Never `⌘`.
- Every visible string goes through translations, in English and French, with stable keys grouped by screen (`flagman.rules.title`).
- A product never depends on another product: what two products share goes through switchyard-contracts, what appears in the back office through switchyard-kit. Heavy optional dependencies stay in `suggest` (Slack, Teams, HttpClient for webhooks), and their adapters are registered only when the library is installed.

## Public API and versioning

Semantic Versioning. The README has no *Versioning* section yet; until it does, the public API is the configuration under `flagman:`, the console commands and their options, the routes and roles, and every class not marked `@internal`. Everything else may change in any release.

- Removing or renaming a public class, attribute, interface method, configuration key, command or option is major.
- Adding a method to an interface hosts implement is major, unless it comes with a default.
- New classes, attributes, optional configuration keys, commands and options are minor. Fixes and refactors that keep the public API are patches.
- While the version is `0.x`, a minor may break; its changelog then says so under *Upgrade notes*.

## Code style

- PHP 8.4. `declare(strict_types=1)`, constructor promotion, enums, `final` classes, `readonly` wherever possible.
- Everything in English: code, configuration keys, translation keys, commits.
- Comments say why, never what. PHPDoc only for what PHP types cannot express: generics, array shapes, `@internal`.
- php-cs-fixer with the `@Symfony` rule set, PHPStan at level max, deptrac for the module boundaries.
- Listeners, controllers and handlers stay thin. Logic lives in small services named after their intent, with constructor injection.

## Tests

- Unit tests for code that carries logic (conditions, grouping, resolution, recipients and preferences). No tests for getters or trivial wiring.
- Functional tests through a test kernel for the wiring, the event flow and the screens.
- Layout: `tests/Unit`, `tests/Functional`, `tests/Fixtures`.

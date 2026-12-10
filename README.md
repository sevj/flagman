# Flagman

Flagman turns what the [Switchyard](https://github.com/sevj/switchyard) products detect into alerts sent to
people: failed or stuck workflow runs in Fluxx, API error rates in Tollbooth, failed or missed jobs in
Headway, critical health checks of the suite. Rules decide what becomes an alert, how serious it is and who is
told; one alert groups the occurrences of a problem, can be acknowledged and silenced, and resolves itself when
the problem is gone.

Status: 0.2, on switchyard-kit 1.0. Design: `docs/design/flagman.md` in the switchyard repository.

Requires PHP 8.4, Symfony 7.4 or 8.x, Doctrine DBAL 4 and Symfony Mailer. The screens need
[switchyard-kit](https://github.com/sevj/switchyard-kit) and [switchyard-ui](https://github.com/sevj/switchyard-ui).

## Install

```bash
composer require sevj/flagman
```

```php
// config/bundles.php
Flagman\FlagmanBundle::class => ['all' => true],
```

```yaml
# config/routes/flagman.yaml
flagman:
    resource: '@FlagmanBundle/config/routes.php'
```

```bash
bin/console switchyard:setup         # the tables of every Switchyard product installed, Flagman's included
bin/console flagman:setup            # or Flagman's only (--dump-sql to put them in a migration)
```

Both create the tables or bring them to the installed version, converting the existing rows when a version
changes a column's type.

Then run the evaluation every minute. With [Headway](https://github.com/sevj/headway) installed there is nothing
to do: it runs `flagman:evaluate` every minute and `flagman:prune` every night. Otherwise, a cron:

```
* * * * * bin/console flagman:evaluate
```

## Configure

```yaml
# config/packages/flagman.yaml
flagman:
    connection: default                 # the DBAL connection of the tables
    sender: 'alerts@example.com'        # From of the emails; null keeps the Mailer default
    retention: 90                       # days a resolved alert is kept
    channels:                           # chat and webhook channels rules can send to
        ops_teams: '%env(FLAGMAN_TEAMS_OPS_DSN)%'     # microsoftteams://…  (symfony/microsoft-teams-notifier)
        dev_slack: '%env(FLAGMAN_SLACK_DEV_DSN)%'     # slack://TOKEN@default?channel=alerts  (symfony/slack-notifier)
        pager: '%env(FLAGMAN_PAGER_WEBHOOK_URL)%'     # https://…: a JSON POST (symfony/http-client)
```

- **Links in notifications** need the router to know the public address: set `framework.router.default_uri`.
- **Events are evaluated through Messenger** when it is there. Route `Flagman\Evaluation\EvaluateSignal` to an
  async transport so a request or a worker that emits a signal never waits for the rules and the sending.
- **A failed send is tried again** 1, 5 then 15 minutes later by `flagman:evaluate`, then recorded as failed;
  the channels page and the suite health show a channel whose last sends failed.
- **Acknowledge from an email**: the link opens a page with one button, so mail scanners that follow links
  acknowledge nothing. It is signed and valid 7 days, and works without signing in: let it through your firewall
  if your back office needs a sign-in, before the rule that protects `/switchyard`: `{ path: ^/switchyard/flagman/acknowledge/, roles: PUBLIC_ACCESS }`.

## Use

Rules live in the database and are edited on the screens (`/switchyard/flagman/rules`). Nothing is created at
install: the rules screen suggests what the installed products can report. Each user chooses what they receive
in **My notifications** (`/switchyard/me/notifications`); a critical alert always gets through.

**Digests** (`/switchyard/flagman/digests`) sum up a period in one email, every day or every week at a set time
and timezone: each installed product offers its sections (Flagman: the alerts of the period), and a digest shows
those chosen, to users, roles and addresses. A section with nothing to say is left out; a digest whose sections
are all empty is not sent unless asked. Users get their copy in their language, without the products they muted.
`flagman:evaluate` sends the digests that are due; a digest missed while nothing ran goes out once, for its latest
period. The editor shows a preview, and **Send it to me** sends the latest period to oneself.

Permissions: `ROLE_FLAGMAN_VIEWER` reads, `ROLE_FLAGMAN_OPERATOR` acknowledges, resolves and silences a rule or
an alert, `ROLE_SWITCHYARD_ADMIN` edits rules and silences everything.

## Emitting signals from a product

A product never depends on Flagman. It uses the `Signal` contracts of
[switchyard-contracts](https://github.com/sevj/switchyard-contracts):

- dispatch a `SignalEvent` on the event dispatcher when something happens (a run failed);
- implement `SignalStateProviderInterface` for conditions asked again every minute (no live worker, an error
  rate);
- implement `AlertTypeProviderInterface` to list what it can emit, with the attributes rules filter on;
- implement `Digest\DigestSectionProviderInterface` to give its sections to the digests: the types it offers,
  and for a period a `DigestSection` as data (figures, cards, a table of what needs a look, a link), which
  Flagman draws with the suite's email layout.

Services implementing these interfaces are picked up automatically. The health checks of the suite are a source
of their own: any critical check can alert without the product writing anything.

## Commands

| Command | |
|---|---|
| `flagman:setup` | create or update the tables |
| `flagman:evaluate` | states, windows and automatic resolution, retries, due digests (every minute) |
| `flagman:prune` | delete the alerts resolved long ago |
| `flagman:channel:test <channel>` | send a test message, or `email:<address>` |
| `flagman:rule:create <type> <name>` | create a rule from a script (`--role`, `--email`, `--channel`, `--filter attr=value`, `--count`, `--window`, `--duration`, `--threshold`, `--if-missing`) |

## License

MIT, see [LICENSE](LICENSE).

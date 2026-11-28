# Flagman

Flagman turns what the [Switchyard](https://github.com/sevj/switchyard) products detect into alerts sent to
people: failed or stuck workflow runs in Fluxx, API error rates in Tollbooth, failed or missed jobs in
Headway, critical health checks of the suite. Rules decide what becomes an alert, with which severity and for
whom; one alert groups the occurrences of a problem, can be acknowledged and silenced, and resolves itself when
the problem is gone.

Status: in development, nothing released yet. Design: `docs/design/flagman.md` in the switchyard repository.

Requires PHP 8.4 and Symfony 7.4 or 8.x.

## License

MIT, see [LICENSE](LICENSE).

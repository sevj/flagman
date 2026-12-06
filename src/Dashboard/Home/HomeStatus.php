<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Home;

use Flagman\Alert\Alert;
use Flagman\Alert\AlertFilter;
use Flagman\Alert\AlertState;
use Flagman\Dashboard\Board;
use Flagman\Dashboard\SuiteHealth;
use Flagman\Health\HealthCheck;
use Flagman\Health\HealthChecks;
use Flagman\Rule\Rule;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Ui\Chart\DayPulse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Reads Flagman's day for its home page: the open alerts nobody has taken and the critical checks (the evaluation
 * stopped, so Flagman warns nobody); the alerts opened today counted by hour in one query; the silences going on
 * and the latest event of each alert, from the open alerts already read and the few resolved last.
 *
 * An acknowledged or silenced alert is not to handle: someone has it in hand. A failing channel is a warning of
 * the health page, not a problem here.
 *
 * @internal
 */
final readonly class HomeStatus
{
    private const int DETAIL_WIDTH = 120;
    private const int OPEN_READ = 200;

    public function __construct(
        private Board $board,
        private HealthChecks $health,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function current(): HomeStatusView
    {
        $now = $this->board->now();
        $local = $now->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $start = DayPulse::startOfDay($local);

        $problems = [];
        $handled = 0;
        $events = [];
        foreach ($this->board->alerts(new AlertFilter(true, limit: self::OPEN_READ)) as $row) {
            $alert = $row['alert'];
            $events[] = $this->event($alert, $row['rule']);
            if (AlertState::Open !== $alert->state || $row['silenced']) {
                ++$handled;
                continue;
            }
            $problems[] = new HomeProblemView(
                self::label($alert, $row['rule']),
                mb_strimwidth($alert->lastMessage, 0, self::DETAIL_WIDTH, '…'),
                $alert->openedAt,
                $this->urls->generate('flagman_alert', ['id' => $alert->id]),
                self::tone($alert->severity),
            );
        }
        foreach ($this->board->lastResolved(HomeStatusView::LINES) as $row) {
            $events[] = $this->event($row['alert'], $row['rule']);
        }
        foreach ($this->health->all() as $check) {
            if (HealthCheck::CRITICAL !== $check->status) {
                continue;
            }
            $problems[] = new HomeProblemView(
                ucfirst($this->translator->trans('health.'.$check->id.'.label', [], 'flagman')),
                mb_strimwidth($this->translator->trans($check->detail, $check->parameters, 'flagman'), 0, self::DETAIL_WIDTH, '…'),
                $now,
                SuiteHealth::url($this->urls),
            );
        }

        $silences = [];
        foreach ($this->board->activeSilences() as $row) {
            $silence = $row['silence'];
            $silences[] = new HomeRowView(
                '' === $row['label'] ? ucfirst($this->translator->trans('silences.scope_everything', [], 'flagman')) : $row['label'],
                ucfirst($this->translator->trans('state.silenced', [], 'flagman')).' · '.$this->translator->trans('silences.until_short', ['%at%' => self::time($silence->endedAt ?? $silence->endsAt, $local)], 'flagman').' · '.$silence->reason,
                $silence->startsAt,
                $this->urls->generate('flagman_silences'),
                'off',
            );
        }

        return HomeStatusView::of(
            $problems,
            DayPulse::fromUtcHours($local, $this->board->openedByHour($start, $start->modify('+1 day'))),
            $handled,
            $silences,
            $events,
            [] !== $this->board->rulesById(),
        );
    }

    /** The last thing that happened to an alert: it opened, someone acknowledged it, or it resolved. */
    private function event(Alert $alert, ?Rule $rule): HomeRowView
    {
        [$kind, $at, $tone, $by] = match (true) {
            null !== $alert->resolvedAt => ['resolved', $alert->resolvedAt, 'ok', $alert->resolvedBy],
            null !== $alert->acknowledgedAt => ['acknowledged', $alert->acknowledgedAt, 'waiting', $alert->acknowledgedBy],
            default => ['opened', $alert->openedAt, 'neutral', null],
        };

        return new HomeRowView(
            self::label($alert, $rule),
            ucfirst($this->translator->trans('entry.'.$kind, [], 'flagman')).(null === $by ? '' : ' · '.$by).' · '.mb_strimwidth($alert->lastMessage, 0, self::DETAIL_WIDTH, '…'),
            $at,
            $this->urls->generate('flagman_alert', ['id' => $alert->id]),
            $tone,
        );
    }

    private static function label(Alert $alert, ?Rule $rule): string
    {
        return $rule->name ?? $alert->alertType;
    }

    private static function tone(Severity $severity): string
    {
        return match ($severity) {
            Severity::Critical => 'bad',
            Severity::Warning => 'warning',
            Severity::Info => 'info',
        };
    }

    private static function time(\DateTimeImmutable $at, \DateTimeImmutable $now): string
    {
        $local = $at->setTimezone($now->getTimezone());

        return $local->format($local->format('Y-m-d') === $now->format('Y-m-d') ? 'H:i' : 'd/m H:i');
    }
}

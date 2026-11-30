<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Home;

use Flagman\Alert\AlertFilter;
use Flagman\Alert\AlertState;
use Flagman\Dashboard\Board;
use Flagman\Dashboard\SuiteHealth;
use Flagman\Health\HealthCheck;
use Flagman\Health\HealthChecks;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Reads what Flagman's home page says: the open alerts nobody has taken and the critical checks (the evaluation
 * stopped, so Flagman warns nobody); else whether the open alerts are taken, and the last alert resolved.
 *
 * An acknowledged or silenced alert is not counted: someone has it in hand. A failing channel is a warning of
 * the health page, not a failure here.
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
        $rules = $this->board->rulesById();

        $problems = [];
        $handled = false;
        foreach ($this->board->alerts(new AlertFilter(true, limit: self::OPEN_READ)) as $row) {
            $alert = $row['alert'];
            if (AlertState::Open !== $alert->state || $row['silenced']) {
                $handled = true;
                continue;
            }
            $problems[] = new HomeProblemView(
                $row['rule']->name ?? $alert->alertType,
                mb_strimwidth($alert->lastMessage, 0, self::DETAIL_WIDTH, '…'),
                $alert->openedAt,
                $this->urls->generate('flagman_alert', ['id' => $alert->id]),
                $this->urls->generate('flagman_alerts'),
            );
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
                SuiteHealth::url($this->urls),
            );
        }

        $last = [] === $problems ? ($this->board->alerts(new AlertFilter(false, new \DateTimeImmutable('@0'), limit: 1))[0] ?? null) : null;

        return HomeStatusView::of($problems, $handled, $last['alert'] ?? null, $last['rule'] ?? null, [] !== $rules);
    }
}

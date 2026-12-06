<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Dashboard;

use Flagman\Dashboard\Home\HomeProblemView;
use Flagman\Dashboard\Home\HomeRowView;
use Flagman\Dashboard\Home\HomeStatusView;
use PHPUnit\Framework\TestCase;
use Switchyard\Ui\Chart\DayPulse;

final class HomeStatusViewTest extends TestCase
{
    public function testTheGravestComeFirstThenTheOldest(): void
    {
        $view = HomeStatusView::of([
            new HomeProblemView('Disk', 'almost full', self::at('09:00'), '/alerts/3', 'warning'),
            new HomeProblemView('Evaluation', 'never ran', self::at('14:00'), '/health'),
            new HomeProblemView('Workflow failures', 'ERP timeout', self::at('13:00'), '/alerts/1'),
        ], self::pulse(), 1, [], [], true);

        self::assertSame(HomeStatusView::FAILING, $view->state());
        self::assertSame('bad', $view->tone());
        self::assertSame(['Workflow failures', 'Evaluation', 'Disk'], array_map(static fn (HomeProblemView $p): string => $p->label(), $view->problems()));
        self::assertEquals(self::at('09:00'), $view->since(), 'since the oldest problem, whatever its severity');
    }

    public function testWarningsAloneMakeAWarning(): void
    {
        $view = HomeStatusView::of([new HomeProblemView('Disk', null, self::at('09:00'), '/alerts/3', 'warning')], self::pulse(), 0, [], [], true);

        self::assertSame('warning', $view->tone());
    }

    public function testRightNowShowsTheSilencesThenTheLatestEvents(): void
    {
        $silence = new HomeRowView('Everything', 'Silenced', self::at('08:00'), '/silences', 'off');
        $events = array_map(static fn (int $i): HomeRowView => new HomeRowView('A'.$i, 'Opened', self::at('1'.$i.':00'), '/alerts/'.$i, 'neutral'), range(0, 5));

        $view = HomeStatusView::of([], self::pulse(), 0, [$silence], $events, true);

        self::assertSame(['Everything', 'A5', 'A4', 'A3', 'A2'], array_map(static fn (HomeRowView $row): string => $row->name(), $view->rows()));
    }

    public function testWithoutProblemItIsCalmAndWithoutRuleEmpty(): void
    {
        self::assertSame(HomeStatusView::CALM, HomeStatusView::of([], self::pulse(), 2, [], [], true)->state());
        self::assertSame(HomeStatusView::EMPTY, HomeStatusView::of([], self::pulse(), 0, [], [], false)->state());
    }

    private static function pulse(): DayPulse
    {
        return new DayPulse(self::at('14:30'), [9 => 2, 13 => 1], [13 => 1]);
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-11-30 '.$time, new \DateTimeZone('UTC'));
    }
}

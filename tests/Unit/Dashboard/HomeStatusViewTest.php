<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Dashboard;

use Flagman\Dashboard\Home\HomeProblemView;
use Flagman\Dashboard\Home\HomeStatusView;
use PHPUnit\Framework\TestCase;

final class HomeStatusViewTest extends TestCase
{
    public function testAnOpenAlertWinsAndTheOldestLeadsTheButton(): void
    {
        $view = HomeStatusView::of([
            new HomeProblemView('Evaluation', 'never ran', self::at('14:00'), '/health', '/health'),
            new HomeProblemView('Workflow failures', 'ERP timeout', self::at('13:00'), '/alerts/1', '/alerts'),
        ], true, null, null, true);

        self::assertSame(HomeStatusView::FAILING, $view->state());
        self::assertSame(['Workflow failures', 'Evaluation'], array_map(static fn (HomeProblemView $p): string => $p->label(), $view->problems()));
        self::assertEquals(self::at('13:00'), $view->failingSince());
        self::assertSame('/alerts', $view->screen());
    }

    public function testWithoutProblemItIsCalmAndWithoutRuleEmpty(): void
    {
        $calm = HomeStatusView::of([], true, null, null, true);
        self::assertSame(HomeStatusView::CALM, $calm->state());
        self::assertTrue($calm->handled());
        self::assertNull($calm->lastLabel());
        self::assertNull($calm->screen());

        self::assertSame(HomeStatusView::EMPTY, HomeStatusView::of([], false, null, null, false)->state());
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-11-30 '.$time, new \DateTimeZone('UTC'));
    }
}

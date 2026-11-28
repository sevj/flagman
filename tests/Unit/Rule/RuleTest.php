<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Rule;

use Flagman\Rule\Condition;
use Flagman\Rule\Grouping;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\Measure;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalState;

final class RuleTest extends TestCase
{
    public function testFiltersAcceptListedValuesOnly(): void
    {
        $rule = self::rule(filters: ['workflow' => ['orders_sync', 'stock'], 'category' => []]);

        self::assertTrue($rule->accepts('fluxx.run.failed', ['workflow' => 'stock', 'category' => 'business']));
        self::assertFalse($rule->accepts('fluxx.run.failed', ['workflow' => 'catalog']));
        self::assertFalse($rule->accepts('fluxx.run.failed', []));
        self::assertFalse($rule->accepts('fluxx.run.partially_failed', ['workflow' => 'stock']));
    }

    public function testFiltersCompareScalarsAsText(): void
    {
        $rule = self::rule(filters: ['retry' => ['true'], 'step' => ['3']]);

        self::assertTrue($rule->accepts('fluxx.run.failed', ['retry' => true, 'step' => 3]));
    }

    public function testTheAlertKeyFollowsTheGrouping(): void
    {
        $subject = new ObjectReference('fluxx', 'workflow', 'orders_sync');

        self::assertSame('4|fluxx:workflow:orders_sync', self::rule()->alertKey($subject));
        self::assertSame('4|*', self::rule(grouping: Grouping::Rule)->alertKey($subject));
    }

    public function testRecipientRolesAreChecked(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Recipients(roles: ['fluxx:admin']);
    }

    public function testAMeasuredStateIsBadPastTheThresholdOfTheRule(): void
    {
        $rate = new Measure('%', true, 5.0);
        $expiry = new Measure('days', false, 14.0);

        self::assertTrue(Condition::stateIsBad(self::rule(), self::state(7.9), $rate));
        self::assertFalse(Condition::stateIsBad(self::rule(threshold: 10.0), self::state(7.9), $rate));
        self::assertTrue(Condition::stateIsBad(self::rule(), self::state(9.0), $expiry));
        self::assertFalse(Condition::stateIsBad(self::rule(), self::state(null), $rate));
        self::assertTrue(Condition::stateIsBad(self::rule(), self::state(null), null));
    }

    /**
     * @param array<string, list<string>> $filters
     */
    private static function rule(array $filters = [], Grouping $grouping = Grouping::Subject, ?float $threshold = null): Rule
    {
        return new Rule(4, 'Workflow failures', 'fluxx.run.failed', Severity::Critical, new Recipients(), $filters, threshold: $threshold, grouping: $grouping);
    }

    private static function state(?float $value): SignalState
    {
        return new SignalState('tollbooth.endpoint.error_rate', new ObjectReference('tollbooth', 'endpoint', 'catalog'), 'error rate', [], $value);
    }
}

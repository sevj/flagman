<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Alert;

use Flagman\Alert\Alert;
use Flagman\Alert\AlertState;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;

final class AlertTest extends TestCase
{
    public function testAnOccurrenceCountsAndKeepsTheLatestTimeEvenWhenItArrivesLate(): void
    {
        $alert = self::alert()->seen(self::at('14:10'), 'second failure', ['workflow' => 'orders_sync'], 4.5);
        $late = $alert->seen(self::at('14:05'), 'a late one', [], null, 3);

        self::assertSame(5, $late->count);
        self::assertSame('a late one', $late->lastMessage);
        self::assertEquals(self::at('14:10'), $late->lastSeenAt);
        self::assertEquals(self::at('14:00'), $late->firstSeenAt);
    }

    public function testOnlyAnOpenAlertIsAcknowledgedAndAResolvedOneStaysAsItIs(): void
    {
        $acknowledged = self::alert()->acknowledge(self::at('14:05'), 'ana@ember.test', 'on it');
        self::assertSame(AlertState::Acknowledged, $acknowledged->state);
        self::assertSame($acknowledged, $acknowledged->acknowledge(self::at('14:06'), 'tom@ember.test', null));

        $resolved = $acknowledged->resolve(self::at('14:30'), 'tom@ember.test');
        self::assertSame(AlertState::Resolved, $resolved->state);
        self::assertSame('ana@ember.test', $resolved->acknowledgedBy, 'who acknowledged it is kept');
        self::assertSame($resolved, $resolved->resolve(self::at('15:00'), null));
        self::assertSame($resolved, $resolved->acknowledge(self::at('15:00'), 'ana@ember.test', null));
    }

    public function testAnAlertIsOpenUntilItResolves(): void
    {
        self::assertSame(1800, self::alert()->openFor(self::at('14:30')));
        self::assertSame(600, self::alert()->resolve(self::at('14:10'), null)->openFor(self::at('18:00')));
    }

    private static function alert(): Alert
    {
        return new Alert(3, 7, '7|fluxx:workflow:orders_sync', 'fluxx.run.failed', SignalKind::Event, 'fluxx', 'fluxx:workflow:orders_sync', Severity::Warning, AlertState::Open, 1, 'failed', self::at('14:00'), self::at('14:00'), self::at('14:00'));
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-11-30 '.$time.':00', new \DateTimeZone('UTC'));
    }
}

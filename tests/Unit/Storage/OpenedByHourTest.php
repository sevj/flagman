<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Storage;

use Doctrine\DBAL\DriverManager;
use Flagman\Alert\Alert;
use Flagman\Alert\AlertState;
use Flagman\Storage\DbalStorage;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Symfony\Component\Clock\MockClock;

/**
 * The home page's pulse counts the alerts opened today by hour, in one grouped query, and tells the latest events
 * from the alerts resolved last.
 */
final class OpenedByHourTest extends TestCase
{
    public function testTheAlertsOpenedAreCountedByHourWithTheCriticalOnes(): void
    {
        $storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), new MockClock('2026-11-28 14:06:00', 'UTC'));
        $storage->setup();
        $open = static fn (string $key, string $at, Severity $severity): ?Alert => $storage->insertAlert(new Alert(null, 1, $key, 'fake.run.failed', SignalKind::Event, 'fake', $key, $severity, AlertState::Open, 1, 'failed', new \DateTimeImmutable($at), new \DateTimeImmutable($at), new \DateTimeImmutable($at)));
        $open('a', '2026-11-27 23:30 UTC', Severity::Critical);
        $open('b', '2026-11-28 09:10 UTC', Severity::Critical);
        $open('c', '2026-11-28 09:50 UTC', Severity::Warning);
        $resolved = $open('d', '2026-11-28 13:05 UTC', Severity::Info) ?? self::fail('not inserted');
        $storage->updateAlert($resolved->resolve(new \DateTimeImmutable('2026-11-28 13:30 UTC'), null));

        $counted = $storage->openedByHour(new \DateTimeImmutable('2026-11-28 00:00 UTC'), new \DateTimeImmutable('2026-11-29 00:00 UTC'));
        ksort($counted);

        self::assertSame(['2026-11-28 09' => [2, 1], '2026-11-28 13' => [1, 0]], $counted, 'yesterday left out, a resolved alert still counted');
        self::assertSame(['d'], array_map(static fn (Alert $alert): string => $alert->key, $storage->lastResolved(5)));
    }
}

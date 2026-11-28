<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Alert;

use Flagman\Alert\Alert;
use Flagman\Alert\AlertState;
use Flagman\Alert\Silence;
use Flagman\Alert\SilenceScope;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;

final class SilenceTest extends TestCase
{
    public function testASilenceCoversItsScopeWhileActive(): void
    {
        $alert = self::alert();
        $at = new \DateTimeImmutable('2026-11-28 14:00:00');

        self::assertTrue(self::silence(SilenceScope::Everything, null)->covers($alert, $at));
        self::assertTrue(self::silence(SilenceScope::Rule, '7')->covers($alert, $at));
        self::assertFalse(self::silence(SilenceScope::Rule, '8')->covers($alert, $at));
        self::assertTrue(self::silence(SilenceScope::Alert, '7|headway:job:contacts_export')->covers($alert, $at));
        self::assertFalse(self::silence(SilenceScope::Everything, null)->covers($alert, $at->modify('+3 hours')));
    }

    public function testAnEndedSilenceNoLongerCovers(): void
    {
        $silence = self::silence(SilenceScope::Everything, null)->end(new \DateTimeImmutable('2026-11-28 13:59:00'));

        self::assertFalse($silence->covers(self::alert(), new \DateTimeImmutable('2026-11-28 14:00:00')));
    }

    public function testASilenceNeedsAReason(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Silence(null, SilenceScope::Everything, null, new \DateTimeImmutable('2026-11-28 13:00:00'), new \DateTimeImmutable('2026-11-28 16:00:00'), ' ', 'ops@demo.test');
    }

    private static function silence(SilenceScope $scope, ?string $target): Silence
    {
        return new Silence(null, $scope, $target, new \DateTimeImmutable('2026-11-28 13:50:00'), new \DateTimeImmutable('2026-11-28 16:00:00'), 'ERP maintenance', 'admin@demo.test');
    }

    private static function alert(): Alert
    {
        $now = new \DateTimeImmutable('2026-11-28 14:00:00');

        return new Alert(3, 7, '7|headway:job:contacts_export', 'headway.run.missed', SignalKind::Event, 'headway', 'headway:job:contacts_export', Severity::Warning, AlertState::Open, 1, 'missed', $now, $now, $now);
    }
}

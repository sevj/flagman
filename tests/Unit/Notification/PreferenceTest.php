<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Notification;

use Flagman\Alert\Alert;
use Flagman\Alert\AlertState;
use Flagman\Notification\Preference;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;

final class PreferenceTest extends TestCase
{
    public function testTheMinimumSeverityHoldsBackLowerAlerts(): void
    {
        $preference = new Preference('ops@demo.test', Severity::Warning);

        self::assertFalse($preference->allows(self::alert(Severity::Info, 'fluxx')));
        self::assertTrue($preference->allows(self::alert(Severity::Warning, 'fluxx')));
    }

    public function testAMutedProductHoldsBackItsAlerts(): void
    {
        $preference = new Preference('ops@demo.test', Severity::Info, ['fluxx']);

        self::assertFalse($preference->allows(self::alert(Severity::Warning, 'fluxx')));
        self::assertTrue($preference->allows(self::alert(Severity::Warning, 'headway')));
    }

    public function testACriticalAlertAlwaysGetsThrough(): void
    {
        $preference = new Preference('ops@demo.test', Severity::Critical, ['fluxx']);

        self::assertTrue($preference->allows(self::alert(Severity::Critical, 'fluxx')));
    }

    private static function alert(Severity $severity, string $product): Alert
    {
        $now = new \DateTimeImmutable('2026-11-28 14:00:00');

        return new Alert(1, 1, '1|x', $product.'.run.failed', SignalKind::Event, $product, 'x:y:z', $severity, AlertState::Open, 1, 'failed', $now, $now, $now);
    }
}

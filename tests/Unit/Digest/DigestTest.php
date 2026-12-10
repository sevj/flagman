<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Digest;

use Flagman\Digest\Digest;
use Flagman\Digest\Frequency;
use Flagman\Rule\Recipients;
use PHPUnit\Framework\TestCase;

final class DigestTest extends TestCase
{
    public function testADailyDigestIsDueAtItsLocalTime(): void
    {
        $digest = $this->digest(Frequency::Daily, '07:00', 'Europe/Paris');

        self::assertSame('2026-12-10 06:00', $digest->latestDueAt(self::utc('2026-12-10 06:30'))->format('Y-m-d H:i'));
        self::assertSame('2026-12-09 06:00', $digest->latestDueAt(self::utc('2026-12-10 05:59'))->format('Y-m-d H:i'));
        self::assertSame('2026-12-11 06:00', $digest->nextDueAt(self::utc('2026-12-10 06:30'))->format('Y-m-d H:i'));
    }

    public function testAWeeklyDigestIsDueOnItsDay(): void
    {
        // 2026-12-10 is a Thursday; the digest goes out on Mondays.
        $digest = $this->digest(Frequency::Weekly, '08:30', 'UTC', 1);

        self::assertSame('2026-12-07 08:30', $digest->latestDueAt(self::utc('2026-12-10 12:00'))->format('Y-m-d H:i'));
        self::assertSame('2026-11-30 08:30', $digest->latestDueAt(self::utc('2026-12-07 08:29'))->format('Y-m-d H:i'));
        self::assertSame('2026-12-14 08:30', $digest->nextDueAt(self::utc('2026-12-10 12:00'))->format('Y-m-d H:i'));
        self::assertSame('2026-11-30 08:30', $digest->periodEnding(self::utc('2026-12-07 08:30'))->from->format('Y-m-d H:i'));
    }

    public function testThePeriodOfTheDayTheClockChangesStartsAtTheSameLocalTime(): void
    {
        // Europe/Paris goes back to winter time in the night of 2026-10-25: the period that ends that morning lasts
        // 25 hours, from 07:00 summer time to 07:00 winter time.
        $digest = $this->digest(Frequency::Daily, '07:00', 'Europe/Paris');
        $period = $digest->periodEnding($digest->latestDueAt(self::utc('2026-10-25 07:00')));

        self::assertSame('2026-10-24 05:00', $period->from->format('Y-m-d H:i'));
        self::assertSame('2026-10-25 06:00', $period->to->format('Y-m-d H:i'));
    }

    public function testItIsDueOnceAfterEachDueTime(): void
    {
        $digest = $this->digest(Frequency::Daily, '07:00', 'UTC')->withLastDueAt(self::utc('2026-12-10 07:00'));

        self::assertFalse($digest->isDue(self::utc('2026-12-10 23:00')));
        self::assertTrue($digest->isDue(self::utc('2026-12-11 07:00')));
        self::assertFalse($digest->withEnabled(false)->isDue(self::utc('2026-12-11 07:00')));
    }

    public function testADigestNeedsASectionARecipientAndARealTime(): void
    {
        foreach ([
            static fn () => new Digest(null, 'Morning', Frequency::Daily, '07:00', 'UTC', [], new Recipients(emails: ['a@b.test'])),
            static fn () => new Digest(null, 'Morning', Frequency::Daily, '07:00', 'UTC', ['flagman.alerts'], new Recipients()),
            static fn () => new Digest(null, 'Morning', Frequency::Daily, '25:00', 'UTC', ['flagman.alerts'], new Recipients(emails: ['a@b.test'])),
            static fn () => new Digest(null, 'Morning', Frequency::Daily, '07:00', 'Mars/Olympus', ['flagman.alerts'], new Recipients(emails: ['a@b.test'])),
        ] as $index => $make) {
            try {
                $make();
                self::fail(\sprintf('Case %d was accepted.', $index));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    private function digest(Frequency $frequency, string $time, string $timezone, int $weekday = 1): Digest
    {
        return new Digest(1, 'Morning report', $frequency, $time, $timezone, ['flagman.alerts'], new Recipients(emails: ['ops@ember.test']), $weekday);
    }

    private static function utc(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }
}

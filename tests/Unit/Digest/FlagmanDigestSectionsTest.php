<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Digest;

use Doctrine\DBAL\DriverManager;
use Flagman\Alert\Alert;
use Flagman\Alert\AlertState;
use Flagman\Digest\FlagmanDigestSections;
use Flagman\Storage\DbalStorage;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Digest\DigestPeriod;
use Switchyard\Contracts\Reference\Tone;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\IdentityTranslator;

final class FlagmanDigestSectionsTest extends TestCase
{
    private DbalStorage $storage;

    protected function setUp(): void
    {
        $this->storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), new MockClock('2026-12-10 07:00:00', 'UTC'));
        $this->storage->setup();
    }

    public function testItCountsWhatOpenedWhatWasResolvedAndWhatIsStillOpen(): void
    {
        $this->alert('k1', Severity::Critical, '2026-12-09 22:00');
        $this->alert('k2', Severity::Warning, '2026-12-09 09:00', '2026-12-09 10:00');
        $this->alert('k3', Severity::Warning, '2026-12-08 09:00', '2026-12-08 10:00');

        $section = $this->sections()->digestSection(FlagmanDigestSections::ALERTS, $this->period(), 'en');

        self::assertNotNull($section);
        self::assertSame(Tone::Bad, $section->tone, 'a critical alert is still open');
        self::assertSame(2, $section->count);
        self::assertSame(['2', '1', '1'], array_map(static fn ($fact): string => $fact->value, $section->facts));
        self::assertCount(2, $section->table->rows ?? []);
        self::assertSame('fluxx · fluxx:workflow:k1', $section->table?->rows[0]->cells[0]->text);
    }

    public function testAQuietPeriodHasNothingToSay(): void
    {
        $this->alert('k3', Severity::Warning, '2026-12-08 09:00', '2026-12-08 10:00');

        self::assertNull($this->sections()->digestSection(FlagmanDigestSections::ALERTS, $this->period(), 'en'));
    }

    private function sections(): FlagmanDigestSections
    {
        return new FlagmanDigestSections($this->storage, new IdentityTranslator());
    }

    private function period(): DigestPeriod
    {
        return new DigestPeriod(new \DateTimeImmutable('2026-12-09 07:00', new \DateTimeZone('UTC')), new \DateTimeImmutable('2026-12-10 07:00', new \DateTimeZone('UTC')));
    }

    private function alert(string $key, Severity $severity, string $opened, ?string $resolved = null): void
    {
        $at = new \DateTimeImmutable($opened, new \DateTimeZone('UTC'));
        $alert = $this->storage->insertAlert(new Alert(null, 1, $key, 'fluxx.run.failed', SignalKind::Event, 'fluxx', 'fluxx:workflow:'.$key, $severity, AlertState::Open, 1, 'failed', $at, $at, $at));
        self::assertNotNull($alert);
        if (null !== $resolved) {
            $this->storage->updateAlert($alert->resolve(new \DateTimeImmutable($resolved, new \DateTimeZone('UTC')), null));
        }
    }
}

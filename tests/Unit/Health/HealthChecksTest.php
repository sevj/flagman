<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Health;

use Doctrine\DBAL\DriverManager;
use Flagman\Health\HealthCheck;
use Flagman\Health\HealthChecks;
use Flagman\Notification\Channels;
use Flagman\Signal\StateCollector;
use Flagman\Storage\DbalStorage;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Signal\SignalStateProviderInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

final class HealthChecksTest extends TestCase
{
    public function testAMailerWithoutAnySenderIsAWarningSinceEveryAlertEmailWouldFail(): void
    {
        self::assertSame(['warning', 'health.mailer.missing'], $this->mailer(null, true));
        self::assertSame(['warning', 'health.mailer.no_sender'], $this->mailer(new NullMailer(), false));
        self::assertSame(['ok', 'health.mailer.ok'], $this->mailer(new NullMailer(), true));
    }

    public function testTheSourcesAreThoseOfTheLastEvaluationOnceThereIsOne(): void
    {
        $clock = new MockClock('2026-11-30 12:00:00');
        $storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $clock);
        $storage->setup();
        $provider = new CountingStates();
        $checks = new HealthChecks($storage, new Channels([]), $storage, $storage, new StateCollector([$provider]), $clock);

        self::assertSame(['ok', ['%count%' => 0]], $this->sources($checks));
        self::assertSame(1, $provider->reads, 'never evaluated: read here');

        $storage->recordSources(12, []);
        $storage->recordSources(12, []);
        self::assertSame(['ok', ['%count%' => 12]], $this->sources($checks));

        $storage->recordSources(3, ['FluxxStates']);
        self::assertSame(['warning', ['%sources%' => 'FluxxStates']], $this->sources($checks));
        self::assertSame(1, $provider->reads);

        $storage->recordSources(3, array_fill(0, 40, 'SomeLongProviderName'));
        self::assertSame('warning', $this->sources($checks)[0], 'too many names for the column are cut');
    }

    /**
     * @return array{string, array<string, int|string>}
     */
    private function sources(HealthChecks $checks): array
    {
        $checks->reset();
        $check = array_values(array_filter($checks->all(), static fn (HealthCheck $check): bool => 'sources' === $check->id))[0];

        return [$check->status, $check->parameters];
    }

    /**
     * @return array{string, string}
     */
    private function mailer(?MailerInterface $mailer, bool $hasSender): array
    {
        $clock = new MockClock('2026-11-30 12:00:00');
        $storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $clock);
        $storage->setup();
        $checks = new HealthChecks($storage, new Channels([]), $storage, $storage, new StateCollector([]), $clock, 'https://ops.example.test', $mailer, 300, $hasSender);

        $check = array_values(array_filter($checks->all(), static fn (HealthCheck $check): bool => 'mailer' === $check->id))[0];

        return [$check->status, $check->detail];
    }
}

final class NullMailer implements MailerInterface
{
    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
    }
}

final class CountingStates implements SignalStateProviderInterface
{
    public int $reads = 0;

    public function states(): iterable
    {
        ++$this->reads;

        return [];
    }
}

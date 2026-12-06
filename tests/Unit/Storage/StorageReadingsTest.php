<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Storage;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Storage\DbalStorage;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Switchyard\Contracts\Signal\Severity;
use Symfony\Component\Clock\MockClock;

/**
 * The suite's health and a Flagman page ask the same things in one request: they are read once.
 */
final class StorageReadingsTest extends TestCase
{
    public function testWhatTheHealthAndThePageBothAskIsReadOnceUntilAWrite(): void
    {
        $queries = new class extends AbstractLogger {
            public int $count = 0;

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                if (str_starts_with((string) $message, 'Executing')) {
                    ++$this->count;
                }
            }
        };
        $clock = new MockClock('2026-11-28 14:06:00', 'UTC');
        $storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([new Middleware($queries)])), $clock);
        $storage->setup();
        $queries->count = 0;

        foreach ([1, 2] as $reader) {
            self::assertSame([], $storage->allRules());
            self::assertSame([], $storage->activeSilences($clock->now()));
            self::assertNull($storage->lastBeat());
            self::assertNull($storage->lastSources());
            self::assertSame([], $storage->openAlerts());
            self::assertSame(0, $storage->openCounts()['critical']);
        }
        self::assertSame(6, $queries->count, 'One query each, whoever asks.');

        $storage->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Warning, new Recipients(emails: ['ops@ember.test'])));
        self::assertCount(1, $storage->allRules(), 'A write forgets what was read.');

        $storage->reset();
        $queries->count = 0;
        $storage->lastBeat();
        self::assertSame(1, $queries->count, 'A new request reads again.');
    }
}

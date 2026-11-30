<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Dashboard;

use Doctrine\DBAL\DriverManager;
use Flagman\Alert\Alert;
use Flagman\Alert\AlertState;
use Flagman\Alert\Entry;
use Flagman\Alert\EntryKind;
use Flagman\Dashboard\Suite\FlagmanCausedAlerts;
use Flagman\Dashboard\Suite\FlagmanLinks;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Storage\DbalStorage;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class FlagmanCausedAlertsTest extends TestCase
{
    private const string STEP = 'fluxx:step:42/notify';

    private MockClock $clock;
    private DbalStorage $storage;
    private int $rule;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-30 09:00:00', 'UTC');
        $this->storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $this->clock);
        $this->storage->setup();
        $this->rule = (int) $this->storage->saveRule(new Rule(null, 'Workflow failures', 'fluxx.run.failed', Severity::Warning, new Recipients()))->id;
    }

    public function testTheAlertsAboutTheObjectOpenOrResolvedTheLatestOpenedFirst(): void
    {
        $resolved = $this->alert('1', self::STEP, '-3 hours');
        $this->storage->updateAlert($resolved->resolve($this->clock->now()->modify('-2 hours'), null));
        $grouped = $this->alert('2', 'fluxx:workflow:orders_sync', '-2 hours');
        $this->storage->addEntry(new Entry((int) $grouped->id, EntryKind::Signal, $this->clock->now(), 'notify failed', null, self::STEP));
        $this->storage->addEntry(new Entry((int) $grouped->id, EntryKind::Signal, $this->clock->now(), 'notify failed again', null, self::STEP));
        $open = $this->alert('3', self::STEP, '-1 hour');
        $this->alert('4', 'fluxx:step:42/notify_more', '-1 minute');
        $this->alert('5', 'fluxx:run:42', '-1 minute');

        self::assertSame(
            ['flagman:alert:'.$open->id, 'flagman:alert:'.$grouped->id, 'flagman:alert:'.$resolved->id],
            $this->caused(self::STEP),
            'once each, neither the run nor a step whose code starts the same',
        );
        self::assertSame(['flagman:alert:'.$open->id, 'flagman:alert:'.$grouped->id], $this->caused(self::STEP, 2));
        self::assertSame([], $this->caused('fluxx:step:43/notify'));
        self::assertSame([], $this->caused(self::STEP, 0));
    }

    public function testAnAlertResolvesToItsPageAfterItsRule(): void
    {
        $alert = $this->alert('1', self::STEP, '-1 minute');
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/'.$route.'/'.(\is_scalar($parameters['id'] ?? null) ? $parameters['id'] : ''));
        $links = new FlagmanLinks($this->storage, $urls, null, $this->storage);

        $resolved = $links->resolve(ObjectReference::fromString('flagman:alert:'.$alert->id));
        self::assertSame(['/flagman_alert/'.$alert->id, 'Flagman · Workflow failures'], [$resolved?->url, $resolved?->label]);
        self::assertNull($links->resolve(ObjectReference::fromString('flagman:alert:99')));

        $this->storage->deleteRule($this->rule);
        self::assertSame('Flagman · fluxx.run.failed', $links->resolve(ObjectReference::fromString('flagman:alert:'.$alert->id))?->label, 'an alert keeps its page when its rule goes');
    }

    /**
     * @return list<string>
     */
    private function caused(string $cause, int $limit = 20): array
    {
        return array_map('strval', new FlagmanCausedAlerts($this->storage)->causedBy(ObjectReference::fromString($cause), $limit));
    }

    private function alert(string $key, string $subject, string $opened): Alert
    {
        $at = $this->clock->now()->modify($opened);
        $alert = $this->storage->insertAlert(new Alert(null, $this->rule, $this->rule.'|'.$key, 'fluxx.run.failed', SignalKind::Event, 'fluxx', $subject, Severity::Warning, AlertState::Open, 1, 'failed', $at, $at, $at));
        self::assertNotNull($alert);

        return $alert;
    }
}

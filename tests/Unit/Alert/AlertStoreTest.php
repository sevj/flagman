<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Alert;

use Doctrine\DBAL\DriverManager;
use Flagman\Alert\Alert;
use Flagman\Alert\AlertFilter;
use Flagman\Alert\AlertState;
use Flagman\Alert\Silence;
use Flagman\Alert\Silences;
use Flagman\Alert\SilenceScope;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Storage\DbalStorage;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Symfony\Component\Clock\MockClock;

final class AlertStoreTest extends TestCase
{
    private MockClock $clock;
    private DbalStorage $storage;
    private int $rule;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-30 09:00:00', 'UTC');
        $this->storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $this->clock);
        $this->storage->setup();
        $this->rule = (int) $this->storage->saveRule(new Rule(null, 'Workflow failures', 'fluxx.run.failed', Severity::Warning, new Recipients(emails: ['ops@ember.test'])))->id;
    }

    public function testAKeyHasOneOpenAlertAndOpensANewOneOnceResolved(): void
    {
        $first = $this->storage->insertAlert($this->alert('orders_sync'));
        self::assertNotNull($first);
        self::assertNull($this->storage->insertAlert($this->alert('orders_sync')), 'a second open alert for the same key is refused');

        $this->storage->updateAlert($first->resolve($this->clock->now(), null));
        $again = $this->storage->insertAlert($this->alert('orders_sync'));

        self::assertNotNull($again);
        self::assertNotSame($first->id, $again->id);
        self::assertSame($again->id, $this->storage->openByKey($first->key)?->id);
    }

    public function testTheSearchPutsOpenAlertsFirstBySeverityAndFindsThemByText(): void
    {
        $warning = $this->storage->insertAlert($this->alert('orders_sync'));
        $critical = $this->storage->insertAlert($this->alert('catalog', Severity::Critical));
        $old = $this->storage->insertAlert($this->alert('stock'));
        self::assertNotNull($warning);
        self::assertNotNull($critical);
        self::assertNotNull($old);
        $this->storage->updateAlert($old->resolve($this->clock->now()->modify('-2 days'), null));

        self::assertSame([$critical->id, $warning->id], array_map(static fn (Alert $alert): ?int => $alert->id, $this->storage->searchAlerts(new AlertFilter())));
        self::assertSame([$critical->id, $warning->id, $old->id], array_map(static fn (Alert $alert): ?int => $alert->id, $this->storage->searchAlerts(new AlertFilter(resolvedSince: $this->clock->now()->modify('-7 days')))));
        self::assertSame([$old->id], array_map(static fn (Alert $alert): ?int => $alert->id, $this->storage->searchAlerts(new AlertFilter(open: false, resolvedSince: $this->clock->now()->modify('-7 days')))));
        self::assertSame([$warning->id], array_map(static fn (Alert $alert): ?int => $alert->id, $this->storage->searchAlerts(new AlertFilter(text: 'ORDERS'))));
        self::assertSame([$critical->id], array_map(static fn (Alert $alert): ?int => $alert->id, $this->storage->searchAlerts(new AlertFilter(severity: Severity::Critical))));
    }

    public function testPruningDeletesOnlyTheAlertsResolvedBeforeTheDate(): void
    {
        $open = $this->storage->insertAlert($this->alert('orders_sync'));
        $recent = $this->storage->insertAlert($this->alert('catalog'));
        $old = $this->storage->insertAlert($this->alert('stock'));
        self::assertNotNull($open);
        self::assertNotNull($recent);
        self::assertNotNull($old);
        $this->storage->updateAlert($recent->resolve($this->clock->now()->modify('-1 day'), null));
        $this->storage->updateAlert($old->resolve($this->clock->now()->modify('-40 days'), null));

        self::assertSame(1, $this->storage->pruneAlerts($this->clock->now()->modify('-30 days')));
        self::assertNull($this->storage->alert((int) $old->id));
        self::assertNotNull($this->storage->alert((int) $recent->id));
        self::assertNotNull($this->storage->alert((int) $open->id));
    }

    public function testASilenceCoversFromItsStartUntilItEndsOrIsEnded(): void
    {
        $alert = $this->storage->insertAlert($this->alert('orders_sync'));
        self::assertNotNull($alert);
        $silences = new Silences($this->storage);
        $now = $this->clock->now();
        $later = $this->storage->saveSilence(new Silence(null, SilenceScope::Everything, null, $now->modify('+1 hour'), $now->modify('+2 hours'), 'night batch', 'ops@ember.test'));
        $rule = $this->storage->saveSilence(new Silence(null, SilenceScope::Rule, (string) $this->rule, $now->modify('-10 minutes'), $now->modify('+30 minutes'), 'ERP maintenance', 'ops@ember.test'));

        self::assertSame($rule->id, $silences->covering($alert, $now)?->id);
        self::assertNull($silences->covering($alert, $now->modify('+45 minutes')), 'between the two silences');
        self::assertSame($later->id, $silences->covering($alert, $now->modify('+90 minutes'))?->id);

        $this->storage->saveSilence($rule->end($now->modify('+5 minutes')));
        self::assertNull($silences->covering($alert, $now->modify('+10 minutes')), 'ended early by hand');
    }

    public function testASilenceOfARuleOrAnAlertNamesItAndEndsAfterItStarts(): void
    {
        $now = $this->clock->now();

        foreach ([
            static fn () => new Silence(null, SilenceScope::Rule, null, $now, $now->modify('+1 hour'), 'maintenance', 'ops@ember.test'),
            static fn () => new Silence(null, SilenceScope::Alert, '', $now, $now->modify('+1 hour'), 'maintenance', 'ops@ember.test'),
            static fn () => new Silence(null, SilenceScope::Everything, null, $now, $now, 'maintenance', 'ops@ember.test'),
        ] as $i => $silence) {
            try {
                $silence();
                self::fail(\sprintf('Silence %d should have been refused.', $i));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function alert(string $workflow, Severity $severity = Severity::Warning): Alert
    {
        $now = $this->clock->now();

        return new Alert(null, $this->rule, $this->rule.'|fluxx:workflow:'.$workflow, 'fluxx.run.failed', SignalKind::Event, 'fluxx', 'fluxx:workflow:'.$workflow, $severity, AlertState::Open, 1, $workflow.' failed', $now, $now, $now);
    }
}

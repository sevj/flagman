<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Evaluation;

use Doctrine\DBAL\DriverManager;
use Flagman\Alert\AlertState;
use Flagman\Alert\Silence;
use Flagman\Alert\Silences;
use Flagman\Alert\SilenceScope;
use Flagman\Evaluation\Evaluator;
use Flagman\Notification\AcknowledgeLinks;
use Flagman\Notification\Channels;
use Flagman\Notification\DeliveryStatus;
use Flagman\Notification\MessageFactory;
use Flagman\Notification\Notifications;
use Flagman\Notification\NoUsers;
use Flagman\Notification\Preference;
use Flagman\Notification\RecipientResolver;
use Flagman\Notification\Retries;
use Flagman\Rule\Grouping;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Signal\AlertTypeCatalog;
use Flagman\Signal\StateCollector;
use Flagman\Storage\DbalStorage;
use Flagman\Tests\Fixtures\FakeCourier;
use Flagman\Tests\Fixtures\FakeProduct;
use Flagman\Tests\Fixtures\NoRoutes;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalEvent;
use Switchyard\Contracts\Signal\SignalState;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Translation\IdentityTranslator;

final class EvaluatorTest extends TestCase
{
    private MockClock $clock;
    private DbalStorage $storage;
    private FakeCourier $courier;
    private FakeProduct $product;
    private Evaluator $evaluator;
    private Retries $retries;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-28 13:00:00', 'UTC');
        $this->storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $this->clock);
        $this->storage->setup();
        $this->courier = new FakeCourier();
        $this->product = new FakeProduct();

        $channels = new Channels(['ops_teams' => 'microsoftteams://default', 'slack_dev' => 'slack://token@default?channel=dev']);
        $notifications = new Notifications(
            new RecipientResolver(new NoUsers()),
            $this->storage,
            new Silences($this->storage),
            new MessageFactory(new IdentityTranslator(), new NoRoutes(), new AcknowledgeLinks(new NoRoutes(), new UriSigner('secret'))),
            $this->courier,
            $this->storage,
            $channels,
        );
        $this->evaluator = new Evaluator(
            $this->storage,
            $this->storage,
            $this->storage,
            $this->storage,
            new AlertTypeCatalog([$this->product]),
            new StateCollector([$this->product]),
            $notifications,
            $this->storage,
            $this->clock,
        );
        $this->retries = new Retries($this->storage, $this->storage, $this->storage, new NoUsers(), $notifications, $this->clock);
    }

    public function testEventsOpenOneAlertOnceTheCountIsReachedWithinTheWindow(): void
    {
        $this->rule(count: 2, filters: ['workflow' => ['orders_sync']]);

        $this->failRun('orders_sync');
        self::assertSame([], $this->storage->openAlerts(), 'one failure is under the count');
        self::assertSame([], $this->courier->sent);

        $this->clock->sleep(600);
        $this->failRun('catalog');
        $this->failRun('orders_sync');

        $alerts = $this->storage->openAlerts();
        self::assertCount(1, $alerts);
        self::assertSame(2, $alerts[0]->count);
        self::assertSame('2026-11-28 13:00:00', $alerts[0]->firstSeenAt->format('Y-m-d H:i:s'));
        self::assertSame(['ops@demo.test', '#ops_teams'], $this->courier->recipients());

        $this->clock->sleep(60);
        $this->failRun('orders_sync');
        self::assertSame(3, $this->storage->openAlerts()[0]->count);
        self::assertCount(2, $this->courier->sent, 'further occurrences send nothing');
    }

    public function testAnEventOutsideTheWindowDoesNotCount(): void
    {
        $this->rule(count: 2);

        $this->failRun('orders_sync');
        $this->clock->sleep(3601);
        $this->failRun('orders_sync');

        self::assertSame([], $this->storage->openAlerts());
    }

    public function testAnEventAlertResolvesItselfAfterAQuietWindow(): void
    {
        $this->rule();
        $this->failRun('orders_sync');
        $this->courier->sent = [];

        $this->clock->sleep(1800);
        $this->evaluator->tick();
        self::assertCount(1, $this->storage->openAlerts());

        $this->clock->sleep(1801);
        $this->evaluator->tick();
        self::assertSame([], $this->storage->openAlerts());
        self::assertSame(['ops@demo.test', '#ops_teams'], $this->courier->recipients());
        self::assertStringContainsString('notification.summary.resolved', $this->courier->first()->summary);
    }

    public function testEachSubjectHasItsOwnAlertUnlessTheRuleGroupsThemAll(): void
    {
        $this->rule();
        $this->rule(name: 'Everything at once', grouping: Grouping::Rule);

        $this->failRun('orders_sync');
        $this->failRun('stock');

        self::assertCount(3, $this->storage->openAlerts());
    }

    public function testAStateOpensOnceItHasLastedTheDurationAndResolvesWhenItIsGone(): void
    {
        $this->rule(type: 'fake.worker.none', duration: 300, severity: Severity::Critical);
        $this->product->states = [new SignalState('fake.worker.none', new ObjectReference('fake', 'worker', 'async'), 'no live worker')];

        $this->evaluator->tick();
        $this->clock->sleep(240);
        $this->evaluator->tick();
        self::assertSame([], $this->storage->openAlerts());

        $this->clock->sleep(60);
        $this->evaluator->tick();
        self::assertCount(1, $this->storage->openAlerts());
        self::assertSame('2026-11-28 13:00:00', $this->storage->openAlerts()[0]->firstSeenAt->format('Y-m-d H:i:s'));

        $this->clock->sleep(60);
        $this->evaluator->tick();
        self::assertCount(1, $this->storage->openAlerts());
        self::assertCount(2, $this->courier->sent);

        $this->product->states = [];
        $this->clock->sleep(60);
        $this->evaluator->tick();
        self::assertSame([], $this->storage->openAlerts());
        self::assertCount(4, $this->courier->sent);
    }

    public function testAStateThatComesBackBeforeTheDurationStartsAgain(): void
    {
        $this->rule(type: 'fake.worker.none', duration: 300);
        $state = new SignalState('fake.worker.none', new ObjectReference('fake', 'worker', 'async'), 'no live worker');

        $this->product->states = [$state];
        $this->evaluator->tick();
        $this->clock->sleep(200);
        $this->product->states = [];
        $this->evaluator->tick();
        $this->clock->sleep(60);
        $this->product->states = [$state];
        $this->evaluator->tick();
        $this->clock->sleep(200);
        $this->evaluator->tick();

        self::assertSame([], $this->storage->openAlerts());
    }

    public function testAMeasuredStateComparesWithTheThresholdOfTheRule(): void
    {
        $this->rule(type: 'fake.endpoint.error_rate', threshold: 10.0);
        $this->product->states = [new SignalState('fake.endpoint.error_rate', new ObjectReference('fake', 'endpoint', 'catalog'), '5xx rate 7.9 %', ['endpoint' => 'catalog'], 7.9)];

        $this->evaluator->tick();
        self::assertSame([], $this->storage->openAlerts());

        $this->product->states = [new SignalState('fake.endpoint.error_rate', new ObjectReference('fake', 'endpoint', 'catalog'), '5xx rate 12.4 %', ['endpoint' => 'catalog'], 12.4)];
        $this->evaluator->tick();
        self::assertSame([12.4], array_map(static fn ($alert) => $alert->value, $this->storage->openAlerts()));
    }

    public function testAProviderThatFailsLeavesItsAlertsOpen(): void
    {
        $this->rule(type: 'fake.worker.none');
        $this->product->states = [new SignalState('fake.worker.none', new ObjectReference('fake', 'worker', 'async'), 'no live worker')];
        $this->evaluator->tick();

        $this->product->failing = true;
        $this->clock->sleep(60);
        $this->evaluator->tick();

        self::assertCount(1, $this->storage->openAlerts());
    }

    public function testASilenceHoldsBackNotificationsButTheAlertStillOpens(): void
    {
        $rule = $this->rule();
        $now = $this->clock->now();
        $this->storage->saveSilence(new Silence(null, SilenceScope::Rule, (string) $rule->id, $now, $now->modify('+2 hours'), 'ERP maintenance', 'admin@demo.test'));

        $this->failRun('orders_sync');

        $alert = $this->storage->openAlerts()[0];
        self::assertSame([], $this->courier->sent);
        self::assertNotNull($alert->id);
        self::assertSame([DeliveryStatus::HeldBySilence, DeliveryStatus::HeldBySilence], array_map(static fn ($delivery) => $delivery->status, $this->storage->deliveriesForAlert($alert->id)));
    }

    public function testAFailingChannelIsTriedAgainLaterThenFailedForGood(): void
    {
        $this->rule(recipients: new Recipients(channels: ['slack_dev', 'nowhere']));
        $this->courier->broken = ['slack_dev'];

        $this->failRun('orders_sync');

        $alert = $this->storage->openAlerts()[0];
        self::assertNotNull($alert->id);
        $deliveries = $this->storage->deliveriesForAlert($alert->id);
        self::assertSame([DeliveryStatus::Failed, DeliveryStatus::Retrying], array_map(static fn ($delivery) => $delivery->status, $deliveries), 'an undeclared channel is not tried again');
        self::assertSame(['nowhere', 'slack_dev'], array_map(static fn ($delivery) => $delivery->channel, $deliveries));
        self::assertSame(1, $deliveries[1]->attempts);
        self::assertSame('channel_not_found', $deliveries[1]->error);
        self::assertEquals(new \DateTimeImmutable('2026-11-28 13:01:00', new \DateTimeZone('UTC')), $deliveries[1]->retryAt);

        self::assertSame(0, $this->retries->run(), 'nothing is due before the delay');
        foreach ([60, 300, 900] as $delay) {
            $this->clock->sleep($delay);
            self::assertSame(1, $this->retries->run());
        }

        $slack = $this->storage->deliveriesForAlert($alert->id)[1];
        self::assertSame(DeliveryStatus::Failed, $slack->status);
        self::assertSame(4, $slack->attempts);
        self::assertNull($slack->retryAt);
        $this->clock->sleep(3600);
        self::assertSame(0, $this->retries->run());
    }

    public function testASendTriedAgainGoesThroughOnceTheChannelIsBack(): void
    {
        $this->rule(recipients: new Recipients(channels: ['slack_dev']));
        $this->courier->broken = ['slack_dev'];
        $this->failRun('orders_sync');

        $this->courier->broken = [];
        $this->clock->sleep(60);
        self::assertSame(1, $this->retries->run());

        $alert = $this->storage->openAlerts()[0];
        self::assertNotNull($alert->id);
        $slack = $this->storage->deliveriesForAlert($alert->id)[0];
        self::assertSame(DeliveryStatus::Sent, $slack->status);
        self::assertSame(2, $slack->attempts);
        self::assertSame(['#slack_dev'], $this->courier->recipients());
    }

    public function testAcknowledgingKeepsTheAlertOpenAndResolvingByHandNotifies(): void
    {
        $this->rule();
        $this->failRun('orders_sync');
        $this->courier->sent = [];

        $alert = $this->evaluator->acknowledge($this->storage->openAlerts()[0], 'ops@demo.test', 'calling the ERP support');
        self::assertSame(AlertState::Acknowledged, $alert->state);
        self::assertCount(1, $this->storage->openAlerts());

        $this->evaluator->resolveByHand($alert, 'ops@demo.test');
        self::assertSame([], $this->storage->openAlerts());
        self::assertCount(2, $this->courier->sent);
        self::assertNotNull($alert->id);
        self::assertSame(['resolved', 'acknowledged', 'signal', 'opened'], array_map(static fn ($entry) => $entry->kind->value, $this->storage->entries($alert->id)));
    }

    public function testAnAddressIsNotHeldBackByUserPreferences(): void
    {
        $this->storage->savePreference(new Preference('ops@demo.test', Severity::Critical));
        $this->rule(severity: Severity::Warning);

        $this->failRun('orders_sync');

        self::assertSame(['ops@demo.test', '#ops_teams'], $this->courier->recipients(), 'free addresses are not users: their preferences do not apply');
    }

    /**
     * @param array<string, list<string>> $filters
     */
    private function rule(
        string $type = 'fake.run.failed',
        int $count = 1,
        int $duration = 0,
        ?float $threshold = null,
        array $filters = [],
        Grouping $grouping = Grouping::Subject,
        Severity $severity = Severity::Warning,
        string $name = 'Workflow failures',
        ?Recipients $recipients = null,
    ): Rule {
        return $this->storage->saveRule(new Rule(
            null,
            $name,
            $type,
            $severity,
            $recipients ?? new Recipients(emails: ['ops@demo.test'], channels: ['ops_teams']),
            $filters,
            $count,
            3600,
            $duration,
            $threshold,
            $grouping,
        ));
    }

    private function failRun(string $workflow): void
    {
        $this->evaluator->onEvent(new SignalEvent('fake.run.failed', new ObjectReference('fake', 'workflow', $workflow), 'step push_erp failed', ['workflow' => $workflow]));
    }
}

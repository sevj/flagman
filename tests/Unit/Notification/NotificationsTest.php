<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Notification;

use Doctrine\DBAL\DriverManager;
use Flagman\Alert\Alert;
use Flagman\Alert\AlertState;
use Flagman\Alert\Silence;
use Flagman\Alert\Silences;
use Flagman\Alert\SilenceScope;
use Flagman\Notification\AcknowledgeLinks;
use Flagman\Notification\Channels;
use Flagman\Notification\Delivery;
use Flagman\Notification\DeliveryStatus;
use Flagman\Notification\MessageFactory;
use Flagman\Notification\Notifications;
use Flagman\Notification\Person;
use Flagman\Notification\Preference;
use Flagman\Notification\Reason;
use Flagman\Notification\RecipientResolver;
use Flagman\Notification\Retries;
use Flagman\Notification\TestMessage;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Storage\DbalStorage;
use Flagman\Tests\Fixtures\FakeCourier;
use Flagman\Tests\Fixtures\FakeUsers;
use Flagman\Tests\Fixtures\NoRoutes;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Translation\IdentityTranslator;

final class NotificationsTest extends TestCase
{
    private MockClock $clock;
    private DbalStorage $storage;
    private FakeCourier $courier;
    private FakeUsers $users;
    private Notifications $notifications;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-30 09:00:00', 'UTC');
        $this->storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $this->clock);
        $this->storage->setup();
        $this->courier = new FakeCourier();
        $this->users = new FakeUsers([new Person('ana@ember.test', true), new Person('tom@ember.test', true)], ['fluxx:operator' => ['ana@ember.test', 'tom@ember.test']]);
        $this->notifications = new Notifications(
            new RecipientResolver($this->users),
            $this->storage,
            new Silences($this->storage),
            new MessageFactory(new IdentityTranslator(), new NoRoutes(), new AcknowledgeLinks(new NoRoutes(), new UriSigner('secret'))),
            $this->courier,
            $this->storage,
            new Channels(['ops_teams' => 'null://null']),
        );
    }

    public function testAUserWhosePreferencesHoldTheAlertBackIsSkippedAndRecorded(): void
    {
        $this->storage->savePreference(new Preference('tom@ember.test', Severity::Critical));
        $rule = $this->rule(new Recipients(roles: ['fluxx:operator']));
        $alert = $this->alert($rule, Severity::Warning);

        $this->notifications->notify($alert, $rule, Reason::Opened, $this->clock->now());

        self::assertSame(['ana@ember.test'], $this->courier->recipients());
        self::assertSame([DeliveryStatus::SkippedPreferences->value, DeliveryStatus::Sent->value], $this->statuses($alert, 'tom@ember.test', 'ana@ember.test'));
    }

    public function testACriticalAlertReachesEvenAUserWhoMutedItsProduct(): void
    {
        $this->storage->savePreference(new Preference('tom@ember.test', Severity::Info, ['fluxx']));
        $rule = $this->rule(new Recipients(users: ['tom@ember.test']));

        $this->notifications->notify($this->alert($rule, Severity::Critical), $rule, Reason::Opened, $this->clock->now());

        self::assertSame(['tom@ember.test'], $this->courier->recipients());
    }

    public function testAChannelMissingFromTheConfigurationFailsWithoutBeingTriedAgain(): void
    {
        $rule = $this->rule(new Recipients(channels: ['ops_teams', 'gone_channel']));
        $alert = $this->alert($rule);

        $this->notifications->notify($alert, $rule, Reason::Opened, $this->clock->now());

        self::assertSame(['#ops_teams'], $this->courier->recipients());
        $failed = array_values(array_filter($this->storage->deliveriesForAlert((int) $alert->id), static fn (Delivery $delivery): bool => 'gone_channel' === $delivery->channel));
        self::assertSame(DeliveryStatus::Failed, $failed[0]->status);
        self::assertSame(0, $failed[0]->attempts);
        self::assertSame([], $this->storage->dueRetries($this->clock->now()->modify('+1 day')));
    }

    public function testAResolutionIsOnlySentWhenTheRuleAsksForIt(): void
    {
        $quiet = $this->rule(new Recipients(emails: ['ops@ember.test']), notifyResolved: false);
        $told = $this->rule(new Recipients(emails: ['ops@ember.test']), name: 'Told');

        $this->notifications->notify($this->alert($quiet, state: AlertState::Resolved), $quiet, Reason::Resolved, $this->clock->now());
        self::assertSame([], $this->courier->sent);

        $this->notifications->notify($this->alert($told, state: AlertState::Resolved), $told, Reason::Resolved, $this->clock->now());
        self::assertSame(['ops@ember.test'], $this->courier->recipients());
    }

    public function testATestMessageAnswersAtOnceAndIsNeverTriedAgain(): void
    {
        $this->courier->broken = ['ops_teams'];
        $test = new TestMessage($this->notifications, new IdentityTranslator(), $this->clock);

        self::assertSame('channel_not_found', $test->send('ops_teams'));
        self::assertSame([], $this->storage->dueRetries($this->clock->now()->modify('+1 day')));
        self::assertSame(1, $this->storage->countDeliveriesSince($this->clock->now()->modify('-1 minute'), DeliveryStatus::Failed, 'ops_teams'));

        $this->courier->broken = [];
        self::assertNull($test->send(Channels::EMAIL, new Person('ops@ember.test', false)));
        self::assertSame(['ops@ember.test'], $this->courier->recipients());
    }

    public function testARetryDueWhileASilenceRunsIsHeldBackNotSent(): void
    {
        $this->courier->broken = ['ops_teams'];
        $rule = $this->rule(new Recipients(channels: ['ops_teams']));
        $alert = $this->alert($rule);
        $this->notifications->notify($alert, $rule, Reason::Opened, $this->clock->now());
        $this->courier->broken = [];

        $this->clock->sleep(30);
        $this->storage->saveSilence(new Silence(null, SilenceScope::Rule, (string) $rule->id, $this->clock->now(), $this->clock->now()->modify('+1 hour'), 'ERP maintenance', 'ops@ember.test'));
        $this->clock->sleep(60);

        $retries = new Retries($this->storage, $this->storage, $this->storage, $this->users, $this->notifications, $this->clock);
        self::assertSame(1, $retries->run());
        self::assertSame([], $this->courier->sent);
        self::assertSame(DeliveryStatus::HeldBySilence, $this->storage->deliveriesForAlert((int) $alert->id)[0]->status);
    }

    public function testARetryWithoutItsAlertStopsForGood(): void
    {
        $this->storage->recordDelivery(new Delivery(null, $this->clock->now(), Reason::Opened, 'ops_teams', 'ops_teams', DeliveryStatus::Retrying, 1, 'timeout', $this->clock->now()));
        $this->clock->sleep(1);

        $retries = new Retries($this->storage, $this->storage, $this->storage, $this->users, $this->notifications, $this->clock);

        self::assertSame(1, $retries->run());
        self::assertSame([], $this->courier->sent);
        self::assertSame(0, $retries->run(), 'given up: never due again');
    }

    private function rule(Recipients $recipients, bool $notifyResolved = true, string $name = 'Workflow failures'): Rule
    {
        return $this->storage->saveRule(new Rule(null, $name, 'fluxx.run.failed', Severity::Warning, $recipients, notifyResolved: $notifyResolved));
    }

    private function alert(Rule $rule, Severity $severity = Severity::Warning, AlertState $state = AlertState::Open): Alert
    {
        $now = $this->clock->now();
        $alert = $this->storage->insertAlert(new Alert(null, (int) $rule->id, $rule->id.'|fluxx:workflow:orders_sync', 'fluxx.run.failed', SignalKind::Event, 'fluxx', 'fluxx:workflow:orders_sync', $severity, AlertState::Open, 1, 'step push_erp failed', $now, $now, $now));
        self::assertNotNull($alert);
        if (AlertState::Resolved === $state) {
            $alert = $alert->resolve($now->modify('+20 minutes'), null);
            $this->storage->updateAlert($alert);
        }

        return $alert;
    }

    /**
     * @return list<string>
     */
    private function statuses(Alert $alert, string ...$recipients): array
    {
        $byRecipient = [];
        foreach ($this->storage->deliveriesForAlert((int) $alert->id) as $delivery) {
            $byRecipient[$delivery->recipient] = $delivery->status->value;
        }

        return array_values(array_map(static fn (string $recipient): string => $byRecipient[$recipient] ?? 'none', $recipients));
    }
}

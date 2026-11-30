<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Notification;

use Flagman\Alert\Alert;
use Flagman\Alert\AlertState;
use Flagman\Notification\AcknowledgeLinks;
use Flagman\Notification\MessageFactory;
use Flagman\Notification\Person;
use Flagman\Notification\Reason;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Tests\Fixtures\QueryRoutes;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Translation\IdentityTranslator;

final class MessageFactoryTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-11-30 10:00:00', new \DateTimeZone('UTC'));
    }

    public function testAnOpenedAlertCarriesItsSeverityItsLastMessageAndAnAcknowledgeLinkForAPerson(): void
    {
        $message = $this->factory()->build($this->alert(), $this->rule(), Reason::Opened, new Person('ana@ember.test', true), $this->now);

        self::assertSame('[SEVERITY.CRITICAL] fluxx · Workflow failures', $message->subject);
        self::assertSame('step push_erp failed', $message->summary);
        self::assertSame('bad', $message->tone);
        self::assertSame('https://flagman.test/flagman_alert?id=12', $message->url);
        self::assertNotNull($message->acknowledgeUrl);
        self::assertStringContainsString('by=ana%40ember.test', $message->acknowledgeUrl);
        self::assertSame('notification.footer.user', $message->footer);
        self::assertSame(3, $message->data['count']);
    }

    public function testAChannelOrAnAcknowledgedAlertGetsNoAcknowledgeLink(): void
    {
        $factory = $this->factory();

        self::assertNull($factory->build($this->alert(), $this->rule(), Reason::Opened, null, $this->now)->acknowledgeUrl);
        $acknowledged = $factory->build($this->alert()->acknowledge($this->now, 'tom@ember.test', 'on it'), $this->rule(), Reason::Opened, new Person('ana@ember.test', false), $this->now);
        self::assertNull($acknowledged->acknowledgeUrl);
        self::assertSame('tom@ember.test: on it', $acknowledged->facts['notification.fact.acknowledged']);
        self::assertSame('notification.footer.address', $acknowledged->footer);
    }

    public function testAResolutionSaysHowLongTheAlertLastedAndRecallsItsLastMessage(): void
    {
        $resolved = $this->alert()->resolve($this->now->modify('+2 hours 5 minutes'), null);

        $message = $this->factory()->build($resolved, $this->rule(), Reason::Resolved, null, $this->now->modify('+3 hours'));

        self::assertSame('[NOTIFICATION.REASON.RESOLVED] fluxx · Workflow failures', $message->subject);
        self::assertSame('notification.summary.resolved', $message->summary);
        self::assertSame('ok', $message->tone);
        self::assertSame('notification.fact.last_message', array_key_first($message->facts));
    }

    private function factory(): MessageFactory
    {
        $urls = new QueryRoutes();

        return new MessageFactory(new IdentityTranslator(), $urls, new AcknowledgeLinks($urls, new UriSigner('secret')));
    }

    private function rule(): Rule
    {
        return new Rule(4, 'Workflow failures', 'fluxx.run.failed', Severity::Critical, new Recipients(emails: ['ops@ember.test']));
    }

    private function alert(): Alert
    {
        return new Alert(12, 4, '4|fluxx:workflow:orders_sync', 'fluxx.run.failed', SignalKind::Event, 'fluxx', 'fluxx:workflow:orders_sync', Severity::Critical, AlertState::Open, 3, 'step push_erp failed', $this->now, $this->now, $this->now);
    }
}

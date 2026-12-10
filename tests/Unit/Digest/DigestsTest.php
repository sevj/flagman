<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Digest;

use Doctrine\DBAL\DriverManager;
use Flagman\Digest\Digest;
use Flagman\Digest\Digests;
use Flagman\Digest\DigestSections;
use Flagman\Digest\Frequency;
use Flagman\Notification\DeliveryStatus;
use Flagman\Notification\Person;
use Flagman\Notification\Preference;
use Flagman\Notification\RecipientResolver;
use Flagman\Rule\Recipients;
use Flagman\Storage\DbalStorage;
use Flagman\Tests\Fixtures\FakeDigestCourier;
use Flagman\Tests\Fixtures\FakeUsers;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Correlation\SectionFact;
use Switchyard\Contracts\Digest\DigestPeriod;
use Switchyard\Contracts\Digest\DigestSection;
use Switchyard\Contracts\Digest\DigestSectionProviderInterface;
use Switchyard\Contracts\Digest\DigestSectionType;
use Switchyard\Contracts\Reference\Tone;
use Switchyard\Contracts\Signal\Severity;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\IdentityTranslator;

final class DigestsTest extends TestCase
{
    private MockClock $clock;
    private DbalStorage $storage;
    private FakeDigestCourier $courier;
    private Digests $digests;
    /** @var array<string, DigestSection|null> */
    private array $given = [];
    /** @var list<DigestPeriod> */
    private array $asked = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-10 06:59:00', 'UTC');
        $this->storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $this->clock);
        $this->storage->setup();
        $this->courier = new FakeDigestCourier();
        $users = new FakeUsers([new Person('ana@ember.test', true, 'fr'), new Person('tom@ember.test', true)], ['fluxx:operator' => ['ana@ember.test', 'tom@ember.test']]);
        $this->given = [
            'fluxx.runs' => new DigestSection('Runs', Tone::Bad, 12, [new SectionFact('Failed', '2', Tone::Bad)]),
            'signalbox.calls' => new DigestSection('Partner calls', Tone::Ok),
        ];
        $test = $this;
        $provider = new class($test) implements DigestSectionProviderInterface {
            public function __construct(private DigestsTest $test)
            {
            }

            public function digestSectionTypes(): array
            {
                return [new DigestSectionType('fluxx.runs', 'runs', 'fluxx'), new DigestSectionType('signalbox.calls', 'calls', 'signalbox')];
            }

            public function digestSection(string $type, DigestPeriod $period, string $locale): ?DigestSection
            {
                return $this->test->give($type, $period);
            }
        };
        $this->digests = new Digests($this->storage, new DigestSections([$provider]), new RecipientResolver($users), $this->storage, $users, $this->courier, $this->storage, new IdentityTranslator(), $this->clock);
    }

    public function give(string $type, DigestPeriod $period): ?DigestSection
    {
        $this->asked[] = $period;

        return $this->given[$type] ?? null;
    }

    public function testADueDigestGoesOnceToEachRecipientForThePeriodSinceThePreviousOne(): void
    {
        $digest = $this->save(['fluxx.runs', 'signalbox.calls'], new Recipients(roles: ['fluxx:operator'], emails: ['boss@ember.test']));

        self::assertSame(0, $this->digests->sendDue());
        $this->clock->modify('2026-12-10 07:00:00');
        self::assertSame(1, $this->digests->sendDue());
        self::assertSame(0, $this->digests->sendDue());

        self::assertSame(['ana@ember.test', 'tom@ember.test', 'boss@ember.test'], $this->courier->recipients());
        $message = $this->courier->sent[0]['message'];
        self::assertSame('bad', $message->tone);
        self::assertSame(['Runs', 'Partner calls'], array_map(static fn (DigestSection $section): string => $section->title, $message->sections));
        self::assertSame('fr', $message->locale);
        self::assertSame('2026-12-09 07:00', $this->asked[0]->from->format('Y-m-d H:i'));
        self::assertSame('2026-12-10 07:00', $this->asked[0]->to->format('Y-m-d H:i'));
        // One set of sections per locale, not per recipient.
        self::assertCount(4, $this->asked);
        self::assertCount(3, $this->storage->lastDigestSends([(int) $digest->id])[(int) $digest->id]);
    }

    public function testAMutedProductLeavesItsSectionOutAndAnEmptyDigestIsNotSent(): void
    {
        $this->storage->savePreference(new Preference('tom@ember.test', Severity::Info, ['fluxx']));
        $this->save(['fluxx.runs'], new Recipients(roles: ['fluxx:operator']));
        $this->clock->modify('2026-12-10 07:00:00');

        $this->digests->sendDue();

        self::assertSame(['ana@ember.test'], $this->courier->recipients());
    }

    public function testAFailedSendIsTriedAgainForTheSamePeriod(): void
    {
        $digest = $this->save(['fluxx.runs'], new Recipients(emails: ['full@ember.test']));
        $this->courier->broken = ['full@ember.test'];
        $this->clock->modify('2026-12-10 07:00:00');
        $this->digests->sendDue();
        $send = $this->storage->lastDigestSends([(int) $digest->id])[(int) $digest->id][0];
        self::assertSame(DeliveryStatus::Retrying, $send->status);
        self::assertSame([], $this->storage->dueRetries($this->clock->now()->modify('+1 hour')), 'The alerts\' retries leave digests alone.');

        $this->courier->broken = [];
        $this->clock->modify('2026-12-10 07:01:30');
        self::assertSame(1, $this->digests->retryDue());

        self::assertSame(['full@ember.test'], $this->courier->recipients());
        self::assertSame('2026-12-10 07:00', $this->asked[\count($this->asked) - 1]->to->format('Y-m-d H:i'));
        self::assertSame(DeliveryStatus::Sent, $this->storage->lastDigestSends([(int) $digest->id])[(int) $digest->id][0]->status);
    }

    public function testSendingItToOneselfDoesNotCountAsItsSend(): void
    {
        $digest = $this->save(['fluxx.runs'], new Recipients(emails: ['boss@ember.test']));

        self::assertNull($this->digests->sendTo($digest, new Person('me@ember.test', false)));

        self::assertSame(['me@ember.test'], $this->courier->recipients());
        self::assertSame([], $this->storage->lastDigestSends([(int) $digest->id]));
        self::assertTrue($this->storage->digest((int) $digest->id)?->lastDueAt == new \DateTimeImmutable('2026-12-09 07:00:00', new \DateTimeZone('UTC')));
    }

    /**
     * @param list<string> $sections
     */
    private function save(array $sections, Recipients $recipients): Digest
    {
        $digest = new Digest(null, 'Morning report', Frequency::Daily, '07:00', 'UTC', $sections, $recipients);

        return $this->storage->saveDigest($digest->withLastDueAt($digest->latestDueAt($this->clock->now())));
    }
}

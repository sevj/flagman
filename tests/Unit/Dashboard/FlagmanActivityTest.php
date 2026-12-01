<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Dashboard;

use Doctrine\DBAL\DriverManager;
use Flagman\Alert\Alert;
use Flagman\Alert\AlertState;
use Flagman\Dashboard\Access;
use Flagman\Dashboard\Suite\FlagmanActivity;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Storage\DbalStorage;
use Flagman\Tests\Fixtures\QueryRoutes;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Switchyard\Kit\Activity\ActivityEntry;
use Switchyard\Kit\Navigation\Tone;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\IdentityTranslator;

final class FlagmanActivityTest extends TestCase
{
    public function testAnAlertThatFiredAndOneResolvedAreTheSubjectsOfTheirLines(): void
    {
        $clock = new MockClock('-1 hour', 'UTC');
        $storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $clock);
        $storage->setup();
        $rule = (int) $storage->saveRule(new Rule(null, 'Workflow failures', 'fluxx.run.failed', Severity::Warning, new Recipients(emails: ['ops@ember.test'])))->id;
        $now = $clock->now();
        $open = $storage->insertAlert(new Alert(null, $rule, $rule.'|a', 'fluxx.run.failed', SignalKind::Event, 'fluxx', 'fluxx:workflow:a', Severity::Critical, AlertState::Open, 1, 'a failed', $now, $now, $now));
        $done = $storage->insertAlert(new Alert(null, $rule, $rule.'|b', 'fluxx.run.failed', SignalKind::Event, 'fluxx', 'fluxx:workflow:b', Severity::Warning, AlertState::Open, 1, 'b failed', $now->modify('-10 minutes'), $now->modify('-10 minutes'), $now->modify('-10 minutes')));
        self::assertNotNull($open);
        self::assertNotNull($done);
        $storage->updateAlert($done->resolve($now->modify('+5 minutes'), 'ops@ember.test'));

        $entries = [...(new FlagmanActivity($storage, new Access(), new IdentityTranslator(), new QueryRoutes()))->recent(10)];

        self::assertSame([
            ['suite.activity.resolved', Tone::Ok, 'flagman:alert:'.$done->id, 'ops@ember.test'],
            ['suite.activity.fired', Tone::Bad, 'flagman:alert:'.$open->id, null],
            ['suite.activity.fired', Tone::Warning, 'flagman:alert:'.$done->id, null],
        ], array_map(static fn (ActivityEntry $entry): array => [$entry->text, $entry->tone, (string) $entry->subject, $entry->actor], $entries));
    }

    public function testAUserWhoCannotViewFlagmanSeesNoActivity(): void
    {
        $storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), new MockClock());
        $storage->setup();
        $denied = $this->createStub(AuthorizationCheckerInterface::class);
        $denied->method('isGranted')->willReturn(false);

        self::assertSame([], [...(new FlagmanActivity($storage, new Access($denied), new IdentityTranslator(), new QueryRoutes()))->recent(10)]);
    }
}

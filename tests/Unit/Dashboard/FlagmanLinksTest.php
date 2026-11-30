<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Dashboard;

use Doctrine\DBAL\DriverManager;
use Flagman\Dashboard\Suite\FlagmanLinks;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Storage\DbalStorage;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\Severity;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class FlagmanLinksTest extends TestCase
{
    public function testEachEnabledRuleWatchesAProductOrTheOneObjectItsFilterNames(): void
    {
        $storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), new MockClock('2026-11-30 12:00:00', 'UTC'));
        $storage->setup();
        $failures = $storage->saveRule(new Rule(null, 'Workflow failures', 'fluxx.run.failed', Severity::Warning, new Recipients(roles: ['fluxx:operator'])));
        $payments = $storage->saveRule(new Rule(null, 'Payments', 'tollbooth.inbound.failed', Severity::Critical, new Recipients(roles: ['tollbooth:operator']), ['source' => ['payments']]));
        $storage->saveRule(new Rule(null, 'Two sources', 'tollbooth.inbound.failed', Severity::Warning, new Recipients(), ['source' => ['a', 'b']]));
        $storage->saveRule(new Rule(null, 'Off', 'headway.job.failed', Severity::Warning, new Recipients(), enabled: false));

        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/'.$route.'/'.(\is_scalar($parameters['id'] ?? null) ? $parameters['id'] : ''));
        $links = new FlagmanLinks($storage, $urls);

        $keys = array_map(static fn (Link $link): string => $link->key(), iterator_to_array($links->links(), false));
        sort($keys);
        self::assertSame([
            'flagman:rule:'.$failures->id.'|watches|product:fluxx',
            'flagman:rule:'.$payments->id.'|watches|tollbooth:source:payments',
            'flagman:rule:3|watches|product:tollbooth',
        ], $keys);

        self::assertSame('/flagman_rule/'.$payments->id, $links->resolve(ObjectReference::fromString('flagman:rule:'.$payments->id))?->url);
        self::assertNull($links->resolve(ObjectReference::fromString('flagman:rule:99')));
    }
}

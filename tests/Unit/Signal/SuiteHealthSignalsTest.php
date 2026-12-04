<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Signal;

use Flagman\Signal\AlertTypeCatalog;
use Flagman\Signal\SuiteHealthSignals;
use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Signal\AlertType;
use Switchyard\Kit\Health\HealthCheck;
use Switchyard\Kit\Health\HealthCheckProviderInterface;
use Switchyard\Kit\Health\HealthStatus;

final class SuiteHealthSignalsTest extends TestCase
{
    public function testTheChecksRunOnlyForTheRuleEditor(): void
    {
        $provider = new class implements HealthCheckProviderInterface {
            public int $runs = 0;

            public function product(): string
            {
                return 'fake';
            }

            public function checks(): iterable
            {
                ++$this->runs;

                yield new HealthCheck('storage', 'Storage', HealthStatus::Ok);
            }
        };
        $signals = new SuiteHealthSignals([$provider]);
        $catalog = new AlertTypeCatalog([$signals], $signals);

        self::assertSame([['fake'], [], ['warning', 'critical']], self::choices($catalog->get(SuiteHealthSignals::TYPE)));
        self::assertSame(0, $provider->runs, 'Knowing the type exists runs no check.');

        self::assertSame([['fake'], ['fake.storage'], ['warning', 'critical']], self::choices($catalog->withChoices(SuiteHealthSignals::TYPE)));
        self::assertSame(1, $provider->runs);
    }

    /**
     * @return list<list<string>>
     */
    private static function choices(?AlertType $type): array
    {
        self::assertNotNull($type);

        return array_map(static fn ($attribute): array => $attribute->choices, $type->attributes);
    }
}

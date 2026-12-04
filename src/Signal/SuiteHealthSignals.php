<?php

declare(strict_types=1);

namespace Flagman\Signal;

use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\AlertAttribute;
use Switchyard\Contracts\Signal\AlertType;
use Switchyard\Contracts\Signal\AlertTypeProviderInterface;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Switchyard\Contracts\Signal\SignalState;
use Switchyard\Contracts\Signal\SignalStateProviderInterface;
use Switchyard\Kit\Health\HealthCheckProviderInterface;
use Switchyard\Kit\Health\HealthStatus;

/**
 * The suite's health checks as a state source: any check of any product can alert without that product
 * emitting anything. Flagman's own checks are left out: they watch the alerting, which cannot alert about itself.
 */
final readonly class SuiteHealthSignals implements AlertTypeProviderInterface, SignalStateProviderInterface
{
    public const string TYPE = 'switchyard.health.check';
    private const string OWN = 'flagman';

    /**
     * @param iterable<HealthCheckProviderInterface> $providers
     */
    public function __construct(private iterable $providers)
    {
    }

    /**
     * Without the checks' names: only running every check of the suite tells them, and the catalog is read on
     * pages that just need to know a type exists.
     */
    public function alertTypes(): array
    {
        return [$this->type([])];
    }

    /**
     * The type with the checks' names a rule may filter on. Runs every check of the suite: for the rule editor only.
     */
    public function typeWithChecks(): AlertType
    {
        $checks = [];
        foreach ($this->providers as $provider) {
            if (self::OWN === $provider->product()) {
                continue;
            }
            try {
                foreach ($provider->checks() as $check) {
                    $checks[] = $provider->product().'.'.$check->id;
                }
            } catch (\Throwable) {
            }
        }
        sort($checks);

        return $this->type(array_values(array_unique($checks)));
    }

    /**
     * @param list<string> $checks
     */
    private function type(array $checks): AlertType
    {
        $products = [];
        foreach ($this->providers as $provider) {
            if (self::OWN !== $provider->product()) {
                $products[] = $provider->product();
            }
        }
        sort($products);

        return new AlertType(
            self::TYPE,
            SignalKind::State,
            'alert_type.health_check',
            'flagman',
            [
                new AlertAttribute('product', 'attribute.product', array_values(array_unique($products))),
                new AlertAttribute('check', 'attribute.check', $checks),
                new AlertAttribute('status', 'attribute.status', [HealthStatus::Warning->value, HealthStatus::Critical->value]),
            ],
            suggestedSeverity: Severity::Critical,
        );
    }

    public function states(): iterable
    {
        foreach ($this->providers as $provider) {
            $product = $provider->product();
            if (self::OWN === $product) {
                continue;
            }
            foreach ($provider->checks() as $check) {
                if (!\in_array($check->status, [HealthStatus::Warning, HealthStatus::Critical], true)) {
                    continue;
                }

                yield new SignalState(
                    self::TYPE,
                    new ObjectReference('switchyard', 'health_check', $product.'.'.$check->id),
                    null === $check->detail ? $check->label : $check->label.': '.$check->detail,
                    ['product' => $product, 'check' => $product.'.'.$check->id, 'status' => $check->status->value],
                );
            }
        }
    }
}

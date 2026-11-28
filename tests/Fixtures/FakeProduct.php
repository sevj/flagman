<?php

declare(strict_types=1);

namespace Flagman\Tests\Fixtures;

use Switchyard\Contracts\Signal\AlertAttribute;
use Switchyard\Contracts\Signal\AlertType;
use Switchyard\Contracts\Signal\AlertTypeProviderInterface;
use Switchyard\Contracts\Signal\Measure;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Switchyard\Contracts\Signal\SignalState;
use Switchyard\Contracts\Signal\SignalStateProviderInterface;

/**
 * A product emitting a failure event, a plain state and a measured state, whose current states tests set.
 */
final class FakeProduct implements AlertTypeProviderInterface, SignalStateProviderInterface
{
    /**
     * @var list<SignalState>
     */
    public array $states = [];

    public bool $failing = false;

    public function alertTypes(): array
    {
        return [
            new AlertType('fake.run.failed', SignalKind::Event, 'fake.run_failed', 'messages', [new AlertAttribute('workflow', 'workflow', ['orders_sync', 'stock'])], suggestedSeverity: Severity::Warning),
            new AlertType('fake.worker.none', SignalKind::State, 'fake.worker_none', 'messages', suggestedSeverity: Severity::Critical),
            new AlertType('fake.endpoint.error_rate', SignalKind::State, 'fake.error_rate', 'messages', [new AlertAttribute('endpoint', 'endpoint')], new Measure('%', true, 5.0)),
        ];
    }

    public function states(): iterable
    {
        if ($this->failing) {
            throw new \RuntimeException('database is down');
        }

        return $this->states;
    }
}

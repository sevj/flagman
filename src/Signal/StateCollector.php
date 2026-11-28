<?php

declare(strict_types=1);

namespace Flagman\Signal;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Switchyard\Contracts\Signal\SignalStateProviderInterface;

final readonly class StateCollector
{
    /**
     * @param iterable<SignalStateProviderInterface> $providers
     */
    public function __construct(
        private iterable $providers,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function collect(): Collection
    {
        $states = [];
        $failed = [];
        foreach ($this->providers as $provider) {
            try {
                foreach ($provider->states() as $state) {
                    $states[] = $state;
                }
            } catch (\Throwable $exception) {
                $failed[] = $provider::class;
                $this->logger->error('Flagman could not read the states of {provider}: {message}', [
                    'provider' => $provider::class,
                    'message' => $exception->getMessage(),
                    'exception' => $exception,
                ]);
            }
        }

        return new Collection($states, $failed);
    }
}

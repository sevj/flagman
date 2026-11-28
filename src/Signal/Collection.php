<?php

declare(strict_types=1);

namespace Flagman\Signal;

use Switchyard\Contracts\Signal\SignalState;

final readonly class Collection
{
    /**
     * @param list<SignalState>  $states
     * @param list<class-string> $failedProviders providers that threw: their alerts are left as they are
     */
    public function __construct(
        public array $states,
        public array $failedProviders = [],
    ) {
    }

    /**
     * @return list<SignalState>
     */
    public function ofType(string $type): array
    {
        return array_values(array_filter($this->states, static fn (SignalState $state): bool => $state->type === $type));
    }

    public function complete(): bool
    {
        return [] === $this->failedProviders;
    }
}

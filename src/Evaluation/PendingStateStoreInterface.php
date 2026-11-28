<?php

declare(strict_types=1);

namespace Flagman\Evaluation;

interface PendingStateStoreInterface
{
    /**
     * @return array<string, PendingState> keyed by alert key
     */
    public function pendingOf(int $ruleId): array;

    public function keepPending(PendingState $state): void;

    public function forgetPending(string $key): void;
}

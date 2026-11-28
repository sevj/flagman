<?php

declare(strict_types=1);

namespace Flagman\Evaluation;

/**
 * A bad state seen by a rule that has not lasted long enough to open an alert yet.
 */
final readonly class PendingState
{
    public function __construct(
        public string $key,
        public int $ruleId,
        public \DateTimeImmutable $since,
        public \DateTimeImmutable $lastSeenAt,
    ) {
    }
}

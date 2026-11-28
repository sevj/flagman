<?php

declare(strict_types=1);

namespace Flagman\Alert;

use Switchyard\Contracts\Signal\Severity;

final readonly class AlertFilter
{
    /**
     * @param bool                    $open          include the open (and acknowledged) alerts
     * @param \DateTimeImmutable|null $resolvedSince include the alerts resolved since then; null for none
     */
    public function __construct(
        public bool $open = true,
        public ?\DateTimeImmutable $resolvedSince = null,
        public ?Severity $severity = null,
        public ?string $product = null,
        public ?int $ruleId = null,
        public string $text = '',
        public int $limit = 200,
    ) {
    }
}

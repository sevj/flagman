<?php

declare(strict_types=1);

namespace Flagman\Alert;

use Symfony\Contracts\Service\ResetInterface;

/**
 * The open alerts counted once per request: the product's tagline, its menu and the suite's pages all show them.
 *
 * @internal
 */
final class OpenCounts implements ResetInterface
{
    /** @var array{critical: int, warning: int, info: int, acknowledged: int}|null */
    private ?array $counts = null;

    public function __construct(
        private readonly AlertStoreInterface $alerts,
    ) {
    }

    /**
     * @return array{critical: int, warning: int, info: int, acknowledged: int}
     */
    public function all(): array
    {
        return $this->counts ??= $this->alerts->openCounts();
    }

    public function reset(): void
    {
        $this->counts = null;
    }
}

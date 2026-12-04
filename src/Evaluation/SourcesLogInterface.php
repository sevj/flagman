<?php

declare(strict_types=1);

namespace Flagman\Evaluation;

/**
 * What the last evaluation read from the signal sources, kept for the health check: reading every product's
 * signals again each time a page shows the check costs more queries than the rest of the page.
 *
 * @internal
 */
interface SourcesLogInterface
{
    /**
     * @param list<string> $failed the sources that could not be read, by short name
     */
    public function recordSources(int $states, array $failed): void;

    /**
     * @return array{states: int, failed: list<string>}|null null before the first evaluation
     */
    public function lastSources(): ?array;
}

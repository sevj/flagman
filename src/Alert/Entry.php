<?php

declare(strict_types=1);

namespace Flagman\Alert;

/**
 * A line of the timeline of an alert: a signal it received, or what happened to it.
 */
final readonly class Entry
{
    /**
     * @param string|null $subject what the signal was about, when it differs from the alert (grouped alerts)
     */
    public function __construct(
        public int $alertId,
        public EntryKind $kind,
        public \DateTimeImmutable $at,
        public string $message,
        public ?string $actor = null,
        public ?string $subject = null,
    ) {
    }
}

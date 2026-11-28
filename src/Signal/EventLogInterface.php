<?php

declare(strict_types=1);

namespace Flagman\Signal;

use Switchyard\Contracts\Signal\SignalEvent;

interface EventLogInterface
{
    public function recordEvent(SignalEvent $event): void;

    /**
     * @return list<SignalEvent> oldest first
     */
    public function eventsSince(string $type, \DateTimeImmutable $since): array;

    public function pruneEvents(\DateTimeImmutable $before): int;
}

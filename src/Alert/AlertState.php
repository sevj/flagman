<?php

declare(strict_types=1);

namespace Flagman\Alert;

enum AlertState: string
{
    case Open = 'open';
    case Acknowledged = 'acknowledged';
    case Resolved = 'resolved';

    public function isOpen(): bool
    {
        return self::Resolved !== $this;
    }
}

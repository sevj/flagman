<?php

declare(strict_types=1);

namespace Flagman\Alert;

enum EntryKind: string
{
    case Signal = 'signal';
    case Opened = 'opened';
    case Acknowledged = 'acknowledged';
    case Resolved = 'resolved';
}

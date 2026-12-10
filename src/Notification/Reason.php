<?php

declare(strict_types=1);

namespace Flagman\Notification;

enum Reason: string
{
    case Opened = 'opened';
    case Resolved = 'resolved';
    case Test = 'test';
    case Digest = 'digest';
}

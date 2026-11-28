<?php

declare(strict_types=1);

namespace Flagman\Notification;

enum DeliveryStatus: string
{
    case Sent = 'sent';
    case Failed = 'failed';
    case SkippedPreferences = 'skipped_preferences';
    case HeldBySilence = 'held_by_silence';
}

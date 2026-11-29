<?php

declare(strict_types=1);

namespace Flagman\Notification;

enum DeliveryStatus: string
{
    case Sent = 'sent';
    case Failed = 'failed';
    /** The last try failed and another one is planned at the delivery's retryAt. */
    case Retrying = 'retrying';
    case SkippedPreferences = 'skipped_preferences';
    case HeldBySilence = 'held_by_silence';
}

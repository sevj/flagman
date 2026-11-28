<?php

declare(strict_types=1);

namespace Flagman\Notification;

/**
 * One message for one recipient: sent, failed, or not sent and why.
 */
final readonly class Delivery
{
    /**
     * @param string $channel   "email" or the name of a configured channel
     * @param string $recipient an email address, or the channel name again for a channel
     */
    public function __construct(
        public ?int $alertId,
        public \DateTimeImmutable $at,
        public Reason $reason,
        public string $channel,
        public string $recipient,
        public DeliveryStatus $status,
        public int $attempts = 0,
        public ?string $error = null,
    ) {
    }
}

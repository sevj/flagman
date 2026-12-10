<?php

declare(strict_types=1);

namespace Flagman\Notification;

/**
 * One message for one recipient: sent, failed, waiting for another try, or not sent and why.
 */
final readonly class Delivery
{
    /**
     * @param string                  $channel   "email" or the name of a configured channel
     * @param string                  $recipient an email address, or the channel name again for a channel
     * @param \DateTimeImmutable|null $retryAt   when the next try is due, while the status is Retrying
     * @param int|null                $digestId  the digest sent; then $at is its due time, the end of the period it covers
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
        public ?\DateTimeImmutable $retryAt = null,
        public ?int $id = null,
        public ?int $digestId = null,
    ) {
    }

    /**
     * The same delivery after another try.
     */
    public function after(DeliveryStatus $status, ?string $error, ?\DateTimeImmutable $retryAt = null): self
    {
        return new self($this->alertId, $this->at, $this->reason, $this->channel, $this->recipient, $status, $this->attempts + 1, $error, $retryAt, $this->id, $this->digestId);
    }
}

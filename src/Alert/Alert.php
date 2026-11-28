<?php

declare(strict_types=1);

namespace Flagman\Alert;

use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;

/**
 * One problem: an alert key of a rule ("rule 4, workflow orders_sync") from the moment its condition was met
 * until it resolved. Further signals for the same key are occurrences of this alert, not new alerts.
 */
final readonly class Alert
{
    /**
     * @param array<string, string|int|float|bool> $attributes of the last signal
     */
    public function __construct(
        public ?int $id,
        public int $ruleId,
        public string $key,
        public string $alertType,
        public SignalKind $kind,
        public string $product,
        public string $subject,
        public Severity $severity,
        public AlertState $state,
        public int $count,
        public string $lastMessage,
        public \DateTimeImmutable $firstSeenAt,
        public \DateTimeImmutable $lastSeenAt,
        public \DateTimeImmutable $openedAt,
        public array $attributes = [],
        public ?float $value = null,
        public ?\DateTimeImmutable $acknowledgedAt = null,
        public ?string $acknowledgedBy = null,
        public ?string $acknowledgeNote = null,
        public ?\DateTimeImmutable $resolvedAt = null,
        public ?string $resolvedBy = null,
    ) {
    }

    /**
     * @param array<string, string|int|float|bool> $attributes
     */
    public function seen(\DateTimeImmutable $at, string $message, array $attributes, ?float $value, int $more = 1): self
    {
        return new self($this->id, $this->ruleId, $this->key, $this->alertType, $this->kind, $this->product, $this->subject, $this->severity, $this->state, $this->count + $more, $message, $this->firstSeenAt, max($at, $this->lastSeenAt), $this->openedAt, $attributes, $value, $this->acknowledgedAt, $this->acknowledgedBy, $this->acknowledgeNote, $this->resolvedAt, $this->resolvedBy);
    }

    public function acknowledge(\DateTimeImmutable $at, string $by, ?string $note): self
    {
        if (AlertState::Open !== $this->state) {
            return $this;
        }

        return new self($this->id, $this->ruleId, $this->key, $this->alertType, $this->kind, $this->product, $this->subject, $this->severity, AlertState::Acknowledged, $this->count, $this->lastMessage, $this->firstSeenAt, $this->lastSeenAt, $this->openedAt, $this->attributes, $this->value, $at, $by, $note, null, null);
    }

    /**
     * @param string|null $by who resolved it by hand; null when it resolved itself
     */
    public function resolve(\DateTimeImmutable $at, ?string $by): self
    {
        if (!$this->state->isOpen()) {
            return $this;
        }

        return new self($this->id, $this->ruleId, $this->key, $this->alertType, $this->kind, $this->product, $this->subject, $this->severity, AlertState::Resolved, $this->count, $this->lastMessage, $this->firstSeenAt, $this->lastSeenAt, $this->openedAt, $this->attributes, $this->value, $this->acknowledgedAt, $this->acknowledgedBy, $this->acknowledgeNote, $at, $by);
    }

    public function withId(int $id): self
    {
        return new self($id, $this->ruleId, $this->key, $this->alertType, $this->kind, $this->product, $this->subject, $this->severity, $this->state, $this->count, $this->lastMessage, $this->firstSeenAt, $this->lastSeenAt, $this->openedAt, $this->attributes, $this->value, $this->acknowledgedAt, $this->acknowledgedBy, $this->acknowledgeNote, $this->resolvedAt, $this->resolvedBy);
    }

    /**
     * @return int seconds between opening and resolution (or now)
     */
    public function openFor(\DateTimeImmutable $now): int
    {
        return ($this->resolvedAt ?? $now)->getTimestamp() - $this->openedAt->getTimestamp();
    }
}

<?php

declare(strict_types=1);

namespace Flagman\Alert;

/**
 * Holds back the notifications of alerts until a time. Silenced alerts still open and resolve.
 */
final readonly class Silence
{
    /**
     * @param string|null $target the rule id for a rule silence, the alert key for an alert silence
     */
    public function __construct(
        public ?int $id,
        public SilenceScope $scope,
        public ?string $target,
        public \DateTimeImmutable $startsAt,
        public \DateTimeImmutable $endsAt,
        public string $reason,
        public string $createdBy,
        public ?\DateTimeImmutable $endedAt = null,
    ) {
        if (SilenceScope::Everything !== $scope && (null === $target || '' === $target)) {
            throw new \InvalidArgumentException('A silence of a rule or an alert names it.');
        }
        if ('' === trim($reason)) {
            throw new \InvalidArgumentException('A silence needs a reason.');
        }
        if ($endsAt <= $startsAt) {
            throw new \InvalidArgumentException('A silence ends after it starts.');
        }
    }

    public function activeAt(\DateTimeImmutable $at): bool
    {
        return $at >= $this->startsAt && $at < ($this->endedAt ?? $this->endsAt);
    }

    public function covers(Alert $alert, \DateTimeImmutable $at): bool
    {
        if (!$this->activeAt($at)) {
            return false;
        }

        return match ($this->scope) {
            SilenceScope::Everything => true,
            SilenceScope::Rule => (string) $alert->ruleId === $this->target,
            SilenceScope::Alert => $alert->key === $this->target,
        };
    }

    public function end(\DateTimeImmutable $at): self
    {
        return new self($this->id, $this->scope, $this->target, $this->startsAt, $this->endsAt, $this->reason, $this->createdBy, $at);
    }

    public function withId(int $id): self
    {
        return new self($id, $this->scope, $this->target, $this->startsAt, $this->endsAt, $this->reason, $this->createdBy, $this->endedAt);
    }
}

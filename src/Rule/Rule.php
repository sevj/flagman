<?php

declare(strict_types=1);

namespace Flagman\Rule;

use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\Severity;

final readonly class Rule
{
    /**
     * @param array<string, list<string>> $filters   attribute => accepted values; an attribute missing or empty accepts any value
     * @param int                         $count     events: how many within the window open an alert
     * @param int                         $window    events: seconds counted, and the quiet period after which the alert resolves itself
     * @param int                         $duration  states: seconds the state must last before an alert opens
     * @param float|null                  $threshold states with a measure: the value compared with the measure
     */
    public function __construct(
        public ?int $id,
        public string $name,
        public string $alertType,
        public Severity $severity,
        public Recipients $recipients,
        public array $filters = [],
        public int $count = 1,
        public int $window = 3600,
        public int $duration = 0,
        public ?float $threshold = null,
        public Grouping $grouping = Grouping::Subject,
        public bool $notifyResolved = true,
        public bool $enabled = true,
        public ?string $createdBy = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $updatedAt = null,
    ) {
        if ('' === trim($name)) {
            throw new \InvalidArgumentException('A rule needs a name.');
        }
        if ($count < 1) {
            throw new \InvalidArgumentException('A rule counts at least one event.');
        }
        if ($window < 60) {
            throw new \InvalidArgumentException('The window of a rule is at least a minute.');
        }
        if ($duration < 0) {
            throw new \InvalidArgumentException('The duration of a rule cannot be negative.');
        }
    }

    /**
     * @param array<string, string|int|float|bool> $attributes
     */
    public function accepts(string $type, array $attributes): bool
    {
        if ($type !== $this->alertType) {
            return false;
        }

        foreach ($this->filters as $attribute => $values) {
            if ([] === $values) {
                continue;
            }
            if (!\array_key_exists($attribute, $attributes) || !\in_array(self::text($attributes[$attribute]), $values, true)) {
                return false;
            }
        }

        return true;
    }

    public function alertKey(ObjectReference $subject): string
    {
        return $this->id.'|'.(Grouping::Rule === $this->grouping ? '*' : (string) $subject);
    }

    public function withId(int $id, \DateTimeImmutable $now): self
    {
        return new self($id, $this->name, $this->alertType, $this->severity, $this->recipients, $this->filters, $this->count, $this->window, $this->duration, $this->threshold, $this->grouping, $this->notifyResolved, $this->enabled, $this->createdBy, $this->createdAt ?? $now, $now);
    }

    public function withEnabled(bool $enabled): self
    {
        return new self($this->id, $this->name, $this->alertType, $this->severity, $this->recipients, $this->filters, $this->count, $this->window, $this->duration, $this->threshold, $this->grouping, $this->notifyResolved, $enabled, $this->createdBy, $this->createdAt, $this->updatedAt);
    }

    public static function text(string|int|float|bool $value): string
    {
        return match (true) {
            true === $value => 'true',
            false === $value => 'false',
            default => (string) $value,
        };
    }
}

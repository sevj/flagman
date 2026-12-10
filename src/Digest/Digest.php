<?php

declare(strict_types=1);

namespace Flagman\Digest;

use Flagman\Rule\Recipients;
use Switchyard\Contracts\Digest\DigestPeriod;

/**
 * A recurring email that sums up a period across the installed products. It is due at $time (on $weekday for a
 * weekly one) in $timezone, and covers the period since the previous due time.
 */
final readonly class Digest
{
    /**
     * @param int                     $weekday   1 (Monday) to 7 (Sunday), for a weekly digest
     * @param string                  $time      "HH:MM", in $timezone
     * @param list<string>            $sections  section type ids, in the order they are shown
     * @param \DateTimeImmutable|null $lastDueAt the last due time handled: sent, or passed while the digest was new
     */
    public function __construct(
        public ?int $id,
        public string $name,
        public Frequency $frequency,
        public string $time,
        public string $timezone,
        public array $sections,
        public Recipients $recipients,
        public int $weekday = 1,
        public bool $sendWhenEmpty = false,
        public bool $enabled = true,
        public ?\DateTimeImmutable $lastDueAt = null,
        public ?string $createdBy = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $updatedAt = null,
    ) {
        if ('' === trim($name)) {
            throw new \InvalidArgumentException('A digest needs a name.');
        }
        if (1 !== preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw new \InvalidArgumentException('The time of a digest is written HH:MM.');
        }
        if ($weekday < 1 || $weekday > 7) {
            throw new \InvalidArgumentException('The day of a weekly digest is 1 (Monday) to 7 (Sunday).');
        }
        try {
            new \DateTimeZone($timezone);
        } catch (\Exception) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a timezone.', $timezone));
        }
        if ([] === $sections) {
            throw new \InvalidArgumentException('A digest shows at least one section.');
        }
        if ($recipients->isEmpty()) {
            throw new \InvalidArgumentException('A digest needs at least one recipient.');
        }
    }

    /**
     * The latest due time at or before $now, in UTC.
     */
    public function latestDueAt(\DateTimeImmutable $now): \DateTimeImmutable
    {
        $zone = new \DateTimeZone($this->timezone);
        [$hour, $minute] = array_map('intval', explode(':', $this->time));
        $local = $now->setTimezone($zone);
        $due = $local->setTime($hour, $minute);
        if (Frequency::Weekly === $this->frequency) {
            $due = $due->modify(\sprintf('-%d days', ((int) $local->format('N') - $this->weekday + 7) % 7))->setTime($hour, $minute);
        }
        if ($due > $local) {
            $due = $due->modify('-'.$this->frequency->interval())->setTime($hour, $minute);
        }

        return $due->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * The next due time after $now, in UTC.
     */
    public function nextDueAt(\DateTimeImmutable $now): \DateTimeImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $this->time));

        return $this->latestDueAt($now)->setTimezone(new \DateTimeZone($this->timezone))
            ->modify('+'.$this->frequency->interval())->setTime($hour, $minute)
            ->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * Whether a due time passed since the last one handled.
     */
    public function isDue(\DateTimeImmutable $now): bool
    {
        return $this->enabled && (null === $this->lastDueAt || $this->latestDueAt($now) > $this->lastDueAt);
    }

    /**
     * The period the digest due at $dueAt covers: one day or one week of the digest's timezone before it.
     */
    public function periodEnding(\DateTimeImmutable $dueAt): DigestPeriod
    {
        $local = $dueAt->setTimezone(new \DateTimeZone($this->timezone));
        // Back to the same local time, so a day that changes the clock still starts at the digest's time.
        $from = $local->modify('-'.$this->frequency->interval())->setTime((int) $local->format('H'), (int) $local->format('i'));

        return new DigestPeriod($from->setTimezone(new \DateTimeZone('UTC')), $dueAt->setTimezone(new \DateTimeZone('UTC')), $this->timezone);
    }

    public function withId(int $id, \DateTimeImmutable $now): self
    {
        return new self($id, $this->name, $this->frequency, $this->time, $this->timezone, $this->sections, $this->recipients, $this->weekday, $this->sendWhenEmpty, $this->enabled, $this->lastDueAt, $this->createdBy, $this->createdAt ?? $now, $now);
    }

    public function withEnabled(bool $enabled): self
    {
        return new self($this->id, $this->name, $this->frequency, $this->time, $this->timezone, $this->sections, $this->recipients, $this->weekday, $this->sendWhenEmpty, $enabled, $this->lastDueAt, $this->createdBy, $this->createdAt, $this->updatedAt);
    }

    public function withLastDueAt(\DateTimeImmutable $dueAt): self
    {
        return new self($this->id, $this->name, $this->frequency, $this->time, $this->timezone, $this->sections, $this->recipients, $this->weekday, $this->sendWhenEmpty, $this->enabled, $dueAt, $this->createdBy, $this->createdAt, $this->updatedAt);
    }
}

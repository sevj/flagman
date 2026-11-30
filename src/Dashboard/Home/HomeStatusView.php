<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Home;

use Flagman\Alert\Alert;
use Flagman\Rule\Rule;

/**
 * What Flagman's home page says, in one sentence: alerts are open with nobody on them, or there is nothing to
 * report. An open alert wins over the calm.
 *
 * @internal
 */
final readonly class HomeStatusView
{
    public const string FAILING = 'failing';
    public const string CALM = 'calm';
    public const string EMPTY = 'empty';

    /**
     * @param list<HomeProblemView> $problems
     */
    private function __construct(
        private string $state,
        private array $problems,
        private bool $handled,
        private ?Alert $lastResolved,
        private ?Rule $lastRule,
    ) {
    }

    /**
     * @param list<HomeProblemView> $problems     in any order: they are sorted here, oldest first
     * @param bool                  $handled      whether alerts are open that someone took or silenced
     * @param ?Alert                $lastResolved the alert resolved last, for the calm sentence
     * @param ?Rule                 $lastRule     its rule, when it still exists
     * @param bool                  $rules        whether any rule is declared
     */
    public static function of(array $problems, bool $handled, ?Alert $lastResolved, ?Rule $lastRule, bool $rules): self
    {
        usort($problems, static fn (HomeProblemView $a, HomeProblemView $b): int => $a->at() <=> $b->at());

        $state = match (true) {
            [] !== $problems => self::FAILING,
            !$rules => self::EMPTY,
            default => self::CALM,
        };

        return new self($state, $problems, $handled, $lastResolved, $lastRule);
    }

    public function state(): string
    {
        return $this->state;
    }

    /**
     * @return list<HomeProblemView>
     */
    public function problems(): array
    {
        return $this->problems;
    }

    /** When the first problem began. */
    public function failingSince(): ?\DateTimeImmutable
    {
        return ($this->problems[0] ?? null)?->at();
    }

    /** The screen the one button leads to: the one that lists the oldest problem. */
    public function screen(): ?string
    {
        return ($this->problems[0] ?? null)?->screen();
    }

    /** Whether alerts are still open, all taken by someone or silenced. */
    public function handled(): bool
    {
        return $this->handled;
    }

    public function lastResolved(): ?Alert
    {
        return $this->lastResolved;
    }

    /** The name the calm sentence gives the last alert: its rule's, else its type. */
    public function lastLabel(): ?string
    {
        return null === $this->lastResolved ? null : ($this->lastRule->name ?? $this->lastResolved->alertType);
    }
}

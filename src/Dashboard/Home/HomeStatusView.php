<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Home;

use Switchyard\Ui\Chart\DayPulse;

/**
 * Flagman's day, as its home page tells it: a verdict (alerts are open with nobody on them, there is nothing to
 * report, or no rule watches anything), the alerts opened today hour by hour, what needs someone and what goes on.
 *
 * @internal
 */
final readonly class HomeStatusView
{
    public const string FAILING = 'failing';
    public const string CALM = 'calm';
    public const string EMPTY = 'empty';

    /** The lines a list shows before its link to the full screen. */
    public const int LINES = 5;

    private const array SEVERITY_ORDER = ['bad' => 0, 'warning' => 1, 'info' => 2];

    /**
     * @param list<HomeProblemView> $problems
     * @param list<HomeRowView>     $rows
     */
    private function __construct(
        private string $state,
        private array $problems,
        private DayPulse $pulse,
        private int $handled,
        private array $rows,
    ) {
    }

    /**
     * @param list<HomeProblemView> $problems in any order: sorted here, the gravest first, then the oldest
     * @param int                   $handled  how many alerts are open that someone took or silenced
     * @param list<HomeRowView>     $silences the silences going on
     * @param list<HomeRowView>     $events   the latest event of each alert, in any order
     * @param bool                  $rules    whether any rule is declared
     */
    public static function of(array $problems, DayPulse $pulse, int $handled, array $silences, array $events, bool $rules): self
    {
        usort($problems, static fn (HomeProblemView $a, HomeProblemView $b): int => [self::SEVERITY_ORDER[$a->tone()] ?? 3, $a->at()] <=> [self::SEVERITY_ORDER[$b->tone()] ?? 3, $b->at()]);
        usort($events, static fn (HomeRowView $a, HomeRowView $b): int => $b->at() <=> $a->at());

        $state = match (true) {
            [] !== $problems => self::FAILING,
            !$rules => self::EMPTY,
            default => self::CALM,
        };

        return new self($state, $problems, $pulse, $handled, \array_slice([...$silences, ...$events], 0, self::LINES));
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

    /**
     * The problems the page lists: the gravest first, then the oldest.
     *
     * @return list<HomeProblemView>
     */
    public function shownProblems(): array
    {
        return \array_slice($this->problems, 0, self::LINES);
    }

    /** The verdict's tone: bad when a critical alert or check is open, else warning. */
    public function tone(): string
    {
        return 'bad' === ($this->problems[0] ?? null)?->tone() ? 'bad' : 'warning';
    }

    /** When the oldest problem began. */
    public function since(): ?\DateTimeImmutable
    {
        $since = null;
        foreach ($this->problems as $problem) {
            $since = null === $since ? $problem->at() : min($since, $problem->at());
        }

        return $since;
    }

    public function pulse(): DayPulse
    {
        return $this->pulse;
    }

    /** How many alerts are open that someone took or silenced. */
    public function handled(): int
    {
        return $this->handled;
    }

    /**
     * @return list<HomeRowView>
     */
    public function rows(): array
    {
        return $this->rows;
    }
}

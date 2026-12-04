<?php

declare(strict_types=1);

namespace Flagman\Evaluation;

use Flagman\Alert\Alert;
use Flagman\Alert\AlertState;
use Flagman\Alert\AlertStoreInterface;
use Flagman\Alert\Entry;
use Flagman\Alert\EntryKind;
use Flagman\Notification\Notifications;
use Flagman\Notification\Reason;
use Flagman\Rule\Condition;
use Flagman\Rule\Rule;
use Flagman\Rule\RuleStoreInterface;
use Flagman\Signal\AlertTypeCatalog;
use Flagman\Signal\EventLogInterface;
use Flagman\Signal\StateCollector;
use Psr\Clock\ClockInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\SignalEvent;
use Switchyard\Contracts\Signal\SignalKind;
use Switchyard\Contracts\Signal\SignalState;

/**
 * Turns signals into alerts. Events are evaluated as they come; states, windows and automatic resolution on
 * the tick, about once a minute.
 */
final readonly class Evaluator
{
    public function __construct(
        private RuleStoreInterface $rules,
        private AlertStoreInterface $alerts,
        private EventLogInterface $events,
        private PendingStateStoreInterface $pending,
        private AlertTypeCatalog $catalog,
        private StateCollector $states,
        private Notifications $notifications,
        private TickLogInterface $ticks,
        private ClockInterface $clock,
    ) {
    }

    public function onEvent(SignalEvent $event): void
    {
        $now = $this->clock->now();
        $at = $event->occurredAt ?? $now;
        if (null === $event->occurredAt) {
            $event = new SignalEvent($event->type, $event->subject, $event->message, $event->attributes, $at);
        }
        $this->events->recordEvent($event);

        foreach ($this->rules->enabledRulesFor($event->type) as $rule) {
            if (null === $rule->id || !$rule->accepts($event->type, $event->attributes)) {
                continue;
            }

            $key = $rule->alertKey($event->subject);
            $open = $this->alerts->openByKey($key);
            if (null !== $open) {
                $this->seen($open, $event, $at);
                continue;
            }

            $matching = array_values(array_filter(
                $this->events->eventsSince($event->type, $at->modify(\sprintf('-%d seconds', $rule->window))),
                static fn (SignalEvent $logged): bool => $rule->accepts($logged->type, $logged->attributes) && $rule->alertKey($logged->subject) === $key,
            ));
            if (\count($matching) < $rule->count) {
                continue;
            }

            $first = $matching[0]->occurredAt ?? $at;
            $alert = $this->open($rule, $key, SignalKind::Event, $event->subject, $event->message, $event->attributes, null, $first, $at, \count($matching), $now);
            if (null === $alert) {
                $existing = $this->alerts->openByKey($key);
                if (null !== $existing) {
                    $this->seen($existing, $event, $at);
                }
                continue;
            }

            foreach ($matching as $logged) {
                $this->entry($alert, EntryKind::Signal, $logged->occurredAt ?? $at, $logged->message, null, $logged->subject);
            }
            $this->notifications->notify($alert, $rule, Reason::Opened, $now);
        }
    }

    public function tick(): void
    {
        $now = $this->clock->now();
        $collection = $this->states->collect();
        $longestWindow = 3600;

        $rules = [];
        foreach ($this->rules->enabledRules() as $rule) {
            if (null === $rule->id) {
                continue;
            }
            $rules[$rule->id] = $rule;
            $longestWindow = max($longestWindow, $rule->window);

            $type = $this->catalog->get($rule->alertType);
            if (null === $type || SignalKind::State !== $type->kind) {
                continue;
            }

            $bad = [];
            foreach ($collection->ofType($rule->alertType) as $state) {
                if ($rule->accepts($state->type, $state->attributes) && Condition::stateIsBad($rule, $state, $type->measure)) {
                    $bad[$rule->alertKey($state->subject)] ??= $state;
                }
            }

            $pending = $this->pending->pendingOf($rule->id);
            foreach ($bad as $key => $state) {
                $this->badState($rule, $key, $state, $pending[$key] ?? null, $now);
            }

            if (!$collection->complete()) {
                continue;
            }
            foreach (array_diff_key($pending, $bad) as $key => $gone) {
                $this->pending->forgetPending($key);
            }
            foreach ($this->alerts->openAlerts() as $alert) {
                if ($alert->ruleId === $rule->id && !isset($bad[$alert->key])) {
                    $this->resolve($alert, $rule, $now);
                }
            }
        }

        foreach ($this->alerts->openAlerts() as $alert) {
            $rule = $rules[$alert->ruleId] ?? null;
            if (null === $rule) {
                $this->resolve($alert, null, $now);
                continue;
            }
            if (SignalKind::Event === $alert->kind && $alert->lastSeenAt->modify(\sprintf('+%d seconds', $rule->window)) <= $now) {
                $this->resolve($alert, $rule, $now);
            }
        }

        $this->events->pruneEvents($now->modify(\sprintf('-%d seconds', $longestWindow + 3600)));
        if ($this->ticks instanceof SourcesLogInterface) {
            $this->ticks->recordSources(\count($collection->states), $collection->failedNames());
        }
        $this->ticks->beat($now);
    }

    public function acknowledge(Alert $alert, string $by, ?string $note): Alert
    {
        if (AlertState::Open !== $alert->state || null === $alert->id) {
            return $alert;
        }

        $now = $this->clock->now();
        $alert = $alert->acknowledge($now, $by, '' === trim((string) $note) ? null : trim((string) $note));
        $this->alerts->updateAlert($alert);
        $this->entry($alert, EntryKind::Acknowledged, $now, (string) $alert->acknowledgeNote, $by);

        return $alert;
    }

    public function resolveByHand(Alert $alert, string $by): Alert
    {
        if (!$alert->state->isOpen()) {
            return $alert;
        }

        $now = $this->clock->now();
        $resolved = $alert->resolve($now, $by);
        $this->alerts->updateAlert($resolved);
        $this->entry($resolved, EntryKind::Resolved, $now, '', $by);
        $rule = $this->rules->rule($alert->ruleId);
        if (null !== $rule) {
            $this->notifications->notify($resolved, $rule, Reason::Resolved, $now);
        }
        $this->pending->forgetPending($alert->key);

        return $resolved;
    }

    private function badState(Rule $rule, string $key, SignalState $state, ?PendingState $pending, \DateTimeImmutable $now): void
    {
        $open = $this->alerts->openByKey($key);
        if (null !== $open) {
            $this->alerts->updateAlert($open->seen($now, $state->message, $state->attributes, $state->value, 0));

            return;
        }

        \assert(null !== $rule->id);
        $since = $pending->since ?? min($state->since ?? $now, $now);
        if ($since->modify(\sprintf('+%d seconds', $rule->duration)) > $now) {
            $this->pending->keepPending(new PendingState($key, $rule->id, $since, $now));

            return;
        }

        $alert = $this->open($rule, $key, SignalKind::State, $state->subject, $state->message, $state->attributes, $state->value, $since, $now, 1, $now);
        $this->pending->forgetPending($key);
        if (null === $alert) {
            return;
        }

        $this->entry($alert, EntryKind::Signal, $now, $state->message, null, $state->subject);
        $this->notifications->notify($alert, $rule, Reason::Opened, $now);
    }

    /**
     * @param array<string, string|int|float|bool> $attributes
     */
    private function open(Rule $rule, string $key, SignalKind $kind, ObjectReference $subject, string $message, array $attributes, ?float $value, \DateTimeImmutable $first, \DateTimeImmutable $last, int $count, \DateTimeImmutable $now): ?Alert
    {
        \assert(null !== $rule->id);
        $alert = $this->alerts->insertAlert(new Alert(
            null,
            $rule->id,
            $key,
            $rule->alertType,
            $kind,
            self::product($rule->alertType, $attributes),
            (string) $subject,
            $rule->severity,
            AlertState::Open,
            $count,
            $message,
            $first,
            $last,
            $now,
            $attributes,
            $value,
        ));
        if (null !== $alert) {
            $this->entry($alert, EntryKind::Opened, $now, '');
        }

        return $alert;
    }

    private function seen(Alert $alert, SignalEvent $event, \DateTimeImmutable $at): void
    {
        $this->alerts->updateAlert($alert->seen($at, $event->message, $event->attributes, null));
        $this->entry($alert, EntryKind::Signal, $at, $event->message, null, $event->subject);
    }

    private function resolve(Alert $alert, ?Rule $rule, \DateTimeImmutable $now): void
    {
        $resolved = $alert->resolve($now, null);
        $this->alerts->updateAlert($resolved);
        $this->entry($resolved, EntryKind::Resolved, $now, null === $rule ? 'rule removed or disabled' : '');
        if (null !== $rule) {
            $this->notifications->notify($resolved, $rule, Reason::Resolved, $now);
        }
    }

    private function entry(Alert $alert, EntryKind $kind, \DateTimeImmutable $at, string $message, ?string $actor = null, ?ObjectReference $subject = null): void
    {
        if (null === $alert->id) {
            return;
        }

        $this->alerts->addEntry(new Entry($alert->id, $kind, $at, $message, $actor, null === $subject || (string) $subject === $alert->subject ? null : (string) $subject));
    }

    /**
     * @param array<string, string|int|float|bool> $attributes
     */
    private static function product(string $alertType, array $attributes): string
    {
        $product = explode('.', $alertType, 2)[0];
        if ('switchyard' === $product && \is_string($attributes['product'] ?? null)) {
            return $attributes['product'];
        }

        return $product;
    }
}

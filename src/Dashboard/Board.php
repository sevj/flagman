<?php

declare(strict_types=1);

namespace Flagman\Dashboard;

use Flagman\Alert\Alert;
use Flagman\Alert\AlertBatchInterface;
use Flagman\Alert\AlertFilter;
use Flagman\Alert\AlertStoreInterface;
use Flagman\Alert\Silence;
use Flagman\Alert\Silences;
use Flagman\Alert\SilenceScope;
use Flagman\Alert\SilenceStoreInterface;
use Flagman\Notification\Channels;
use Flagman\Notification\DeliveryLogInterface;
use Flagman\Notification\DeliveryStatus;
use Flagman\Rule\Rule;
use Flagman\Rule\RuleStoreInterface;
use Flagman\Signal\AlertTypeCatalog;
use Psr\Clock\ClockInterface;
use Switchyard\Contracts\Signal\AlertType;

/**
 * What the screens show, read from the stores.
 *
 * @internal
 */
final readonly class Board
{
    public function __construct(
        private AlertStoreInterface $alerts,
        private RuleStoreInterface $rules,
        private SilenceStoreInterface $silenceStore,
        private Silences $silences,
        private DeliveryLogInterface $deliveries,
        private AlertTypeCatalog $catalog,
        private Channels $channels,
        private ClockInterface $clock,
    ) {
    }

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now();
    }

    /**
     * @return list<array{alert: Alert, rule: ?Rule, silenced: bool}>
     */
    public function alerts(AlertFilter $filter): array
    {
        $rules = $this->rulesById();
        $alerts = $this->alerts->searchAlerts($filter);
        $silenced = $this->silences->coveringEach(array_filter($alerts, static fn (Alert $alert): bool => $alert->state->isOpen()), $this->now());

        return array_map(static fn (int $i, Alert $alert): array => [
            'alert' => $alert,
            'rule' => $rules[$alert->ruleId] ?? null,
            'silenced' => isset($silenced[$i]),
        ], array_keys($alerts), $alerts);
    }

    /**
     * @return array{open: int, critical: int, warning: int, info: int, acknowledged: int, sent: int, failed: int}
     */
    public function figures(): array
    {
        $counts = $this->alerts->openCounts();
        $since = $this->now()->modify('-24 hours');

        return [
            'open' => $counts['critical'] + $counts['warning'] + $counts['info'],
            'critical' => $counts['critical'],
            'warning' => $counts['warning'],
            'info' => $counts['info'],
            'acknowledged' => $counts['acknowledged'],
            'sent' => $this->deliveries->countDeliveriesSince($since),
            'failed' => $this->deliveries->countDeliveriesSince($since, DeliveryStatus::Failed),
        ];
    }

    /**
     * @phpstan-impure
     *
     * @return array{alert: Alert, rule: ?Rule, type: ?AlertType, silence: ?Silence, entries: list<\Flagman\Alert\Entry>, deliveries: list<\Flagman\Notification\Delivery>}|null
     */
    public function alert(int $id): ?array
    {
        $alert = $this->alerts->alert($id);
        if (null === $alert || null === $alert->id) {
            return null;
        }

        return [
            'alert' => $alert,
            'rule' => $this->rules->rule($alert->ruleId),
            'type' => $this->catalog->get($alert->alertType),
            'silence' => $alert->state->isOpen() ? $this->silences->covering($alert, $this->now()) : null,
            'entries' => $this->alerts->entries($alert->id),
            'deliveries' => $this->deliveries->deliveriesForAlert($alert->id),
        ];
    }

    /**
     * @return list<array{rule: Rule, type: ?AlertType, last: ?Alert}>
     */
    public function rules(): array
    {
        $rules = $this->rules->allRules();
        $batch = $this->alerts instanceof AlertBatchInterface ? $this->alerts : null;
        $last = $batch?->lastOfRules(array_values(array_filter(array_map(static fn (Rule $rule): ?int => $rule->id, $rules), is_int(...)))) ?? [];

        return array_map(fn (Rule $rule): array => [
            'rule' => $rule,
            'type' => $this->catalog->get($rule->alertType),
            'last' => match (true) {
                null === $rule->id => null,
                null === $batch => $this->alerts->lastOfRule($rule->id),
                default => $last[$rule->id] ?? null,
            },
        ], $rules);
    }

    /**
     * @return list<AlertType> the alert types no rule uses yet, as suggestions
     */
    public function suggestions(): array
    {
        $used = array_map(static fn (Rule $rule): string => $rule->alertType, $this->rules->allRules());

        return array_values(array_filter($this->catalog->all(), static fn (AlertType $type): bool => !\in_array($type->id, $used, true)));
    }

    /**
     * @return array{active: list<array{silence: Silence, label: string}>, past: list<array{silence: Silence, label: string}>}
     */
    public function silences(): array
    {
        $now = $this->now();
        $label = fn (Silence $silence): array => ['silence' => $silence, 'label' => $this->target($silence)];

        return [
            'active' => array_map($label, $this->silenceStore->activeSilences($now)),
            'past' => array_map($label, $this->silenceStore->pastSilences($now->modify('-30 days'), $now)),
        ];
    }

    /**
     * @return list<array{name: string, transport: string, rules: int, last: list<\Flagman\Notification\Delivery>}>
     */
    public function channels(): array
    {
        $rules = $this->rules->allRules();
        $rows = [];
        foreach ([Channels::EMAIL, ...$this->channels->names()] as $name) {
            $rows[] = [
                'name' => $name,
                'transport' => Channels::EMAIL === $name ? 'mailer' : $this->channels->transport($name),
                'rules' => \count(array_filter($rules, static fn (Rule $rule): bool => Channels::EMAIL === $name
                    ? [] !== $rule->recipients->users || [] !== $rule->recipients->roles || [] !== $rule->recipients->emails
                    : \in_array($name, $rule->recipients->channels, true))),
                'last' => $this->deliveries->lastOnChannel($name, 3),
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, Rule>
     */
    public function rulesById(): array
    {
        $rules = [];
        foreach ($this->rules->allRules() as $rule) {
            if (null !== $rule->id) {
                $rules[$rule->id] = $rule;
            }
        }

        return $rules;
    }

    /**
     * The silences going on, with what each silences.
     *
     * @return list<array{silence: Silence, label: string}>
     */
    public function activeSilences(): array
    {
        return array_map(fn (Silence $silence): array => ['silence' => $silence, 'label' => $this->target($silence)], $this->silenceStore->activeSilences($this->now()));
    }

    /**
     * The alerts opened from $from to $to, by hour in UTC, with how many are critical. A store that cannot count
     * them in one query gives the openings without their severity: none is told critical.
     *
     * @return array<string, array{0: int, 1: int}> [count, critical] by hour, "Y-m-d H" in UTC
     */
    public function openedByHour(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        if ($this->alerts instanceof AlertBatchInterface) {
            return $this->alerts->openedByHour($from, $to);
        }
        $byHour = [];
        foreach ($this->alerts->openingsSince($from) as $opening) {
            if ($opening['at'] < $to) {
                $hour = $opening['at']->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H');
                $byHour[$hour] = [($byHour[$hour][0] ?? 0) + 1, 0];
            }
        }

        return $byHour;
    }

    /**
     * @return list<array{alert: Alert, rule: ?Rule}> the alerts resolved last, the latest first
     */
    public function lastResolved(int $limit): array
    {
        if ($this->alerts instanceof AlertBatchInterface) {
            $alerts = $this->alerts->lastResolved($limit);
        } else {
            $alerts = $this->alerts->searchAlerts(new AlertFilter(false, new \DateTimeImmutable('@0')));
            usort($alerts, static fn (Alert $a, Alert $b): int => $b->resolvedAt <=> $a->resolvedAt);
            $alerts = \array_slice($alerts, 0, $limit);
        }
        $rules = $this->rulesById();

        return array_map(static fn (Alert $alert): array => ['alert' => $alert, 'rule' => $rules[$alert->ruleId] ?? null], $alerts);
    }

    private function target(Silence $silence): string
    {
        return match ($silence->scope) {
            SilenceScope::Everything => '',
            // From the rules read once for the request, not one read per silenced rule.
            SilenceScope::Rule => $this->rulesById()[(int) $silence->target]->name ?? '#'.$silence->target,
            SilenceScope::Alert => (string) $silence->target,
        };
    }
}

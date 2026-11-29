<?php

declare(strict_types=1);

namespace Flagman\Dashboard;

use Flagman\Alert\Alert;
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
        $now = $this->now();
        $rules = $this->rulesById();

        return array_map(fn (Alert $alert): array => [
            'alert' => $alert,
            'rule' => $rules[$alert->ruleId] ?? null,
            'silenced' => $alert->state->isOpen() && null !== $this->silences->covering($alert, $now),
        ], $this->alerts->searchAlerts($filter));
    }

    /**
     * The home page: what to handle, the last 24 hours, the last 7 days, the channels and the silences.
     *
     * @return array<string, mixed>
     */
    public function home(): array
    {
        $now = $this->now();
        $zone = new \DateTimeZone(date_default_timezone_get());
        $dayAgo = $now->modify('-24 hours');
        $today = $now->setTimezone($zone)->setTime(0, 0);
        $weekStart = $today->modify('-6 days');

        $days = [];
        for ($day = $weekStart; $day <= $today; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = ['day' => $day, 'count' => 0];
        }
        $byRule = [];
        $raised = 0;
        foreach ($this->alerts->openingsSince($weekStart) as $opening) {
            $key = $opening['at']->setTimezone($zone)->format('Y-m-d');
            if (isset($days[$key])) {
                ++$days[$key]['count'];
            }
            $byRule[$opening['ruleId']] = ($byRule[$opening['ruleId']] ?? 0) + 1;
            if ($opening['at'] >= $dayAgo) {
                ++$raised;
            }
        }
        arsort($byRule);
        $rules = $this->rulesById();
        $noisiest = [];
        foreach (\array_slice($byRule, 0, 5, true) as $ruleId => $count) {
            $noisiest[] = ['rule' => $rules[$ruleId] ?? null, 'id' => $ruleId, 'count' => $count];
        }

        $channels = [];
        foreach ([Channels::EMAIL, ...$this->channels->names()] as $name) {
            $last = $this->deliveries->lastOnChannel($name, 1)[0] ?? null;
            $channels[] = [
                'name' => $name,
                'last' => $last,
                'sent' => $this->deliveries->countDeliveriesSince($dayAgo, DeliveryStatus::Sent, $name),
            ];
        }

        $counts = $this->alerts->openCounts();

        return [
            'handle' => $this->alerts(new AlertFilter(true, limit: 20)),
            'open' => $counts['critical'] + $counts['warning'] + $counts['info'],
            'critical' => $counts['critical'],
            'rule_count' => \count($rules),
            'raised' => $raised,
            'resolved' => $this->alerts->countResolvedSince($dayAgo),
            'sent' => $this->deliveries->countDeliveriesSince($dayAgo, DeliveryStatus::Sent),
            'failing' => $this->deliveries->countDeliveriesSince($dayAgo, DeliveryStatus::Failed) + $this->deliveries->countDeliveriesSince($dayAgo, DeliveryStatus::Retrying),
            'days' => array_values($days),
            'busiest_day' => max(1, ...array_column($days, 'count')),
            'noisiest' => $noisiest,
            'channels' => $channels,
            'silences' => $this->silences()['active'],
        ];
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
        return array_map(fn (Rule $rule): array => [
            'rule' => $rule,
            'type' => $this->catalog->get($rule->alertType),
            'last' => null === $rule->id ? null : $this->alerts->lastOfRule($rule->id),
        ], $this->rules->allRules());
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

    private function target(Silence $silence): string
    {
        return match ($silence->scope) {
            SilenceScope::Everything => '',
            SilenceScope::Rule => $this->rules->rule((int) $silence->target)->name ?? '#'.$silence->target,
            SilenceScope::Alert => (string) $silence->target,
        };
    }
}

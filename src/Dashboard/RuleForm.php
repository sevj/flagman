<?php

declare(strict_types=1);

namespace Flagman\Dashboard;

use Flagman\Rule\Grouping;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Switchyard\Contracts\Signal\AlertType;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;

/**
 * Turns the rule editor's fields into a rule, and a rule (or a suggestion) back into fields.
 *
 * @internal
 */
final class RuleForm
{
    /**
     * A rule ready to save from a suggestion: the alert type with the severity and threshold the product
     * suggests, for the suite admins, narrowed by the filters a product's link asks for.
     *
     * @param array<string, list<string>> $filters
     */
    public static function suggest(AlertType $type, string $name, ?string $by, array $filters = []): Rule
    {
        return new Rule(
            null,
            $name,
            $type->id,
            $type->suggestedSeverity,
            new Recipients(roles: [Recipients::SUITE_ADMIN]),
            $filters,
            duration: SignalKind::State === $type->kind ? 300 : 0,
            threshold: $type->measure?->defaultThreshold,
            createdBy: $by,
        );
    }

    /**
     * The filters a link asks for (`filters[workflow]=orders_sync`), kept to the type's attributes and, where the
     * type lists its values, to those values.
     *
     * @return array<string, list<string>>
     */
    public static function requestedFilters(mixed $raw, AlertType $type): array
    {
        $filters = [];
        foreach ($type->attributes as $attribute) {
            $value = \is_array($raw) ? ($raw[$attribute->name] ?? null) : null;
            $values = array_values(array_filter(array_map(static fn (mixed $one): string => \is_scalar($one) ? trim((string) $one) : '', \is_array($value) ? $value : [$value]), static fn (string $one): bool => '' !== $one));
            if ([] !== $attribute->choices) {
                $values = array_values(array_intersect($values, $attribute->choices));
            }
            if ([] !== $values) {
                $filters[$attribute->name] = array_values(array_unique($values));
            }
        }

        return $filters;
    }

    /**
     * @param array<mixed> $values the posted fields
     *
     * @throws \InvalidArgumentException with a translation key as message
     */
    public static function rule(array $values, AlertType $type, ?Rule $existing, ?string $by): Rule
    {
        $name = self::text($values, 'name');
        if ('' === $name) {
            throw new \InvalidArgumentException('rule_form.error.name');
        }

        $filters = [];
        foreach ($type->attributes as $attribute) {
            $raw = \is_array($values['filters'] ?? null) ? ($values['filters'][$attribute->name] ?? []) : [];
            $chosen = \is_array($raw) ? $raw : preg_split('/[\s,]+/', \is_string($raw) ? $raw : '');
            $chosen = array_values(array_unique(array_filter(array_map(static fn (mixed $value): string => \is_scalar($value) ? trim((string) $value) : '', $chosen ?: []), static fn (string $value): bool => '' !== $value)));
            if ([] !== $chosen) {
                $filters[$attribute->name] = $chosen;
            }
        }

        $emails = array_values(array_unique(array_filter(preg_split('/[\s,;]+/', self::text($values, 'emails')) ?: [], static fn (string $email): bool => '' !== $email)));
        foreach ($emails as $email) {
            if (false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                throw new \InvalidArgumentException('rule_form.error.email');
            }
        }

        try {
            $recipients = new Recipients(self::list($values, 'users'), self::list($values, 'roles'), $emails, self::list($values, 'channels'));
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException('rule_form.error.roles');
        }
        if ($recipients->isEmpty()) {
            throw new \InvalidArgumentException('rule_form.error.recipients');
        }

        $severity = Severity::tryFrom(self::text($values, 'severity')) ?? throw new \InvalidArgumentException('rule_form.error.severity');
        $grouping = Grouping::tryFrom(self::text($values, 'grouping')) ?? Grouping::Subject;

        $threshold = null;
        if (null !== $type->measure) {
            $raw = str_replace(',', '.', self::text($values, 'threshold'));
            if (!is_numeric($raw)) {
                throw new \InvalidArgumentException('rule_form.error.threshold');
            }
            $threshold = (float) $raw;
        }

        $count = self::number($values, 'count', 1);
        $window = self::number($values, 'window', 60);
        $duration = self::number($values, 'duration', 0);
        if ($count < 1 || $window < 1 || $duration < 0) {
            throw new \InvalidArgumentException('rule_form.error.condition');
        }

        try {
            return new Rule(
                $existing?->id,
                $name,
                $type->id,
                $severity,
                $recipients,
                $filters,
                SignalKind::Event === $type->kind ? $count : 1,
                $window * 60,
                SignalKind::State === $type->kind ? $duration * 60 : 0,
                $threshold,
                $grouping,
                '1' === self::text($values, 'notify_resolved'),
                $existing->enabled ?? true,
                $existing->createdBy ?? $by,
                $existing?->createdAt,
            );
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException('rule_form.error.condition');
        }
    }

    /**
     * @return array<string, mixed> the fields of the editor for a rule
     */
    public static function values(Rule $rule): array
    {
        return [
            'name' => $rule->name,
            'severity' => $rule->severity->value,
            'grouping' => $rule->grouping->value,
            'filters' => $rule->filters,
            'count' => $rule->count,
            'window' => intdiv($rule->window, 60),
            'duration' => intdiv($rule->duration, 60),
            'threshold' => null === $rule->threshold ? '' : rtrim(rtrim(number_format($rule->threshold, 3, '.', ''), '0'), '.'),
            'users' => $rule->recipients->users,
            'roles' => $rule->recipients->roles,
            'emails' => implode(', ', $rule->recipients->emails),
            'channels' => $rule->recipients->channels,
            'notify_resolved' => $rule->notifyResolved ? '1' : '',
        ];
    }

    /**
     * @param array<mixed> $values
     */
    private static function text(array $values, string $name): string
    {
        $value = $values[$name] ?? '';

        return \is_string($value) ? trim($value) : '';
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    private static function list(array $values, string $name): array
    {
        $value = $values[$name] ?? [];

        return \is_array($value) ? array_values(array_unique(array_filter(array_map(static fn (mixed $item): string => \is_string($item) ? trim($item) : '', $value), static fn (string $item): bool => '' !== $item))) : [];
    }

    /**
     * @param array<mixed> $values
     */
    private static function number(array $values, string $name, int $default): int
    {
        $value = self::text($values, $name);

        return '' === $value ? $default : (ctype_digit($value) ? (int) $value : -1);
    }
}

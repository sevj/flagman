<?php

declare(strict_types=1);

namespace Flagman\Dashboard;

use Flagman\Digest\Digest;
use Flagman\Digest\Frequency;
use Flagman\Rule\Recipients;

/**
 * Between the digest editor's fields and a digest.
 *
 * @internal
 */
final class DigestForm
{
    /**
     * @param list<string> $sections every section offered, in the editor's order
     *
     * @return array<string, mixed>
     */
    public static function defaults(array $sections, string $name, string $timezone): array
    {
        return [
            'name' => $name,
            'frequency' => Frequency::Daily->value,
            'weekday' => '1',
            'time' => '07:00',
            'timezone' => $timezone,
            'sections' => $sections,
            'roles' => [Recipients::SUITE_ADMIN],
            'users' => [],
            'emails' => '',
            'send_when_empty' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function values(Digest $digest): array
    {
        return [
            'name' => $digest->name,
            'frequency' => $digest->frequency->value,
            'weekday' => (string) $digest->weekday,
            'time' => $digest->time,
            'timezone' => $digest->timezone,
            'sections' => $digest->sections,
            'roles' => $digest->recipients->roles,
            'users' => $digest->recipients->users,
            'emails' => implode(', ', $digest->recipients->emails),
            'send_when_empty' => $digest->sendWhenEmpty ? '1' : '',
        ];
    }

    /**
     * @param array<mixed> $values
     * @param list<string> $offered the sections offered, in the editor's order: the chosen ones keep it
     *
     * @throws \InvalidArgumentException with a translation key, when a field is wrong
     */
    public static function digest(array $values, array $offered, ?Digest $existing, ?string $by, \DateTimeImmutable $now): Digest
    {
        $emails = array_values(array_unique(array_filter(preg_split('/[\s,;]+/', self::text($values, 'emails')) ?: [], static fn (string $email): bool => '' !== $email)));
        foreach ($emails as $email) {
            if (false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                throw new \InvalidArgumentException('digest_form.bad_email');
            }
        }
        $chosen = self::list($values, 'sections');
        $sections = [...array_values(array_intersect($offered, $chosen)), ...array_values(array_diff(array_intersect($existing->sections ?? [], $chosen), $offered))];
        if ([] === $sections) {
            throw new \InvalidArgumentException('digest_form.no_section');
        }
        $recipients = new Recipients(self::list($values, 'users'), self::list($values, 'roles'), $emails);
        if ($recipients->isEmpty()) {
            throw new \InvalidArgumentException('digest_form.no_recipient');
        }
        $name = trim(self::text($values, 'name'));
        if ('' === $name) {
            throw new \InvalidArgumentException('digest_form.no_name');
        }

        try {
            $digest = new Digest(
                $existing?->id,
                $name,
                Frequency::tryFrom(self::text($values, 'frequency')) ?? Frequency::Daily,
                self::text($values, 'time'),
                self::text($values, 'timezone'),
                $sections,
                $recipients,
                (int) self::text($values, 'weekday'),
                '1' === self::text($values, 'send_when_empty'),
                $existing->enabled ?? true,
                $existing?->lastDueAt,
                $existing->createdBy ?? $by,
                $existing?->createdAt,
            );
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException('digest_form.bad_schedule');
        }

        // A new digest, or a new schedule, waits for its next due time instead of going out at once.
        $rescheduled = null === $existing || $existing->frequency !== $digest->frequency || $existing->time !== $digest->time || $existing->timezone !== $digest->timezone || $existing->weekday !== $digest->weekday;

        return $rescheduled ? $digest->withLastDueAt($digest->latestDueAt($now)) : $digest;
    }

    /**
     * @param array<mixed> $values
     */
    private static function text(array $values, string $name): string
    {
        $value = $values[$name] ?? '';

        return \is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    private static function list(array $values, string $name): array
    {
        $list = $values[$name] ?? [];

        return \is_array($list) ? array_values(array_unique(array_filter(array_map(static fn (mixed $value): string => \is_scalar($value) ? (string) $value : '', $list), static fn (string $value): bool => '' !== $value))) : [];
    }
}

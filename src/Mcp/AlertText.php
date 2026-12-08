<?php

declare(strict_types=1);

namespace Flagman\Mcp;

use Flagman\Alert\Alert;

/**
 * What an agent reads of an alert wherever it lists one.
 *
 * @internal
 */
final class AlertText
{
    /**
     * @return array<string, mixed>
     */
    public static function of(Alert $alert, ?string $rule, ?string $url): array
    {
        return [
            'reference' => 'flagman:alert:'.$alert->id,
            'id' => $alert->id,
            'state' => $alert->state->value,
            'severity' => $alert->severity->value,
            'product' => $alert->product,
            'alert_type' => $alert->alertType,
            'rule' => $rule,
            'subject' => $alert->subject,
            'message' => $alert->lastMessage,
            'signals' => $alert->count,
            'value' => $alert->value,
            'opened_at' => $alert->openedAt->format(\DATE_ATOM),
            'last_seen_at' => $alert->lastSeenAt->format(\DATE_ATOM),
            'acknowledged' => null === $alert->acknowledgedAt ? null : ['at' => $alert->acknowledgedAt->format(\DATE_ATOM), 'by' => $alert->acknowledgedBy, 'note' => $alert->acknowledgeNote],
            'resolved' => null === $alert->resolvedAt ? null : ['at' => $alert->resolvedAt->format(\DATE_ATOM), 'by' => $alert->resolvedBy],
            'url' => $url,
        ];
    }

    public static function time(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i');
    }

    /**
     * Where an agent goes next from the object an alert is about.
     */
    public static function follow(string $subject): string
    {
        return match (true) {
            str_starts_with($subject, 'hotbox:endpoint:') => 'hotbox_get_route with route "'.$subject.'"',
            str_starts_with($subject, 'fluxx:run:') => 'fluxx_get_run with run "'.$subject.'"',
            str_starts_with($subject, 'fluxx:workflow:') => 'fluxx_list_runs with workflow "'.substr($subject, \strlen('fluxx:workflow:')).'"',
            1 === preg_match('/^[a-z][a-z0-9_]*:[a-z][a-z0-9_]*:.+$/', $subject) => 'switchyard_get_object with reference "'.$subject.'"',
            default => 'the product\'s own tools',
        };
    }
}

<?php

declare(strict_types=1);

namespace Flagman\Notification;

use Flagman\Alert\Alert;
use Flagman\Rule\Rule;
use Switchyard\Contracts\Signal\Severity;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class MessageFactory
{
    public const string ALERT_ROUTE = 'flagman_alert';

    public function __construct(
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
        private AcknowledgeLinks $links,
        private string $defaultLocale = 'en',
    ) {
    }

    public function build(Alert $alert, Rule $rule, Reason $reason, ?Person $person, \DateTimeImmutable $now): AlertMessage
    {
        $locale = $person->locale ?? $this->defaultLocale;
        $t = fn (string $key, array $parameters = []): string => $this->translator->trans($key, $parameters, 'flagman', $locale);

        $severity = $t('severity.'.$alert->severity->value);
        $headline = mb_strtoupper($severity.' · '.$t('notification.reason.'.$reason->value));
        $title = $rule->name;
        $summary = match ($reason) {
            Reason::Resolved => $t('notification.summary.resolved', ['%duration%' => self::duration($alert->openFor($now), $t)]),
            Reason::Test => $t('notification.summary.test'),
            Reason::Opened, Reason::Digest => $alert->lastMessage,
        };

        $facts = [
            $t('notification.fact.product') => $alert->product,
            $t('notification.fact.subject') => $alert->subject,
            $t('notification.fact.first_seen') => $alert->firstSeenAt->format('Y-m-d H:i').' UTC',
            $t('notification.fact.last_seen') => $alert->lastSeenAt->format('Y-m-d H:i').' UTC',
            $t('notification.fact.occurrences') => (string) $alert->count,
        ];
        if (Reason::Resolved === $reason) {
            $facts = [$t('notification.fact.last_message') => $alert->lastMessage] + $facts;
        }
        if (null !== $alert->acknowledgedBy) {
            $facts[$t('notification.fact.acknowledged')] = $alert->acknowledgedBy.(null !== $alert->acknowledgeNote ? ': '.$alert->acknowledgeNote : '');
        }

        $url = null;
        if (null !== $alert->id) {
            try {
                $url = $this->urls->generate(self::ALERT_ROUTE, ['id' => $alert->id], UrlGeneratorInterface::ABSOLUTE_URL);
            } catch (\Throwable) {
            }
        }
        $acknowledge = null;
        if (Reason::Opened === $reason && null !== $alert->id && null !== $person && $alert->state->isOpen() && null === $alert->acknowledgedAt) {
            $acknowledge = $this->links->for($alert->id, $person->email, $now);
        }

        return new AlertMessage(
            subject: \sprintf('[%s] %s · %s', mb_strtoupper(Reason::Resolved === $reason ? $t('notification.reason.resolved') : $severity), $alert->product, $title),
            headline: $headline,
            title: $title,
            summary: $summary,
            facts: $facts,
            url: $url,
            acknowledgeUrl: $acknowledge,
            tone: Reason::Resolved === $reason ? 'ok' : self::tone($alert->severity),
            footer: $t(null !== $person && $person->user ? 'notification.footer.user' : 'notification.footer.address'),
            data: [
                'reason' => $reason->value,
                'severity' => $alert->severity->value,
                'state' => $alert->state->value,
                'rule' => $rule->name,
                'alert_type' => $alert->alertType,
                'product' => $alert->product,
                'subject' => $alert->subject,
                'message' => $alert->lastMessage,
                'count' => $alert->count,
                'first_seen' => $alert->firstSeenAt->format(\DATE_ATOM),
                'last_seen' => $alert->lastSeenAt->format(\DATE_ATOM),
                'resolved_at' => $alert->resolvedAt?->format(\DATE_ATOM),
                'acknowledged_by' => $alert->acknowledgedBy,
                'url' => $url,
            ],
        );
    }

    public static function tone(Severity $severity): string
    {
        return match ($severity) {
            Severity::Critical => 'bad',
            Severity::Warning => 'warning',
            Severity::Info => 'info',
        };
    }

    /**
     * @param \Closure(string, array<string, string|int>): string $t
     */
    private static function duration(int $seconds, \Closure $t): string
    {
        if ($seconds < 3600) {
            return $t('duration.minutes', ['%count%' => max(1, intdiv($seconds, 60))]);
        }
        if ($seconds < 86400) {
            return $t('duration.hours', ['%hours%' => intdiv($seconds, 3600), '%minutes%' => intdiv($seconds % 3600, 60)]);
        }

        return $t('duration.days', ['%count%' => intdiv($seconds, 86400)]);
    }
}

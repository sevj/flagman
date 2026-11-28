<?php

declare(strict_types=1);

namespace Flagman\Notification;

use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The message sent by "Send a test", so that an operator sees a channel works before an alert depends on it.
 */
final readonly class TestMessage
{
    public function __construct(
        private Notifications $notifications,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
        private string $defaultLocale = 'en',
    ) {
    }

    /**
     * @return string|null the error, or null when it was sent
     */
    public function send(string $channel, ?Person $person = null, ?string $by = null): ?string
    {
        $now = $this->clock->now();
        $locale = $person->locale ?? $this->defaultLocale;
        $t = fn (string $key): string => $this->translator->trans($key, ['%by%' => $by ?? 'flagman:channel:test', '%channel%' => $channel], 'flagman', $locale);

        $message = new AlertMessage(
            subject: '[TEST] Flagman · '.$channel,
            headline: 'TEST',
            title: $t('notification.test.title'),
            summary: $t('notification.test.summary'),
            facts: [$t('notification.fact.channel') => $channel, $t('notification.test.by') => $by ?? 'flagman:channel:test'],
            url: null,
            acknowledgeUrl: null,
            tone: 'info',
            footer: $t('notification.footer.address'),
            data: ['reason' => Reason::Test->value, 'channel' => $channel, 'sent_at' => $now->format(\DATE_ATOM), 'by' => $by],
        );

        return $this->notifications->test($channel, $message, $now, $person);
    }
}

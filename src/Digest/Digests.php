<?php

declare(strict_types=1);

namespace Flagman\Digest;

use Flagman\Notification\Channels;
use Flagman\Notification\Delivery;
use Flagman\Notification\DeliveryLogInterface;
use Flagman\Notification\DeliveryStatus;
use Flagman\Notification\Person;
use Flagman\Notification\PreferenceStoreInterface;
use Flagman\Notification\Reason;
use Flagman\Notification\RecipientResolver;
use Flagman\Notification\UserDirectoryInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Switchyard\Contracts\Digest\DigestPeriod;
use Switchyard\Contracts\Digest\DigestSection;
use Switchyard\Contracts\Reference\Tone;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sends the digests that are due, tries the failed sends again, and builds a digest for one person on demand.
 */
final readonly class Digests
{
    /**
     * @param list<int> $retryDelays seconds before each new try
     */
    public function __construct(
        private DigestStoreInterface $store,
        private DigestSections $sections,
        private RecipientResolver $recipients,
        private PreferenceStoreInterface $preferences,
        private UserDirectoryInterface $users,
        private DigestCourierInterface $courier,
        private DeliveryLogInterface $log,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
        private LoggerInterface $logger = new NullLogger(),
        private string $defaultLocale = 'en',
        private array $retryDelays = [60, 300, 900],
    ) {
    }

    /**
     * Sends each digest whose due time passed, once: a digest missed while nothing ran goes out once, for its
     * latest period.
     *
     * @return int how many digests went out
     */
    public function sendDue(): int
    {
        $now = $this->clock->now();
        $sent = 0;
        foreach ($this->store->enabledDigests() as $digest) {
            if (null === $digest->id || !$digest->isDue($now)) {
                continue;
            }
            $dueAt = $digest->latestDueAt($now);
            // Marked first: a crash halfway must not send the digest twice to those who already got it.
            $this->store->markDigestDue($digest->id, $dueAt);
            if (null === $digest->lastDueAt) {
                continue;
            }

            $cache = [];
            foreach ($this->recipients->people($digest->recipients) as $person) {
                $message = $this->message($digest, $dueAt, $person, $cache);
                if (null !== $message) {
                    $this->attempt($digest->id, $dueAt, $person, $message, $now, Reason::Digest);
                }
            }
            ++$sent;
        }

        return $sent;
    }

    /**
     * @return int how many sends were tried again
     */
    public function retryDue(): int
    {
        $now = $this->clock->now();
        $due = $this->store->dueDigestRetries($now);
        foreach ($due as $delivery) {
            $digest = null === $delivery->digestId ? null : $this->store->digest($delivery->digestId);
            if (null === $digest) {
                $this->log->updateDelivery(new Delivery(null, $delivery->at, $delivery->reason, $delivery->channel, $delivery->recipient, DeliveryStatus::Failed, $delivery->attempts, 'The digest was deleted before it could be sent.', null, $delivery->id, $delivery->digestId));
                continue;
            }

            $person = $this->users->users([$delivery->recipient])[0] ?? new Person($delivery->recipient, false);
            $cache = [];
            $message = $this->message($digest, $delivery->at, $person, $cache, true);
            $error = null === $message ? null : $this->send($person, $message);
            $after = match (true) {
                null === $error => $delivery->after(DeliveryStatus::Sent, null),
                $delivery->attempts < \count($this->retryDelays) => $delivery->after(DeliveryStatus::Retrying, $error, $now->modify(\sprintf('+%d seconds', $this->retryDelays[$delivery->attempts]))),
                default => $delivery->after(DeliveryStatus::Failed, $error),
            };
            $this->log->updateDelivery($after);
        }

        return \count($due);
    }

    /**
     * Sends the digest's latest period to one person now, whatever its recipients and its schedule: "Send it to
     * me". Returns the error, or null.
     */
    public function sendTo(Digest $digest, Person $person): ?string
    {
        $now = $this->clock->now();
        $dueAt = $digest->latestDueAt($now);
        $cache = [];
        $message = $this->message($digest, $dueAt, $person, $cache, true) ?? throw new \LogicException('A digest sent on demand is never empty.');

        return $this->attempt($digest->id, $dueAt, $person, $message, $now, Reason::Test);
    }

    /**
     * The email of the digest's latest period, as $person would get it.
     */
    public function preview(Digest $digest, ?Person $person): string
    {
        $cache = [];
        $message = $this->message($digest, $digest->latestDueAt($this->clock->now()), $person, $cache, true) ?? throw new \LogicException('A preview is never empty.');

        return $this->courier->html($message);
    }

    /**
     * @param array<string, list<array{string, DigestSection}>> $cache locale => the sections, asked once per locale
     */
    private function message(Digest $digest, \DateTimeImmutable $dueAt, ?Person $person, array &$cache, bool $evenEmpty = false): ?DigestMessage
    {
        $locale = $person->locale ?? $this->defaultLocale;
        $period = $digest->periodEnding($dueAt);
        $cache[$locale] ??= $this->sections($digest, $period, $locale);

        $muted = null !== $person && $person->user ? $this->preferences->preferenceOf($person->email)->mutedProducts : [];
        $sections = [];
        foreach ($cache[$locale] as [$type, $section]) {
            if (!\in_array(explode('.', $type, 2)[0], $muted, true)) {
                $sections[] = $section;
            }
        }
        if ([] === $sections && !$digest->sendWhenEmpty && !$evenEmpty) {
            return null;
        }

        $t = fn (string $key, array $parameters = []): string => $this->translator->trans($key, $parameters, 'flagman', $locale);
        $zone = new \DateTimeZone($period->timezone);

        return new DigestMessage(
            subject: $t('digest_email.subject', ['%name%' => $digest->name, '%date%' => $period->to->setTimezone($zone)->format('Y-m-d')]),
            title: $digest->name,
            period: \sprintf('%s → %s · %s', $period->from->setTimezone($zone)->format('Y-m-d H:i'), $period->to->setTimezone($zone)->format('Y-m-d H:i'), $period->timezone),
            sections: $sections,
            tone: self::worst($sections),
            empty: $t('digest_email.empty'),
            footer: $t('digest_email.footer.'.(Frequency::Weekly === $digest->frequency ? 'weekly' : 'daily'), [
                '%name%' => $digest->name,
                '%day%' => $t('weekday.'.$digest->weekday),
                '%time%' => $digest->time,
            ]).' '.$t(null !== $person && $person->user ? 'digest_email.footer.user' : 'digest_email.footer.address'),
            locale: $locale,
        );
    }

    /**
     * @return list<array{string, DigestSection}>
     */
    private function sections(Digest $digest, DigestPeriod $period, string $locale): array
    {
        $sections = [];
        foreach ($digest->sections as $type) {
            $section = $this->sections->section($type, $period, $locale);
            if (null !== $section) {
                $sections[] = [$type, $section];
            }
        }

        return $sections;
    }

    private function attempt(?int $digestId, \DateTimeImmutable $dueAt, Person $person, DigestMessage $message, \DateTimeImmutable $now, Reason $reason): ?string
    {
        $error = $this->send($person, $message);
        $retry = null !== $error && Reason::Digest === $reason && [] !== $this->retryDelays;
        $this->log->recordDelivery(new Delivery(
            null,
            $dueAt,
            $reason,
            Channels::EMAIL,
            $person->email,
            null === $error ? DeliveryStatus::Sent : ($retry ? DeliveryStatus::Retrying : DeliveryStatus::Failed),
            1,
            null === $error ? null : mb_substr($error, 0, 500),
            $retry ? $now->modify(\sprintf('+%d seconds', $this->retryDelays[0])) : null,
            null,
            $digestId,
        ));

        return $error;
    }

    private function send(Person $person, DigestMessage $message): ?string
    {
        try {
            $this->courier->send($person, $message);

            return null;
        } catch (\Throwable $exception) {
            $error = '' !== $exception->getMessage() ? $exception->getMessage() : $exception::class;
            $this->logger->warning('Flagman could not send a digest to {recipient}: {error}', ['recipient' => $person->email, 'error' => $error]);

            return $error;
        }
    }

    /**
     * @param list<DigestSection> $sections
     */
    private static function worst(array $sections): string
    {
        $tones = array_map(static fn (DigestSection $section): Tone => $section->tone, $sections);
        foreach ([Tone::Bad, Tone::Warning, Tone::Ok] as $tone) {
            if (\in_array($tone, $tones, true)) {
                return $tone->value;
            }
        }

        return 'neutral';
    }
}

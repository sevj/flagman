<?php

declare(strict_types=1);

namespace Flagman\Notification;

use Flagman\Alert\Alert;
use Flagman\Alert\Silences;
use Flagman\Rule\Rule;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Sends what a rule asks for when one of its alerts opens or resolves, and records every delivery.
 */
final readonly class Notifications
{
    public function __construct(
        private RecipientResolver $recipients,
        private PreferenceStoreInterface $preferences,
        private Silences $silences,
        private MessageFactory $messages,
        private CourierInterface $courier,
        private DeliveryLogInterface $log,
        private Channels $channels,
        private LoggerInterface $logger = new NullLogger(),
        private int $attempts = 3,
    ) {
    }

    public function notify(Alert $alert, Rule $rule, Reason $reason, \DateTimeImmutable $now): void
    {
        if (Reason::Resolved === $reason && !$rule->notifyResolved) {
            return;
        }

        $silenced = null !== $this->silences->covering($alert, $now);

        foreach ($this->recipients->people($rule->recipients) as $person) {
            if ($silenced) {
                $this->record($alert, $now, $reason, Channels::EMAIL, $person->email, DeliveryStatus::HeldBySilence);
                continue;
            }
            if ($person->user && !$this->preferences->preferenceOf($person->email)->allows($alert)) {
                $this->record($alert, $now, $reason, Channels::EMAIL, $person->email, DeliveryStatus::SkippedPreferences);
                continue;
            }

            $message = $this->messages->build($alert, $rule, $reason, $person, $now);
            $this->attempt($alert, $now, $reason, Channels::EMAIL, $person->email, fn () => $this->courier->email($person, $message));
        }

        foreach ($rule->recipients->channels as $channel) {
            if ($silenced) {
                $this->record($alert, $now, $reason, $channel, $channel, DeliveryStatus::HeldBySilence);
                continue;
            }
            if (!$this->channels->has($channel)) {
                $this->record($alert, $now, $reason, $channel, $channel, DeliveryStatus::Failed, 0, 'This channel is not declared in the configuration.');
                continue;
            }

            $message = $this->messages->build($alert, $rule, $reason, null, $now);
            $this->attempt($alert, $now, $reason, $channel, $channel, fn () => $this->courier->channel($channel, $message));
        }
    }

    /**
     * Sends a test message on a channel, or to an address with "email:<address>". Returns the error, or null.
     */
    public function test(string $channel, AlertMessage $message, \DateTimeImmutable $now, ?Person $person = null): ?string
    {
        $send = null === $person
            ? fn () => $this->courier->channel($channel, $message)
            : fn () => $this->courier->email($person, $message);

        return $this->attempt(null, $now, Reason::Test, $channel, $person->email ?? $channel, $send);
    }

    /**
     * @param \Closure(): void $send
     */
    private function attempt(?Alert $alert, \DateTimeImmutable $now, Reason $reason, string $channel, string $recipient, \Closure $send): ?string
    {
        $error = null;
        for ($attempt = 1; $attempt <= $this->attempts; ++$attempt) {
            try {
                $send();
                $this->record($alert, $now, $reason, $channel, $recipient, DeliveryStatus::Sent, $attempt);

                return null;
            } catch (\Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        $this->logger->warning('Flagman could not deliver on {channel} to {recipient}: {error}', ['channel' => $channel, 'recipient' => $recipient, 'error' => $error]);
        $this->record($alert, $now, $reason, $channel, $recipient, DeliveryStatus::Failed, $this->attempts, $error);

        return $error;
    }

    private function record(?Alert $alert, \DateTimeImmutable $now, Reason $reason, string $channel, string $recipient, DeliveryStatus $status, int $attempts = 0, ?string $error = null): void
    {
        $this->log->recordDelivery(new Delivery($alert?->id, $now, $reason, $channel, $recipient, $status, $attempts, null === $error ? null : mb_substr($error, 0, 500)));
    }
}

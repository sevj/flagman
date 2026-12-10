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
 *
 * A send that fails is tried again later, after each delay of $retryDelays (1, 5 then 15 minutes), by
 * {@see Retries} on the evaluation tick; it is failed for good after the last one.
 */
final readonly class Notifications
{
    /**
     * @param list<int> $retryDelays seconds before each new try
     */
    public function __construct(
        private RecipientResolver $recipients,
        private PreferenceStoreInterface $preferences,
        private Silences $silences,
        private MessageFactory $messages,
        private CourierInterface $courier,
        private DeliveryLogInterface $log,
        private Channels $channels,
        private LoggerInterface $logger = new NullLogger(),
        private array $retryDelays = [60, 300, 900],
    ) {
    }

    /**
     * Tries a delivery waiting for another try again, and records how it went.
     */
    public function retry(Delivery $delivery, Alert $alert, Rule $rule, ?Person $person, \DateTimeImmutable $now): Delivery
    {
        if (null !== $this->silences->covering($alert, $now)) {
            $after = $delivery->after(DeliveryStatus::HeldBySilence, null);
            $this->log->updateDelivery($after);

            return $after;
        }

        $message = $this->messages->build($alert, $rule, $delivery->reason, $person, $now);
        $error = $this->send(Channels::EMAIL === $delivery->channel && null !== $person
            ? fn () => $this->courier->email($person, $message)
            : fn () => $this->courier->channel($delivery->channel, $message));

        $after = match (true) {
            null === $error => $delivery->after(DeliveryStatus::Sent, null),
            $delivery->attempts < \count($this->retryDelays) => $delivery->after(DeliveryStatus::Retrying, $error, $now->modify(\sprintf('+%d seconds', $this->retryDelays[$delivery->attempts]))),
            default => $delivery->after(DeliveryStatus::Failed, $error),
        };
        if (DeliveryStatus::Failed === $after->status) {
            $this->logger->warning('Flagman gave up delivering on {channel} to {recipient} after {attempts} tries: {error}', ['channel' => $delivery->channel, 'recipient' => $delivery->recipient, 'attempts' => $after->attempts, 'error' => $error]);
        }
        $this->log->updateDelivery($after);

        return $after;
    }

    public function stopRetrying(Delivery $delivery, string $why): void
    {
        $this->log->updateDelivery(new Delivery($delivery->alertId, $delivery->at, $delivery->reason, $delivery->channel, $delivery->recipient, DeliveryStatus::Failed, $delivery->attempts, $why, null, $delivery->id, $delivery->digestId));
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
        $error = $this->send($send);
        if (null === $error) {
            $this->record($alert, $now, $reason, $channel, $recipient, DeliveryStatus::Sent, 1);

            return null;
        }

        // A test answers at once; an alert is tried again later.
        $retry = null !== $alert && [] !== $this->retryDelays;
        $this->logger->warning('Flagman could not deliver on {channel} to {recipient}: {error}', ['channel' => $channel, 'recipient' => $recipient, 'error' => $error]);
        $this->record($alert, $now, $reason, $channel, $recipient, $retry ? DeliveryStatus::Retrying : DeliveryStatus::Failed, 1, $error, $retry ? $now->modify(\sprintf('+%d seconds', $this->retryDelays[0])) : null);

        return $error;
    }

    /**
     * @param \Closure(): void $send
     *
     * @return string|null the error, or null once sent
     */
    private function send(\Closure $send): ?string
    {
        try {
            $send();

            return null;
        } catch (\Throwable $exception) {
            return '' !== $exception->getMessage() ? $exception->getMessage() : $exception::class;
        }
    }

    private function record(?Alert $alert, \DateTimeImmutable $now, Reason $reason, string $channel, string $recipient, DeliveryStatus $status, int $attempts = 0, ?string $error = null, ?\DateTimeImmutable $retryAt = null): void
    {
        $this->log->recordDelivery(new Delivery($alert?->id, $now, $reason, $channel, $recipient, $status, $attempts, null === $error ? null : mb_substr($error, 0, 500), $retryAt));
    }
}

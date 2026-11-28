<?php

declare(strict_types=1);

namespace Flagman\Evaluation;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Switchyard\Contracts\Signal\SignalEvent;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Listens for the events the products dispatch. It never lets alerting break the code that emitted the event.
 */
final readonly class SignalListener
{
    public function __construct(
        private Evaluator $evaluator,
        private ClockInterface $clock,
        private ?MessageBusInterface $bus = null,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function __invoke(SignalEvent $event): void
    {
        if (null === $event->occurredAt) {
            $event = new SignalEvent($event->type, $event->subject, $event->message, $event->attributes, $this->clock->now());
        }

        try {
            if (null === $this->bus) {
                $this->evaluator->onEvent($event);
            } else {
                $this->bus->dispatch(new EvaluateSignal($event));
            }
        } catch (\Throwable $exception) {
            $this->logger->error('Flagman could not evaluate the signal {type} on {subject}: {message}', [
                'type' => $event->type,
                'subject' => (string) $event->subject,
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
        }
    }
}

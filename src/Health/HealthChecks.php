<?php

declare(strict_types=1);

namespace Flagman\Health;

use Flagman\Alert\SilenceStoreInterface;
use Flagman\Evaluation\TickLogInterface;
use Flagman\Notification\Channels;
use Flagman\Notification\DeliveryLogInterface;
use Flagman\Notification\DeliveryStatus;
use Flagman\Signal\StateCollector;
use Psr\Clock\ClockInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * Who watches the watcher: the checks of the alerting itself, also on the suite health page.
 */
final class HealthChecks
{
    /**
     * @var list<HealthCheck>|null
     */
    private ?array $checks = null;

    public function __construct(
        private readonly TickLogInterface $ticks,
        private readonly Channels $channels,
        private readonly DeliveryLogInterface $deliveries,
        private readonly SilenceStoreInterface $silences,
        private readonly StateCollector $states,
        private readonly ClockInterface $clock,
        private readonly ?RequestContext $context = null,
        private readonly ?MailerInterface $mailer = null,
        private readonly int $tickCritical = 300,
    ) {
    }

    /**
     * @return list<HealthCheck>
     */
    public function all(): array
    {
        return $this->checks ??= [
            $this->tick(),
            $this->channels(),
            $this->links(),
            $this->mailer(),
            $this->sources(),
            $this->silences(),
        ];
    }

    public function reset(): void
    {
        $this->checks = null;
    }

    private function tick(): HealthCheck
    {
        $last = $this->ticks->lastBeat();
        if (null === $last) {
            return new HealthCheck('tick', HealthCheck::CRITICAL, 'health.tick.never');
        }

        $ago = $this->clock->now()->getTimestamp() - $last->getTimestamp();

        return new HealthCheck('tick', $ago > $this->tickCritical ? HealthCheck::CRITICAL : HealthCheck::OK, $ago > $this->tickCritical ? 'health.tick.late' : 'health.tick.ok', ['%seconds%' => max(0, $ago), '%minutes%' => intdiv(max(0, $ago), 60)]);
    }

    private function channels(): HealthCheck
    {
        $failing = [];
        foreach ([Channels::EMAIL, ...$this->channels->names()] as $channel) {
            $last = $this->deliveries->lastOnChannel($channel, 3);
            if ([] !== $last && [] === array_filter($last, static fn ($delivery): bool => DeliveryStatus::Sent === $delivery->status)) {
                $failing[] = $channel;
            }
        }

        if ([] !== $failing) {
            return new HealthCheck('channels', HealthCheck::WARNING, 'health.channels.failing', ['%channels%' => implode(', ', $failing)]);
        }

        return new HealthCheck('channels', HealthCheck::OK, 'health.channels.ok', ['%count%' => \count($this->channels->names()) + 1]);
    }

    private function links(): HealthCheck
    {
        $context = $this->context;
        if (null === $context || '' === $context->getHost() || 'localhost' === $context->getHost()) {
            return new HealthCheck('links', HealthCheck::WARNING, 'health.links.missing');
        }

        return new HealthCheck('links', HealthCheck::OK, 'health.links.ok', ['%base%' => $context->getScheme().'://'.$context->getHost().$context->getBaseUrl()]);
    }

    private function mailer(): HealthCheck
    {
        return null !== $this->mailer
            ? new HealthCheck('mailer', HealthCheck::OK, 'health.mailer.ok')
            : new HealthCheck('mailer', HealthCheck::WARNING, 'health.mailer.missing');
    }

    private function sources(): HealthCheck
    {
        $collection = $this->states->collect();
        if (!$collection->complete()) {
            return new HealthCheck('sources', HealthCheck::WARNING, 'health.sources.failing', ['%sources%' => implode(', ', array_map(static fn (string $class): string => substr((string) strrchr('\\'.$class, '\\'), 1), $collection->failedProviders))]);
        }

        return new HealthCheck('sources', HealthCheck::OK, 'health.sources.ok', ['%count%' => \count($collection->states)]);
    }

    private function silences(): HealthCheck
    {
        $active = $this->silences->activeSilences($this->clock->now());

        return [] === $active
            ? new HealthCheck('silences', HealthCheck::OK, 'health.silences.none')
            : new HealthCheck('silences', HealthCheck::INFO, 'health.silences.active', ['%count%' => \count($active)]);
    }
}

<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Flagman\Alert\AlertStoreInterface;
use Flagman\Evaluation\TickLogInterface;
use Psr\Clock\ClockInterface;
use Switchyard\Kit\Health\HealthFact;
use Switchyard\Kit\Health\ProductHealthDetailsProviderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What Flagman's block of the suite's general page shows next to its checks: the open alerts and the last
 * evaluation in its head, then who watches the watcher. Flagman has no HTTP probe of its own: an external
 * monitor polls the suite's /switchyard/health.json.
 *
 * @internal
 */
final readonly class FlagmanHealthDetails implements ProductHealthDetailsProviderInterface
{
    public function __construct(
        private AlertStoreInterface $alerts,
        private TickLogInterface $ticks,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
    ) {
    }

    public function product(): string
    {
        return 'flagman';
    }

    public function headline(): array
    {
        $counts = $this->alerts->openCounts();

        return [
            $this->trans('health.headline.open', ['%count%' => $counts['critical'] + $counts['warning'] + $counts['info']]),
            $this->evaluated(),
        ];
    }

    public function facts(): array
    {
        return [
            new HealthFact($this->trans('health.tick.label'), $this->evaluated()),
            new HealthFact($this->trans('health.fact.watcher'), $this->trans('health.watcher')),
        ];
    }

    public function probes(): array
    {
        return [];
    }

    private function evaluated(): string
    {
        $last = $this->ticks->lastBeat();
        if (null === $last) {
            return $this->trans('health.headline.never');
        }

        return $this->trans('health.headline.evaluated', ['%seconds%' => max(0, $this->clock->now()->getTimestamp() - $last->getTimestamp())]);
    }

    /**
     * @param array<string, int> $parameters
     */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'flagman');
    }
}

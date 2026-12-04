<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Flagman\Alert\AlertFilter;
use Flagman\Alert\AlertStoreInterface;
use Flagman\Alert\OpenCounts;
use Switchyard\Kit\Navigation\Tone;
use Switchyard\Kit\Summary\ProductSummary;
use Switchyard\Kit\Summary\ProductSummaryProviderInterface;
use Switchyard\Kit\Summary\SummaryFigure;
use Switchyard\Kit\Summary\SummaryLine;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
final readonly class FlagmanSummary implements ProductSummaryProviderInterface
{
    public function __construct(
        private AlertStoreInterface $alerts,
        private OpenCounts $open,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function product(): string
    {
        return 'flagman';
    }

    public function summary(): ProductSummary
    {
        $counts = $this->open->all();
        $t = fn (string $key): string => $this->translator->trans($key, [], 'flagman');
        $url = $this->urls->generate('flagman_alerts');

        $lines = [];
        foreach ($this->alerts->searchAlerts(new AlertFilter(true, null, limit: 3)) as $alert) {
            $lines[] = new SummaryLine(
                $alert->product.' · '.$alert->lastMessage,
                match ($alert->severity->value) {
                    'critical' => Tone::Bad,
                    'warning' => Tone::Warning,
                    default => Tone::Info,
                },
                $this->urls->generate('flagman_alert', ['id' => $alert->id]),
                $alert->openedAt,
            );
        }

        return new ProductSummary([
            new SummaryFigure($t('suite.figure.critical'), (string) $counts['critical'], $counts['critical'] > 0 ? Tone::Bad : null, $url),
            new SummaryFigure($t('suite.figure.warning'), (string) $counts['warning'], $counts['warning'] > 0 ? Tone::Warning : null, $url),
            new SummaryFigure($t('suite.figure.acknowledged'), (string) $counts['acknowledged'], null, $url),
        ], $lines);
    }
}

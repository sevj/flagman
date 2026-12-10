<?php

declare(strict_types=1);

namespace Flagman\Digest;

use Flagman\Alert\Alert;
use Flagman\Alert\AlertFilter;
use Flagman\Alert\AlertStoreInterface;
use Switchyard\Contracts\Correlation\SectionCell;
use Switchyard\Contracts\Correlation\SectionColumn;
use Switchyard\Contracts\Correlation\SectionFact;
use Switchyard\Contracts\Correlation\SectionRow;
use Switchyard\Contracts\Correlation\SectionTable;
use Switchyard\Contracts\Digest\DigestPeriod;
use Switchyard\Contracts\Digest\DigestSection;
use Switchyard\Contracts\Digest\DigestSectionProviderInterface;
use Switchyard\Contracts\Digest\DigestSectionType;
use Switchyard\Contracts\Reference\Tone;
use Switchyard\Contracts\Signal\Severity;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Flagman's own section: the alerts of the period.
 */
final readonly class FlagmanDigestSections implements DigestSectionProviderInterface
{
    public const string ALERTS = 'flagman.alerts';
    private const int ROWS = 8;

    public function __construct(
        private AlertStoreInterface $alerts,
        private TranslatorInterface $translator,
        private ?UrlGeneratorInterface $urls = null,
    ) {
    }

    public function digestSectionTypes(): array
    {
        return [new DigestSectionType(self::ALERTS, 'digest_section.alerts', 'flagman', 'digest_section.alerts_description')];
    }

    public function digestSection(string $type, DigestPeriod $period, string $locale): ?DigestSection
    {
        if (self::ALERTS !== $type) {
            return null;
        }

        $t = fn (string $key, array $parameters = []): string => $this->translator->trans($key, $parameters, 'flagman', $locale);
        $all = $this->alerts->searchAlerts(new AlertFilter(true, $period->from, limit: 500));
        $opened = array_values(array_filter($all, static fn (Alert $alert): bool => $period->contains($alert->openedAt)));
        $resolved = array_values(array_filter($all, static fn (Alert $alert): bool => null !== $alert->resolvedAt && $period->contains($alert->resolvedAt)));
        $open = array_values(array_filter($all, static fn (Alert $alert): bool => $alert->state->isOpen() && $alert->openedAt < $period->to));
        if ([] === $opened && [] === $resolved && [] === $open) {
            return null;
        }

        $criticalOpen = \count(array_filter($open, static fn (Alert $alert): bool => Severity::Critical === $alert->severity));
        $tone = $criticalOpen > 0 ? Tone::Bad : ([] !== $open ? Tone::Warning : Tone::Ok);
        $zone = new \DateTimeZone($period->timezone);

        $shown = [];
        foreach ([...$open, ...$opened] as $alert) {
            $shown[$alert->id ?? spl_object_id($alert)] ??= $alert;
        }
        $shown = \array_slice(array_values($shown), 0, self::ROWS);
        $rows = array_map(fn (Alert $alert): SectionRow => new SectionRow([
            new SectionCell($alert->product.' · '.$alert->subject, $this->url('flagman_alert', ['id' => $alert->id])),
            new SectionCell($t('severity.'.$alert->severity->value), tone: self::tone($alert->severity)),
            new SectionCell($alert->openedAt->setTimezone($zone)->format('m-d H:i')),
            new SectionCell($alert->state->isOpen() ? $t('digest_section.still_open') : $t('digest_section.resolved'), tone: $alert->state->isOpen() ? Tone::Warning : Tone::Ok),
        ], Severity::Critical === $alert->severity && $alert->state->isOpen() ? Tone::Bad : Tone::Neutral), $shown);

        return new DigestSection(
            title: $t('digest_section.alerts'),
            tone: $tone,
            count: \count($opened),
            facts: [
                new SectionFact($t('digest_section.opened'), (string) \count($opened), [] === $opened ? Tone::Neutral : Tone::Warning),
                new SectionFact($t('digest_section.resolved'), (string) \count($resolved), Tone::Ok),
                new SectionFact($t('digest_section.still_open'), (string) \count($open), $criticalOpen > 0 ? Tone::Bad : ([] === $open ? Tone::Ok : Tone::Warning)),
            ],
            table: [] === $rows ? null : new SectionTable([
                new SectionColumn($t('digest_section.col.alert')),
                new SectionColumn($t('digest_section.col.severity')),
                new SectionColumn($t('digest_section.col.opened'), true),
                new SectionColumn($t('digest_section.col.state'), true),
            ], $rows),
            url: $this->url('flagman_alerts'),
            urlLabel: $t('digest_section.all_alerts'),
        );
    }

    private static function tone(Severity $severity): Tone
    {
        return match ($severity) {
            Severity::Critical => Tone::Bad,
            Severity::Warning => Tone::Warning,
            Severity::Info => Tone::Neutral,
        };
    }

    /**
     * @param array<string, int|null> $parameters
     */
    private function url(string $route, array $parameters = []): ?string
    {
        try {
            return $this->urls?->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (\Throwable) {
            return null;
        }
    }
}

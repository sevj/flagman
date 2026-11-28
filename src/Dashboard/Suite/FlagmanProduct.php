<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Composer\InstalledVersions;
use Flagman\Alert\AlertStoreInterface;
use Switchyard\Kit\Product\ProductInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
final readonly class FlagmanProduct implements ProductInterface
{
    public const string MARK = '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="2" width="2.5" height="20" style="fill: var(--sy-text)"></rect><path d="M6.5 3h14l-3.5 5 3.5 5h-14z" style="fill: var(--sy-accent)"></path></svg>';

    public function __construct(
        private AlertStoreInterface $alerts,
        private TranslatorInterface $translator,
    ) {
    }

    public function id(): string
    {
        return 'flagman';
    }

    public function name(): string
    {
        return 'Flagman';
    }

    public function version(): string
    {
        return InstalledVersions::isInstalled('sevj/flagman') ? (InstalledVersions::getPrettyVersion('sevj/flagman') ?? 'dev') : 'dev';
    }

    public function homeRoute(): string
    {
        return 'flagman_alerts';
    }

    public function mark(): string
    {
        return self::MARK;
    }

    public function summary(): ?string
    {
        return $this->tagline();
    }

    public function tagline(): ?string
    {
        try {
            $counts = $this->alerts->openCounts();
        } catch (\Throwable) {
            return null;
        }
        $open = $counts['critical'] + $counts['warning'] + $counts['info'];

        return 0 === $open
            ? $this->translator->trans('suite.summary.none', [], 'flagman')
            : $this->translator->trans('suite.summary.open', ['%count%' => $open, '%critical%' => $counts['critical']], 'flagman');
    }
}

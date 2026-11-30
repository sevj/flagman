<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Flagman\Alert\AlertStoreInterface;
use Switchyard\Kit\Navigation\NavigationProviderInterface;
use Switchyard\Kit\Navigation\NavItem;
use Switchyard\Kit\Navigation\NavSection;
use Switchyard\Kit\Navigation\Tone;

/**
 * @internal
 */
final readonly class FlagmanNavigation implements NavigationProviderInterface
{
    public function __construct(
        private AlertStoreInterface $alerts,
    ) {
    }

    public function product(): string
    {
        return 'flagman';
    }

    public function sections(): array
    {
        $counts = $this->alerts->openCounts();
        $open = $counts['critical'] + $counts['warning'] + $counts['info'];

        return [
            new NavSection([
                new NavItem('nav.home', 'flagman_home', icon: 'grid', domain: 'flagman'),
                new NavItem('nav.alerts', 'flagman_alerts', icon: 'alert', domain: 'flagman', active: static fn (string $route): bool => str_starts_with($route, 'flagman_alert'), counter: $open > 0 ? $open : null, counterTone: $counts['critical'] > 0 ? Tone::Bad : ($counts['warning'] > 0 ? Tone::Warning : Tone::Info)),
                new NavItem('nav.rules', 'flagman_rules', icon: 'sliders', domain: 'flagman', active: static fn (string $route): bool => str_starts_with($route, 'flagman_rule')),
                new NavItem('nav.silences', 'flagman_silences', icon: 'pause', domain: 'flagman', active: static fn (string $route): bool => str_starts_with($route, 'flagman_silence')),
                new NavItem('nav.channels', 'flagman_channels', icon: 'swap', domain: 'flagman', active: static fn (string $route): bool => str_starts_with($route, 'flagman_channel')),
            ]),
        ];
    }
}

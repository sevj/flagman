<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Flagman\Alert\AlertStoreInterface;
use Switchyard\Kit\Attention\AttentionItem;
use Switchyard\Kit\Attention\AttentionProviderInterface;
use Switchyard\Kit\Navigation\Tone;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The critical alerts still open and not acknowledged, in the suite bar. Registered only with switchyard-kit 0.4.
 *
 * @internal
 */
final readonly class FlagmanAttention implements AttentionProviderInterface
{
    public function __construct(
        private AlertStoreInterface $alerts,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function product(): string
    {
        return 'flagman';
    }

    public function attention(): iterable
    {
        $critical = 0;
        foreach ($this->alerts->openAlerts() as $alert) {
            if ('critical' === $alert->severity->value && null === $alert->acknowledgedAt) {
                ++$critical;
            }
        }

        yield new AttentionItem(
            'critical_alerts',
            $this->translator->trans('suite.attention.critical', ['%count%' => $critical], 'flagman'),
            $critical,
            Tone::Bad,
            $this->urls->generate('flagman_alerts', ['severity' => 'critical']),
        );
    }
}

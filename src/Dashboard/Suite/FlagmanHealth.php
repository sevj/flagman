<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Flagman\Health\HealthCheck as FlagmanCheck;
use Flagman\Health\HealthChecks;
use Switchyard\Kit\Health\HealthCheck;
use Switchyard\Kit\Health\HealthCheckProviderInterface;
use Switchyard\Kit\Health\HealthStatus;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
final readonly class FlagmanHealth implements HealthCheckProviderInterface
{
    public function __construct(
        private HealthChecks $checks,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function product(): string
    {
        return 'flagman';
    }

    public function checks(): iterable
    {
        // A check about channels or silences leads to their screen; the others have none.
        foreach ($this->checks->all() as $check) {
            $url = match ($check->id) {
                'channels' => $this->urls->generate('flagman_channels'),
                'silences' => $this->urls->generate('flagman_silences'),
                default => null,
            };
            yield new HealthCheck(
                $check->id,
                $this->translator->trans('health.'.$check->id.'.label', [], 'flagman'),
                match ($check->status) {
                    FlagmanCheck::CRITICAL => HealthStatus::Critical,
                    FlagmanCheck::WARNING => HealthStatus::Warning,
                    FlagmanCheck::INFO => HealthStatus::Info,
                    default => HealthStatus::Ok,
                },
                $this->translator->trans($check->detail, $check->parameters, 'flagman'),
                $url,
            );
        }
    }
}

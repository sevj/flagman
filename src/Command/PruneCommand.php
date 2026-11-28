<?php

declare(strict_types=1);

namespace Flagman\Command;

use Flagman\Storage\DbalStorage;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('flagman:prune', 'Delete the alerts resolved long ago, with their timeline and deliveries')]
final readonly class PruneCommand
{
    public function __construct(
        private DbalStorage $storage,
        private ClockInterface $clock,
        private int $retention,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Days a resolved alert is kept; the configured retention by default')] ?int $days = null,
    ): int {
        $before = $this->clock->now()->modify(\sprintf('-%d days', max(1, $days ?? $this->retention)));
        $alerts = $this->storage->pruneAlerts($before);
        $tests = $this->storage->pruneDeliveries($before);

        $io->success(\sprintf('%d resolved alert%s and %d test deliver%s deleted.', $alerts, 1 === $alerts ? '' : 's', $tests, 1 === $tests ? 'y' : 'ies'));

        return Command::SUCCESS;
    }
}

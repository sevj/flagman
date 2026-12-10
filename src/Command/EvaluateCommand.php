<?php

declare(strict_types=1);

namespace Flagman\Command;

use Flagman\Digest\Digests;
use Flagman\Evaluation\Evaluator;
use Flagman\Notification\Retries;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('flagman:evaluate', 'Evaluate the states, the windows and the automatic resolution of alerts (run it every minute)')]
final readonly class EvaluateCommand
{
    public function __construct(private Evaluator $evaluator, private Retries $retries, private Digests $digests)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $this->evaluator->tick();
        $retried = $this->retries->run() + $this->digests->retryDue();
        $digests = $this->digests->sendDue();
        $io->writeln(match (true) {
            0 === $retried && 0 === $digests => 'Evaluated.',
            0 === $digests => \sprintf('Evaluated, %d send(s) tried again.', $retried),
            default => \sprintf('Evaluated, %d send(s) tried again, %d digest(s) sent.', $retried, $digests),
        }, SymfonyStyle::VERBOSITY_VERBOSE);

        return Command::SUCCESS;
    }
}

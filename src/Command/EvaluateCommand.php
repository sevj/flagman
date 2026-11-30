<?php

declare(strict_types=1);

namespace Flagman\Command;

use Flagman\Evaluation\Evaluator;
use Flagman\Notification\Retries;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('flagman:evaluate', 'Evaluate the states, the windows and the automatic resolution of alerts (run it every minute)')]
final readonly class EvaluateCommand
{
    public function __construct(private Evaluator $evaluator, private Retries $retries)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $this->evaluator->tick();
        $retried = $this->retries->run();
        $io->writeln(0 === $retried ? 'Evaluated.' : \sprintf('Evaluated, %d send(s) tried again.', $retried), SymfonyStyle::VERBOSITY_VERBOSE);

        return Command::SUCCESS;
    }
}

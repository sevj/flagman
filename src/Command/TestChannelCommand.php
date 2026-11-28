<?php

declare(strict_types=1);

namespace Flagman\Command;

use Flagman\Notification\Channels;
use Flagman\Notification\Person;
use Flagman\Notification\TestMessage;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('flagman:channel:test', 'Send a test message on a channel, or by email to an address')]
final readonly class TestChannelCommand
{
    public function __construct(
        private TestMessage $test,
        private Channels $channels,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('A configured channel name, or "email:<address>"')] string $channel,
    ): int {
        $person = null;
        if (str_starts_with($channel, Channels::EMAIL.':')) {
            $person = new Person(substr($channel, \strlen(Channels::EMAIL) + 1), false);
            $channel = Channels::EMAIL;
        } elseif (!$this->channels->has($channel)) {
            $io->error(\sprintf('No channel is named "%s". Configured: %s.', $channel, implode(', ', $this->channels->names()) ?: 'none'));

            return Command::FAILURE;
        }

        $error = $this->test->send($channel, $person);
        if (null !== $error) {
            $io->error($error);

            return Command::FAILURE;
        }

        $io->success('Sent.');

        return Command::SUCCESS;
    }
}

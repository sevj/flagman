<?php

declare(strict_types=1);

namespace Flagman\Command;

use Flagman\Rule\Grouping;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Rule\RuleStoreInterface;
use Flagman\Signal\AlertTypeCatalog;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('flagman:rule:create', 'Create a rule, for scripts and first setups (the screens do the same)')]
final readonly class CreateRuleCommand
{
    public function __construct(
        private RuleStoreInterface $rules,
        private AlertTypeCatalog $catalog,
    ) {
    }

    /**
     * @param list<string> $role
     * @param list<string> $email
     * @param list<string> $channel
     * @param list<string> $filter
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The alert type, see the rules screen (fluxx.run.failed, switchyard.health.check…)')] string $type,
        #[Argument('The name of the rule')] string $name,
        #[Option('info, warning or critical; the type suggests one by default')] ?string $severity = null,
        #[Option('A role to notify: suite_admin, <product>:viewer or <product>:operator')] array $role = [],
        #[Option('An address to notify')] array $email = [],
        #[Option('A configured channel to notify')] array $channel = [],
        #[Option('A filter, attribute=value (repeat it for several values)')] array $filter = [],
        #[Option('Events: how many within the window open an alert')] int $count = 1,
        #[Option('Events: the window, in minutes')] int $window = 60,
        #[Option('States: how long the state lasts before an alert opens, in minutes')] int $duration = 0,
        #[Option('States with a measure: the threshold')] ?float $threshold = null,
        #[Option('One alert for the whole rule instead of one per subject')] bool $grouped = false,
        #[Option('Skip when a rule with this name already exists')] bool $ifMissing = false,
    ): int {
        $alertType = $this->catalog->get($type);
        if (null === $alertType) {
            $io->error(\sprintf('No installed product reports "%s". Known: %s.', $type, implode(', ', array_keys($this->catalog->all())) ?: 'none'));

            return Command::FAILURE;
        }
        foreach ($this->rules->allRules() as $existing) {
            if ($ifMissing && $existing->name === $name) {
                $io->note(\sprintf('The rule "%s" already exists.', $name));

                return Command::SUCCESS;
            }
        }

        $filters = [];
        foreach ($filter as $pair) {
            [$attribute, $value] = explode('=', $pair, 2) + [1 => ''];
            $filters[trim($attribute)][] = trim($value);
        }

        try {
            $rule = $this->rules->saveRule(new Rule(
                null,
                $name,
                $alertType->id,
                null === $severity ? $alertType->suggestedSeverity : Severity::from($severity),
                new Recipients([], [] === $role && [] === $email && [] === $channel ? [Recipients::SUITE_ADMIN] : $role, $email, $channel),
                $filters,
                $count,
                $window * 60,
                SignalKind::State === $alertType->kind ? $duration * 60 : 0,
                $threshold ?? $alertType->measure?->defaultThreshold,
                $grouped ? Grouping::Rule : Grouping::Subject,
                createdBy: 'flagman:rule:create',
            ));
        } catch (\ValueError|\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Rule %d "%s" created on %s.', $rule->id, $rule->name, $rule->alertType));

        return Command::SUCCESS;
    }
}

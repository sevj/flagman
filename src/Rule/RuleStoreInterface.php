<?php

declare(strict_types=1);

namespace Flagman\Rule;

interface RuleStoreInterface
{
    /**
     * @return list<Rule> by name
     */
    public function allRules(): array;

    /**
     * @return list<Rule> the enabled rules on this alert type
     */
    public function enabledRulesFor(string $alertType): array;

    /**
     * @return list<Rule>
     */
    public function enabledRules(): array;

    public function rule(int $id): ?Rule;

    public function saveRule(Rule $rule): Rule;

    public function deleteRule(int $id): void;
}

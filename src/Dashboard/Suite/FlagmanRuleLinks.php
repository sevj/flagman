<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Flagman\Dashboard\Access;
use Flagman\Signal\AlertTypeCatalog;
use Switchyard\Contracts\Signal\AlertRuleLinkInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The "Create an alert" link a product shows on one of its objects: the rule editor for that alert type, with the
 * object's attributes as filters. Nothing for a type Flagman does not know, or for a user who may not edit rules.
 * Registered only with a switchyard-contracts that has the interface.
 *
 * @internal
 */
final readonly class FlagmanRuleLinks implements AlertRuleLinkInterface
{
    public function __construct(
        private AlertTypeCatalog $catalog,
        private Access $access,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function newRuleUrl(string $alertType, array $attributes = []): ?string
    {
        if (null === $this->catalog->get($alertType) || !$this->access->can(Access::ADMIN)) {
            return null;
        }

        // The editor keeps only the attributes the type declares.
        $filters = array_map(static fn (string $value): array => [$value], $attributes);

        return $this->urls->generate('flagman_rule_new', ['type' => $alertType] + ([] === $filters ? [] : ['filters' => $filters]));
    }
}

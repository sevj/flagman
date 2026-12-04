<?php

declare(strict_types=1);

namespace Flagman\Signal;

use Switchyard\Contracts\Signal\AlertType;
use Switchyard\Contracts\Signal\AlertTypeProviderInterface;

final class AlertTypeCatalog
{
    /**
     * @var array<string, AlertType>|null
     */
    private ?array $types = null;

    /**
     * @param iterable<AlertTypeProviderInterface> $providers
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly ?SuiteHealthSignals $health = null,
    ) {
    }

    /**
     * @return array<string, AlertType> keyed by id, sorted by id
     */
    public function all(): array
    {
        if (null === $this->types) {
            $types = [];
            foreach ($this->providers as $provider) {
                foreach ($provider->alertTypes() as $type) {
                    $types[$type->id] = $type;
                }
            }
            ksort($types);
            $this->types = $types;
        }

        return $this->types;
    }

    public function get(string $id): ?AlertType
    {
        return $this->all()[$id] ?? null;
    }

    /**
     * The type with every choice its attributes offer, for the rule editor: those of the health checks cost
     * running them.
     */
    public function withChoices(string $id): ?AlertType
    {
        return SuiteHealthSignals::TYPE === $id && null !== $this->health ? $this->health->typeWithChecks() : $this->get($id);
    }

    /**
     * @return array<string, list<AlertType>> keyed by product id
     */
    public function byProduct(): array
    {
        $products = [];
        foreach ($this->all() as $type) {
            $products[$type->product()][] = $type;
        }

        return $products;
    }

    public function reset(): void
    {
        $this->types = null;
    }
}

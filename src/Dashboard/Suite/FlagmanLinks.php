<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Flagman\Alert\Alert;
use Flagman\Alert\AlertBatchInterface;
use Flagman\Alert\AlertStoreInterface;
use Flagman\Rule\Rule;
use Flagman\Rule\RuleStoreInterface;
use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkKind;
use Switchyard\Contracts\Link\LinkProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;
use Switchyard\Contracts\Reference\ResolvedReference;
use Switchyard\Kit\Reference\ReferencePreloaderInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Flagman's links (links.md, section 3): each enabled rule watches the signals of a product, or of one object
 * when its filter names exactly one (a source, a workflow, a job). "flagman:rule:<id>" resolves to the rule and
 * "flagman:alert:<id>" to the alert, without asking who is looking: the page checks access.
 *
 * @internal
 */
final class FlagmanLinks implements LinkProviderInterface, ObjectReferenceResolverInterface, ReferencePreloaderInterface, ResetInterface
{
    public const string PRODUCT = 'flagman';

    /** The filter attribute that names one object, and that object's type, by product. */
    private const array OBJECTS = [
        'tollbooth' => ['source', 'source'],
        'fluxx' => ['workflow', 'workflow'],
        'headway' => ['job', 'job'],
    ];

    /** @var array<int, Alert|false> the alerts read ahead, false for one that is gone */
    private array $alertsRead = [];

    /** @var array<int, Rule>|null the rules, once several references were announced */
    private ?array $rulesRead = null;

    public function __construct(
        private readonly RuleStoreInterface $rules,
        private readonly UrlGeneratorInterface $urls,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?AlertStoreInterface $alerts = null,
    ) {
    }

    public function links(): iterable
    {
        try {
            $rules = $this->rules->enabledRules();
        } catch (\Throwable $exception) {
            $this->logger?->warning('Flagman could not read its rules for the suite\'s links: {message}', ['message' => $exception->getMessage()]);

            return;
        }

        foreach ($rules as $rule) {
            if (null === $rule->id) {
                continue;
            }
            $product = explode('.', $rule->alertType, 2)[0];
            yield new Link(self::rule($rule->id), self::watched($product, $rule->filters), LinkKind::Watches, self::PRODUCT, $rule->name);
        }
    }

    public function preload(array $references): void
    {
        $alerts = [];
        $named = false;
        foreach ($references as $reference) {
            if (self::PRODUCT !== $reference->product || 1 !== preg_match('/^\d+$/', $reference->id)) {
                continue;
            }
            $named = true;
            if ('alert' === $reference->type && !isset($this->alertsRead[(int) $reference->id])) {
                $alerts[] = (int) $reference->id;
            }
        }
        if ($named && null === $this->rulesRead) {
            $this->rulesRead = [];
            foreach ($this->rules->allRules() as $rule) {
                $this->rulesRead[(int) $rule->id] = $rule;
            }
        }
        if ([] !== $alerts && $this->alerts instanceof AlertBatchInterface) {
            $this->alertsRead += $this->alerts->alertsById($alerts) + array_fill_keys($alerts, false);
        }
    }

    public function reset(): void
    {
        $this->alertsRead = [];
        $this->rulesRead = null;
    }

    public function resolve(ObjectReference $reference): ?ResolvedReference
    {
        if (self::PRODUCT !== $reference->product || 1 !== preg_match('/^\d+$/', $reference->id)) {
            return null;
        }
        if ('alert' === $reference->type) {
            $alert = $this->alertsRead[(int) $reference->id] ?? $this->alerts?->alert((int) $reference->id);
            if (null === $alert || false === $alert) {
                return null;
            }
            // Named as its page is: after its rule, or its alert type once the rule is gone.
            $name = $this->readRule($alert->ruleId)->name ?? $alert->alertType;

            return new ResolvedReference($reference, $this->urls->generate('flagman_alert', ['id' => $alert->id]), 'Flagman · '.$name);
        }
        if ('rule' !== $reference->type) {
            return null;
        }
        $rule = $this->readRule((int) $reference->id);

        return null === $rule ? null : new ResolvedReference($reference, $this->urls->generate('flagman_rule', ['id' => $rule->id]), 'Flagman · '.$rule->name);
    }

    private function readRule(int $id): ?Rule
    {
        return null === $this->rulesRead ? $this->rules->rule($id) : $this->rulesRead[$id] ?? null;
    }

    public static function rule(int $id): LinkEnd
    {
        return LinkEnd::fromString('flagman:rule:'.$id);
    }

    /**
     * @param array<string, list<string>> $filters
     */
    private static function watched(string $product, array $filters): LinkEnd
    {
        [$attribute, $type] = self::OBJECTS[$product] ?? [null, null];
        $values = null === $attribute ? [] : ($filters[$attribute] ?? []);

        return 1 === \count($values) && 1 === preg_match('/^\S+$/', $values[0])
            ? LinkEnd::object(new ObjectReference($product, (string) $type, $values[0]))
            : LinkEnd::product($product);
    }
}

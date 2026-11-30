<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Flagman\Alert\AlertStoreInterface;
use Flagman\Rule\RuleStoreInterface;
use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkKind;
use Switchyard\Contracts\Link\LinkProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;
use Switchyard\Contracts\Reference\ResolvedReference;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Flagman's links (links.md, section 3): each enabled rule watches the signals of a product, or of one object
 * when its filter names exactly one (a source, a workflow, a job). "flagman:rule:<id>" resolves to the rule and
 * "flagman:alert:<id>" to the alert, without asking who is looking: the page checks access.
 *
 * @internal
 */
final readonly class FlagmanLinks implements LinkProviderInterface, ObjectReferenceResolverInterface
{
    public const string PRODUCT = 'flagman';

    /** The filter attribute that names one object, and that object's type, by product. */
    private const array OBJECTS = [
        'tollbooth' => ['source', 'source'],
        'fluxx' => ['workflow', 'workflow'],
        'headway' => ['job', 'job'],
    ];

    public function __construct(
        private RuleStoreInterface $rules,
        private UrlGeneratorInterface $urls,
        private ?LoggerInterface $logger = null,
        private ?AlertStoreInterface $alerts = null,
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

    public function resolve(ObjectReference $reference): ?ResolvedReference
    {
        if (self::PRODUCT !== $reference->product || 1 !== preg_match('/^\d+$/', $reference->id)) {
            return null;
        }
        if ('alert' === $reference->type) {
            $alert = $this->alerts?->alert((int) $reference->id);
            if (null === $alert) {
                return null;
            }
            // Named as its page is: after its rule, or its alert type once the rule is gone.
            $name = $this->rules->rule($alert->ruleId)->name ?? $alert->alertType;

            return new ResolvedReference($reference, $this->urls->generate('flagman_alert', ['id' => $alert->id]), 'Flagman · '.$name);
        }
        if ('rule' !== $reference->type) {
            return null;
        }
        $rule = $this->rules->rule((int) $reference->id);

        return null === $rule ? null : new ResolvedReference($reference, $this->urls->generate('flagman_rule', ['id' => $rule->id]), 'Flagman · '.$rule->name);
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

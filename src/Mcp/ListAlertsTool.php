<?php

declare(strict_types=1);

namespace Flagman\Mcp;

use Flagman\Alert\AlertFilter;
use Flagman\Alert\AlertStoreInterface;
use Flagman\Alert\Silences;
use Flagman\Rule\RuleStoreInterface;
use Psr\Clock\ClockInterface;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\AgentToolResult;
use Switchyard\Kit\Mcp\InputSchema;
use Switchyard\Kit\Mcp\Markdown;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The alerts the alerts screen lists: the open ones worst first, then those resolved in the window.
 *
 * @internal
 */
final readonly class ListAlertsTool implements AgentToolInterface
{
    public function __construct(
        private AlertStoreInterface $alerts,
        private RuleStoreInterface $rules,
        private Silences $silences,
        private UrlGeneratorInterface $urls,
        private ClockInterface $clock,
    ) {
    }

    public function definition(): AgentTool
    {
        return new AgentTool(
            'flagman_list_alerts',
            'Flagman alerts',
            'The alerts Flagman raised: the open and acknowledged ones, worst severity first, and with state "all" those resolved in the window too. Each with its severity, the product and the object it is about (a reference), the rule that raised it, its last message, how many signals it grouped and whether a silence hides it. Use it to see what is wrong now; then flagman_get_alert for an alert\'s timeline and where to look next.',
            new InputSchema()
                ->enum('state', ['open', 'all'], 'Open and acknowledged alerts only (default), or also those resolved in the window.')
                ->enum('severity', array_map(static fn (Severity $severity): string => $severity->value, Severity::cases()), 'Only the alerts of this severity.')
                ->string('product', 'Only the alerts about this product, by id ("fluxx").')
                ->string('search', 'Only the alerts whose message or subject contains this text.')
                ->period()
                ->limit(),
            'flagman',
        );
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        $period = $arguments->period();
        $all = 'all' === $arguments->string('state');
        $found = $this->alerts->searchAlerts(new AlertFilter(
            open: true,
            resolvedSince: $all ? $period->from : null,
            severity: Severity::tryFrom($arguments->string('severity') ?? ''),
            product: $arguments->string('product'),
            text: $arguments->string('search') ?? '',
            limit: $arguments->limit(),
        ));
        $now = $this->clock->now();
        $silenced = $this->silences->coveringEach($found, $now);
        $names = [];

        $rows = [];
        $data = [];
        foreach ($found as $i => $alert) {
            $rule = $names[$alert->ruleId] ??= $this->rules->rule($alert->ruleId)?->name;
            $url = $context->absolute($this->urls->generate('flagman_alert', ['id' => $alert->id]));
            $silence = $silenced[$i] ?? null;
            $rows[] = [
                Markdown::link('#'.$alert->id, $url),
                $alert->severity->value,
                $alert->state->value.(null === $silence ? '' : ', silenced'),
                Markdown::cell($alert->product),
                Markdown::reference($alert->subject),
                Markdown::cell($alert->lastMessage),
                (string) $alert->count,
                AlertText::time($alert->openedAt),
            ];
            $data[] = AlertText::of($alert, $rule, $url) + ['silenced_until' => $silence?->endsAt->format(\DATE_ATOM)];
        }

        $open = \count(array_filter($found, static fn ($alert): bool => $alert->state->isOpen()));
        $text = [] === $rows
            ? ($all ? \sprintf('No alert open, nor resolved in %s.', $period->describe()) : 'No alert open.')
            : \sprintf("%d alerts open%s.\n\n%s", $open, $all ? \sprintf(', %d resolved in %s', \count($found) - $open, $period->describe()) : '', Markdown::table(['Alert', 'Severity', 'State', 'Product', 'About', 'Last message', 'Signals', 'Opened (UTC)'], $rows));

        return new AgentToolResult($text, ['open' => $open, 'alerts' => $data]);
    }
}

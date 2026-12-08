<?php

declare(strict_types=1);

namespace Flagman\Mcp;

use Flagman\Alert\AlertStoreInterface;
use Flagman\Alert\Silence;
use Flagman\Alert\SilenceScope;
use Flagman\Alert\SilenceStoreInterface;
use Flagman\Rule\RuleStoreInterface;
use Psr\Clock\ClockInterface;
use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\AgentToolResult;
use Switchyard\Kit\Mcp\InputSchema;
use Switchyard\Kit\Mcp\Markdown;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The silences in force and the open alerts each one hides.
 *
 * @internal
 */
final readonly class ListSilencesTool implements AgentToolInterface
{
    public function __construct(
        private SilenceStoreInterface $silences,
        private AlertStoreInterface $alerts,
        private RuleStoreInterface $rules,
        private UrlGeneratorInterface $urls,
        private ClockInterface $clock,
    ) {
    }

    public function definition(): AgentTool
    {
        return new AgentTool(
            'flagman_list_silences',
            'Flagman silences',
            'The silences in force: what each one covers (every alert, one rule, or one alert), until when, who set it and why, and the open alerts it hides right now. Use it when an alert seems to go unnoticed, or before saying nothing is wrong: a silenced alert notifies nobody.',
            new InputSchema(),
            'flagman',
        );
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        $now = $this->clock->now();
        $open = $this->alerts->openAlerts();
        $rows = [];
        $data = [];
        foreach ($this->silences->activeSilences($now) as $silence) {
            $hidden = array_values(array_filter($open, static fn ($alert): bool => $silence->covers($alert, $now)));
            $covers = $this->covers($silence);
            $rows[] = [
                $covers,
                AlertText::time($silence->endsAt),
                Markdown::cell($silence->createdBy),
                Markdown::cell($silence->reason),
                [] === $hidden ? 'none' : implode(', ', array_map(static fn ($alert): string => 'flagman:alert:'.$alert->id, $hidden)),
            ];
            $data[] = [
                'id' => $silence->id,
                'scope' => $silence->scope->value,
                'covers' => $covers,
                'starts_at' => $silence->startsAt->format(\DATE_ATOM),
                'ends_at' => $silence->endsAt->format(\DATE_ATOM),
                'by' => $silence->createdBy,
                'reason' => $silence->reason,
                'hides' => array_map(static fn ($alert): string => 'flagman:alert:'.$alert->id, $hidden),
            ];
        }

        $text = [] === $rows
            ? 'No silence in force: every alert notifies.'
            : \sprintf("%d silences in force. [Flagman screen](%s)\n\n%s", \count($rows), $context->absolute($this->urls->generate('flagman_silences')), Markdown::table(['Covers', 'Until (UTC)', 'Set by', 'Reason', 'Hides now'], $rows));

        return new AgentToolResult($text, ['silences' => $data]);
    }

    private function covers(Silence $silence): string
    {
        return match ($silence->scope) {
            SilenceScope::Everything => 'every alert',
            SilenceScope::Rule => \sprintf('the rule "%s"', $this->rules->rule((int) $silence->target)->name ?? $silence->target),
            SilenceScope::Alert => 'flagman:alert:'.$silence->target,
        };
    }
}

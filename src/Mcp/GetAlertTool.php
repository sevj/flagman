<?php

declare(strict_types=1);

namespace Flagman\Mcp;

use Flagman\Alert\AlertStoreInterface;
use Flagman\Alert\Entry;
use Flagman\Alert\Silences;
use Flagman\Rule\RuleStoreInterface;
use Psr\Clock\ClockInterface;
use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolFailure;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\AgentToolResult;
use Switchyard\Kit\Mcp\InputSchema;
use Switchyard\Kit\Mcp\Markdown;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * One alert as its screen shows it: the rule, the object it is about, its timeline, the silence over it.
 *
 * @internal
 */
final readonly class GetAlertTool implements AgentToolInterface
{
    private const int ENTRIES = 30;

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
            'flagman_get_alert',
            'Flagman alert',
            'One alert: its state and severity, the rule that raised it and what the rule watches, the object it is about as a reference and the tool to follow it with, who acknowledged or resolved it, the silence that hides it, and its timeline (the signals it grouped, newest first, with the object each one was about when the alert groups several). Use it after flagman_list_alerts to go from an alert to its cause.',
            new InputSchema()->string('alert', 'The alert, by its reference "flagman:alert:<id>" or its number, as flagman_list_alerts gives it.', true),
            'flagman',
        );
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        $id = $arguments->requiredString('alert');
        $id = str_starts_with($id, 'flagman:alert:') ? substr($id, \strlen('flagman:alert:')) : ltrim($id, '#');
        if (1 !== preg_match('/^\d{1,18}$/', $id)) {
            throw new AgentToolFailure('An alert is named by its number or its reference "flagman:alert:<id>", as flagman_list_alerts gives it.');
        }
        $alert = $this->alerts->alert((int) $id) ?? throw new AgentToolFailure(\sprintf('No alert %s: resolved alerts are pruned after a while. flagman_list_alerts with state "all" gives those kept.', $id));

        $rule = $this->rules->rule($alert->ruleId);
        $url = $context->absolute($this->urls->generate('flagman_alert', ['id' => $alert->id]));
        $silence = $this->silences->covering($alert, $this->clock->now());
        $lines = [
            \sprintf('# Alert #%d, %s, %s: %s', $alert->id, $alert->severity->value, $alert->state->value, Markdown::cell($alert->lastMessage, 400)),
            '',
            \sprintf('About %s, in %s (%s). Opened %s UTC, last signal %s UTC, %d signals. [Flagman screen](%s)', Markdown::reference($alert->subject), $alert->product, $alert->alertType, AlertText::time($alert->openedAt), AlertText::time($alert->lastSeenAt), $alert->count, $url),
            '',
            'To look at what it is about: '.AlertText::follow($alert->subject).'.',
        ];
        if (null !== $rule) {
            $lines[] = '';
            $lines[] = \sprintf(
                'Raised by the rule "%s": %s %s signal%s%s within %s%s.',
                Markdown::cell($rule->name),
                1 === $rule->count ? 'one' : 'at least '.$rule->count,
                $rule->alertType,
                1 === $rule->count ? '' : 's',
                null === $rule->threshold ? '' : ' over '.$rule->threshold,
                self::seconds($rule->window),
                0 === $rule->duration ? '' : ', held for '.self::seconds($rule->duration),
            );
        }
        if (null !== $alert->acknowledgedAt) {
            $lines[] = \sprintf('Acknowledged %s UTC by %s%s.', AlertText::time($alert->acknowledgedAt), $alert->acknowledgedBy ?? 'someone', null === $alert->acknowledgeNote ? '' : ': "'.Markdown::cell($alert->acknowledgeNote).'"');
        }
        if (null !== $alert->resolvedAt) {
            $lines[] = \sprintf('Resolved %s UTC%s.', AlertText::time($alert->resolvedAt), null === $alert->resolvedBy ? ', on its own once the signals stopped' : ' by '.$alert->resolvedBy);
        }
        if (null !== $silence) {
            $lines[] = \sprintf('Silenced until %s UTC by %s: "%s". Nobody is notified meanwhile.', AlertText::time($silence->endsAt), $silence->createdBy, Markdown::cell($silence->reason));
        }

        $entries = $this->alerts->entries((int) $alert->id, self::ENTRIES);
        if ([] !== $entries) {
            $lines[] = '';
            $lines[] = '## Timeline, newest first';
            $lines[] = '';
            $lines[] = Markdown::table(['At (UTC)', 'What', 'About', 'Message', 'By'], array_map(static fn (Entry $entry): array => [
                AlertText::time($entry->at),
                $entry->kind->value,
                null === $entry->subject ? '' : Markdown::reference($entry->subject),
                Markdown::cell($entry->message),
                Markdown::cell($entry->actor),
            ], $entries));
        }

        return new AgentToolResult(implode("\n", $lines), AlertText::of($alert, $rule?->name, $url) + [
            'follow_with' => AlertText::follow($alert->subject),
            'attributes' => $alert->attributes,
            'silence' => null === $silence ? null : ['until' => $silence->endsAt->format(\DATE_ATOM), 'by' => $silence->createdBy, 'reason' => $silence->reason],
            'timeline' => array_map(static fn (Entry $entry): array => ['at' => $entry->at->format(\DATE_ATOM), 'kind' => $entry->kind->value, 'subject' => $entry->subject, 'message' => $entry->message, 'actor' => $entry->actor], $entries),
        ]);
    }

    private static function seconds(int $seconds): string
    {
        return match (true) {
            0 === $seconds % 86400 && $seconds > 0 => ($seconds / 86400).' d',
            0 === $seconds % 3600 && $seconds > 0 => ($seconds / 3600).' h',
            0 === $seconds % 60 && $seconds > 0 => ($seconds / 60).' min',
            default => $seconds.' s',
        };
    }
}

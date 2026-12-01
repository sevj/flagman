<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Flagman\Alert\AlertFilter;
use Flagman\Alert\AlertStoreInterface;
use Flagman\Dashboard\Access;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Kit\Activity\ActivityEntry;
use Switchyard\Kit\Activity\ActivityProviderInterface;
use Switchyard\Kit\Navigation\Tone;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Flagman's part of the suite's activity (switchyard-kit): the alerts that fired over the last week, and those
 * resolved since, each as the subject of its line. An alert stays on its own line: it is folded into nothing until
 * signals name their object (caused-work.md, decision 6).
 *
 * @internal
 */
final readonly class FlagmanActivity implements ActivityProviderInterface
{
    public const string WINDOW = '-7 days';

    public function __construct(
        private AlertStoreInterface $alerts,
        private Access $access,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function product(): string
    {
        return 'flagman';
    }

    public function recent(int $limit): iterable
    {
        if ($limit < 1 || !$this->access->can(Access::VIEW)) {
            return [];
        }

        $entries = [];
        foreach ($this->alerts->searchAlerts(new AlertFilter(true, new \DateTimeImmutable(self::WINDOW), limit: $limit)) as $alert) {
            if (null === $alert->id) {
                continue;
            }
            $url = $this->urls->generate('flagman_alert', ['id' => $alert->id]);
            $subject = new ObjectReference('flagman', 'alert', (string) $alert->id);
            $about = ['%product%' => ucfirst($alert->product), '%message%' => $alert->lastMessage];
            $entries[] = new ActivityEntry(
                $alert->openedAt,
                $this->translator->trans('suite.activity.fired', $about, 'flagman'),
                match ($alert->severity->value) {
                    'critical' => Tone::Bad,
                    'warning' => Tone::Warning,
                    default => Tone::Info,
                },
                $url,
                subject: $subject,
            );
            if (null !== $alert->resolvedAt) {
                $entries[] = new ActivityEntry($alert->resolvedAt, $this->translator->trans('suite.activity.resolved', $about, 'flagman'), Tone::Ok, $url, $alert->resolvedBy, $subject);
            }
        }
        usort($entries, static fn (ActivityEntry $a, ActivityEntry $b): int => $b->at <=> $a->at);

        return \array_slice($entries, 0, $limit);
    }
}

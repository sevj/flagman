<?php

declare(strict_types=1);

namespace Flagman\Alert;

/**
 * The alerts about one object of another product, for that object's page. Apart from AlertStoreInterface so a
 * host's own alert store keeps working without it.
 *
 * @internal
 */
interface AlertsAboutInterface
{
    /**
     * @param string $subject an object reference as the signals give it ("fluxx:step:42/notify"), matched exactly
     *
     * @return list<int> the ids of the alerts, open or resolved, whose subject it is or that received a signal
     *                   about it, the latest opened first
     */
    public function alertsAbout(string $subject, int $limit): array;

    /**
     * The same for several objects at once.
     *
     * @param list<string> $subjects
     *
     * @return array<string, list<int>> by subject, those without alert left out
     */
    public function alertsAboutEach(array $subjects, int $limit): array;
}

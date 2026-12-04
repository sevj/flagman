<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Flagman\Alert\AlertsAboutInterface;
use Switchyard\Contracts\Correlation\CausedObjectsProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Kit\Correlation\CausedObjectsBatchInterface;

/**
 * The alerts another product's object raised (a Fluxx step, a Headway execution, a Tollbooth call), for that
 * object's page: those it is the subject of, and the grouped ones that received a signal about it. The object is
 * matched as the signals named it, never interpreted: each product asks for its own objects.
 *
 * @internal
 */
final readonly class FlagmanCausedAlerts implements CausedObjectsProviderInterface, CausedObjectsBatchInterface
{
    public function __construct(private AlertsAboutInterface $alerts)
    {
    }

    public function causedBy(ObjectReference $cause, int $limit = 20): array
    {
        return $this->causedByEach([$cause], $limit)[(string) $cause] ?? [];
    }

    public function causedByEach(array $causes, int $limit = 20): array
    {
        return array_map(
            static fn (array $ids): array => array_map(static fn (int $id): ObjectReference => new ObjectReference(FlagmanLinks::PRODUCT, 'alert', (string) $id), $ids),
            $this->alerts->alertsAboutEach(array_map(strval(...), $causes), $limit),
        );
    }
}

<?php

declare(strict_types=1);

namespace Flagman\Alert;

final readonly class Silences
{
    public function __construct(private SilenceStoreInterface $store)
    {
    }

    public function covering(Alert $alert, \DateTimeImmutable $at): ?Silence
    {
        return $this->coveringEach([$alert], $at)[0] ?? null;
    }

    /**
     * @param array<int, Alert> $alerts
     *
     * @return array<int, Silence> under the key of the alert, the silences read once for all of them
     */
    public function coveringEach(array $alerts, \DateTimeImmutable $at): array
    {
        if ([] === $alerts) {
            return [];
        }

        $silences = $this->store->activeSilences($at);
        $covering = [];
        foreach ($alerts as $i => $alert) {
            $silence = array_find($silences, static fn (Silence $silence): bool => $silence->covers($alert, $at));
            if (null !== $silence) {
                $covering[$i] = $silence;
            }
        }

        return $covering;
    }
}

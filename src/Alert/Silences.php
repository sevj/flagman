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
        foreach ($this->store->activeSilences($at) as $silence) {
            if ($silence->covers($alert, $at)) {
                return $silence;
            }
        }

        return null;
    }
}

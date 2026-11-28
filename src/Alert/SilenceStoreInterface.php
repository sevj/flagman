<?php

declare(strict_types=1);

namespace Flagman\Alert;

interface SilenceStoreInterface
{
    /**
     * @return list<Silence> the silences active at this time
     */
    public function activeSilences(\DateTimeImmutable $at): array;

    /**
     * @return list<Silence> ended or expired since then, newest first
     */
    public function pastSilences(\DateTimeImmutable $since, \DateTimeImmutable $now): array;

    public function silence(int $id): ?Silence;

    public function saveSilence(Silence $silence): Silence;
}

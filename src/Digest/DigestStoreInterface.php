<?php

declare(strict_types=1);

namespace Flagman\Digest;

use Flagman\Notification\Delivery;

interface DigestStoreInterface
{
    /**
     * @return list<Digest> by name
     */
    public function allDigests(): array;

    /**
     * @return list<Digest>
     */
    public function enabledDigests(): array;

    public function digest(int $id): ?Digest;

    public function saveDigest(Digest $digest): Digest;

    public function deleteDigest(int $id): void;

    /**
     * Records that the digest's due time $dueAt was handled.
     */
    public function markDigestDue(int $id, \DateTimeImmutable $dueAt): void;

    /**
     * @return list<Delivery> the sends of digests waiting for another try, due by $now
     */
    public function dueDigestRetries(\DateTimeImmutable $now, int $limit = 50): array;

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<Delivery>> digest id => its sends for its last due time, latest first
     */
    public function lastDigestSends(array $ids): array;
}

<?php

declare(strict_types=1);

namespace Flagman\Notification;

interface DeliveryLogInterface
{
    public function recordDelivery(Delivery $delivery): void;

    /**
     * @return list<Delivery> newest first
     */
    public function deliveriesForAlert(int $alertId): array;

    /**
     * @return list<Delivery> the last deliveries attempted on a channel, newest first (skipped ones excluded)
     */
    public function lastOnChannel(string $channel, int $limit = 3): array;

    public function countDeliveriesSince(\DateTimeImmutable $since, ?DeliveryStatus $status = null): int;

    public function pruneDeliveries(\DateTimeImmutable $before): int;
}

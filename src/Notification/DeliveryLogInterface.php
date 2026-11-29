<?php

declare(strict_types=1);

namespace Flagman\Notification;

interface DeliveryLogInterface
{
    public function recordDelivery(Delivery $delivery): void;

    /**
     * Saves another try of a recorded delivery (one with an id).
     */
    public function updateDelivery(Delivery $delivery): void;

    /**
     * @return list<Delivery> the deliveries waiting for another try that is due, oldest first
     */
    public function dueRetries(\DateTimeImmutable $now, int $limit = 50): array;

    /**
     * @return list<Delivery> newest first
     */
    public function deliveriesForAlert(int $alertId): array;

    /**
     * @return list<Delivery> the last deliveries attempted on a channel, newest first (skipped ones excluded)
     */
    public function lastOnChannel(string $channel, int $limit = 3): array;

    /**
     * @param DeliveryStatus|null $status null for every attempted send (sent, failed or retrying)
     */
    public function countDeliveriesSince(\DateTimeImmutable $since, ?DeliveryStatus $status = null, ?string $channel = null): int;

    public function pruneDeliveries(\DateTimeImmutable $before): int;
}

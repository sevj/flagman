<?php

declare(strict_types=1);

namespace Flagman\Alert;

interface AlertStoreInterface
{
    public function alert(int $id): ?Alert;

    public function openByKey(string $key): ?Alert;

    /**
     * @return list<Alert> open and acknowledged alerts
     */
    public function openAlerts(): array;

    /**
     * @return list<Alert> open alerts first, worst severity first, then resolved ones newest first
     */
    public function searchAlerts(AlertFilter $filter): array;

    /**
     * Inserts an alert, or returns null when an alert with the same key is already open (another worker
     * opened it first).
     */
    public function insertAlert(Alert $alert): ?Alert;

    public function updateAlert(Alert $alert): void;

    public function addEntry(Entry $entry): void;

    /**
     * @return list<Entry> newest first
     */
    public function entries(int $alertId, int $limit = 100): array;

    /**
     * @return array{critical: int, warning: int, info: int, acknowledged: int}
     */
    public function openCounts(): array;

    public function lastOfRule(int $ruleId): ?Alert;

    /**
     * @return list<array{at: \DateTimeImmutable, ruleId: int}> when each alert opened since then, and by which rule
     */
    public function openingsSince(\DateTimeImmutable $since): array;

    public function countResolvedSince(\DateTimeImmutable $since): int;

    public function pruneAlerts(\DateTimeImmutable $resolvedBefore): int;
}

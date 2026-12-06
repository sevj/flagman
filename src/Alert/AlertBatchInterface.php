<?php

declare(strict_types=1);

namespace Flagman\Alert;

/**
 * Several alerts in one read. Apart from AlertStoreInterface so a host's own alert store keeps working without it.
 *
 * @internal
 */
interface AlertBatchInterface
{
    /**
     * @param list<int> $ids
     *
     * @return array<int, Alert> by id, those that are gone left out
     */
    public function alertsById(array $ids): array;

    /**
     * @param list<int> $ruleIds
     *
     * @return array<int, Alert> the last alert each rule opened, by rule, the rules that opened none left out
     */
    public function lastOfRules(array $ruleIds): array;

    /**
     * The alerts opened between $from and $to, counted by hour in UTC with how many of them are critical: a day
     * hour by hour, without reading its rows.
     *
     * @return array<string, array{0: int, 1: int}> [count, critical] by hour, "Y-m-d H" in UTC
     */
    public function openedByHour(\DateTimeImmutable $from, \DateTimeImmutable $to): array;

    /**
     * @return list<Alert> the alerts resolved last, the latest first
     */
    public function lastResolved(int $limit): array;
}

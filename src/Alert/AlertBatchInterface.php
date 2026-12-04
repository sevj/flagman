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
}

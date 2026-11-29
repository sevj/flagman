<?php

declare(strict_types=1);

namespace Flagman\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Flagman\Alert\Alert;
use Flagman\Alert\AlertFilter;
use Flagman\Alert\AlertState;
use Flagman\Alert\AlertStoreInterface;
use Flagman\Alert\Entry;
use Flagman\Alert\EntryKind;
use Flagman\Alert\Silence;
use Flagman\Alert\SilenceScope;
use Flagman\Alert\SilenceStoreInterface;
use Flagman\Evaluation\PendingState;
use Flagman\Evaluation\PendingStateStoreInterface;
use Flagman\Evaluation\TickLogInterface;
use Flagman\Notification\Delivery;
use Flagman\Notification\DeliveryLogInterface;
use Flagman\Notification\DeliveryStatus;
use Flagman\Notification\Preference;
use Flagman\Notification\PreferenceStoreInterface;
use Flagman\Notification\Reason;
use Flagman\Rule\Grouping;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Rule\RuleStoreInterface;
use Flagman\Signal\EventLogInterface;
use Psr\Clock\ClockInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalEvent;
use Switchyard\Contracts\Signal\SignalKind;

/**
 * Every Flagman table, through DBAL only. Times are UTC strings, portable across PostgreSQL, MySQL and SQLite.
 */
final readonly class DbalStorage implements RuleStoreInterface, AlertStoreInterface, SilenceStoreInterface, EventLogInterface, PendingStateStoreInterface, TickLogInterface, DeliveryLogInterface, PreferenceStoreInterface
{
    private const string TIME = 'Y-m-d H:i:s';

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        private string $prefix = 'flagman_',
    ) {
    }

    // ------------------------------------------------------------------ rules

    public function allRules(): array
    {
        return $this->rules('ORDER BY name');
    }

    public function enabledRules(): array
    {
        return $this->rules('WHERE enabled = ? ORDER BY name', [true], [Types::BOOLEAN]);
    }

    public function enabledRulesFor(string $alertType): array
    {
        return $this->rules('WHERE enabled = ? AND alert_type = ? ORDER BY id', [true, $alertType], [Types::BOOLEAN, Types::STRING]);
    }

    public function rule(int $id): ?Rule
    {
        return $this->rules('WHERE id = ?', [$id])[0] ?? null;
    }

    public function saveRule(Rule $rule): Rule
    {
        $now = $this->clock->now();
        $values = [
            'name' => mb_substr($rule->name, 0, 190),
            'alert_type' => $rule->alertType,
            'severity' => $rule->severity->value,
            'recipients' => self::json($rule->recipients->toArray()),
            'filters' => self::json($rule->filters),
            'event_count' => $rule->count,
            'window_seconds' => $rule->window,
            'duration_seconds' => $rule->duration,
            'threshold' => $rule->threshold,
            'grouping' => $rule->grouping->value,
            'notify_resolved' => $rule->notifyResolved,
            'enabled' => $rule->enabled,
            'updated_at' => $this->time($now),
        ];
        $types = ['notify_resolved' => Types::BOOLEAN, 'enabled' => Types::BOOLEAN];

        if (null !== $rule->id) {
            $this->connection->update($this->table('rule'), $values, ['id' => $rule->id], $types);

            return $rule->withId($rule->id, $now);
        }

        $this->connection->insert($this->table('rule'), $values + [
            'created_by' => null === $rule->createdBy ? null : mb_substr($rule->createdBy, 0, 190),
            'created_at' => $this->time($rule->createdAt ?? $now),
        ], $types);

        return $rule->withId((int) $this->connection->lastInsertId(), $now);
    }

    public function deleteRule(int $id): void
    {
        $this->connection->delete($this->table('rule'), ['id' => $id]);
        $this->connection->delete($this->table('pending'), ['rule_id' => $id]);
    }

    // ------------------------------------------------------------------ alerts

    public function alert(int $id): ?Alert
    {
        return $this->alerts('WHERE id = ?', [$id])[0] ?? null;
    }

    public function openByKey(string $key): ?Alert
    {
        return $this->alerts('WHERE open_key = ?', [$key])[0] ?? null;
    }

    public function openAlerts(): array
    {
        return $this->alerts('WHERE open_key IS NOT NULL ORDER BY id');
    }

    public function searchAlerts(AlertFilter $filter): array
    {
        $where = [];
        $parameters = [];
        if ($filter->open && null !== $filter->resolvedSince) {
            $where[] = '(open_key IS NOT NULL OR resolved_at >= ?)';
            $parameters[] = $this->time($filter->resolvedSince);
        } elseif ($filter->open) {
            $where[] = 'open_key IS NOT NULL';
        } elseif (null !== $filter->resolvedSince) {
            $where[] = 'open_key IS NULL AND resolved_at >= ?';
            $parameters[] = $this->time($filter->resolvedSince);
        } else {
            $where[] = 'open_key IS NULL';
        }
        if (null !== $filter->severity) {
            $where[] = 'severity = ?';
            $parameters[] = $filter->severity->value;
        }
        if (null !== $filter->product) {
            $where[] = 'product = ?';
            $parameters[] = $filter->product;
        }
        if (null !== $filter->ruleId) {
            $where[] = 'rule_id = ?';
            $parameters[] = $filter->ruleId;
        }
        if ('' !== trim($filter->text)) {
            $where[] = '(LOWER(subject) LIKE ? OR LOWER(last_message) LIKE ? OR LOWER(alert_type) LIKE ?)';
            $like = '%'.mb_strtolower(trim($filter->text)).'%';
            array_push($parameters, $like, $like, $like);
        }

        $order = "CASE WHEN open_key IS NULL THEN 1 ELSE 0 END, CASE severity WHEN 'critical' THEN 0 WHEN 'warning' THEN 1 ELSE 2 END, COALESCE(resolved_at, last_seen_at) DESC";

        return $this->alerts(\sprintf('WHERE %s ORDER BY %s LIMIT %d', implode(' AND ', $where), $order, max(1, $filter->limit)), $parameters);
    }

    public function insertAlert(Alert $alert): ?Alert
    {
        try {
            $this->connection->insert($this->table('alert'), $this->alertRow($alert));
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        return $alert->withId((int) $this->connection->lastInsertId());
    }

    public function updateAlert(Alert $alert): void
    {
        if (null === $alert->id) {
            throw new \LogicException('Only a stored alert can be updated.');
        }

        $this->connection->update($this->table('alert'), $this->alertRow($alert), ['id' => $alert->id]);
    }

    public function addEntry(Entry $entry): void
    {
        $this->connection->insert($this->table('entry'), [
            'alert_id' => $entry->alertId,
            'kind' => $entry->kind->value,
            'at' => $this->time($entry->at),
            'message' => mb_substr($entry->message, 0, 2000),
            'actor' => null === $entry->actor ? null : mb_substr($entry->actor, 0, 190),
            'subject' => null === $entry->subject ? null : mb_substr($entry->subject, 0, 255),
        ]);
    }

    public function entries(int $alertId, int $limit = 100): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT * FROM %s WHERE alert_id = ? ORDER BY at DESC, id DESC LIMIT %d', $this->table('entry'), max(1, $limit)),
            [$alertId],
        );

        return array_map(fn (array $row): Entry => new Entry(
            self::int($row['alert_id']),
            EntryKind::from(self::str($row['kind'])),
            $this->date(self::str($row['at'])),
            self::str($row['message']),
            self::nstr($row['actor']),
            self::nstr($row['subject']),
        ), $rows);
    }

    public function openCounts(): array
    {
        $counts = ['critical' => 0, 'warning' => 0, 'info' => 0, 'acknowledged' => 0];
        $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT severity, state, COUNT(*) AS n FROM %s WHERE open_key IS NOT NULL GROUP BY severity, state', $this->table('alert')));
        foreach ($rows as $row) {
            $severity = self::str($row['severity']);
            if (isset($counts[$severity])) {
                $counts[$severity] += self::int($row['n']);
            }
            if (AlertState::Acknowledged->value === $row['state']) {
                $counts['acknowledged'] += self::int($row['n']);
            }
        }

        return $counts;
    }

    public function lastOfRule(int $ruleId): ?Alert
    {
        return $this->alerts('WHERE rule_id = ? ORDER BY opened_at DESC, id DESC LIMIT 1', [$ruleId])[0] ?? null;
    }

    public function openingsSince(\DateTimeImmutable $since): array
    {
        $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT opened_at, rule_id FROM %s WHERE opened_at >= ? ORDER BY opened_at', $this->table('alert')), [$this->time($since)]);

        return array_map(fn (array $row): array => ['at' => $this->date(self::str($row['opened_at'])), 'ruleId' => self::int($row['rule_id'])], $rows);
    }

    public function countResolvedSince(\DateTimeImmutable $since): int
    {
        return self::int($this->connection->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE resolved_at >= ?', $this->table('alert')), [$this->time($since)]));
    }

    public function pruneAlerts(\DateTimeImmutable $before): int
    {
        $old = \sprintf('SELECT id FROM %s WHERE open_key IS NULL AND resolved_at < ?', $this->table('alert'));
        $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE alert_id IN (%s)', $this->table('entry'), $old), [$this->time($before)]);
        $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE alert_id IN (%s)', $this->table('delivery'), $old), [$this->time($before)]);

        return (int) $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE open_key IS NULL AND resolved_at < ?', $this->table('alert')), [$this->time($before)]);
    }

    // ------------------------------------------------------------------ silences

    public function activeSilences(\DateTimeImmutable $at): array
    {
        $time = $this->time($at);

        return $this->silences('WHERE starts_at <= ? AND ends_at > ? AND (ended_at IS NULL OR ended_at > ?) ORDER BY ends_at', [$time, $time, $time]);
    }

    public function pastSilences(\DateTimeImmutable $since, \DateTimeImmutable $now): array
    {
        $time = $this->time($now);

        return $this->silences('WHERE (ends_at <= ? OR ended_at <= ?) AND starts_at >= ? ORDER BY starts_at DESC LIMIT 50', [$time, $time, $this->time($since)]);
    }

    public function silence(int $id): ?Silence
    {
        return $this->silences('WHERE id = ?', [$id])[0] ?? null;
    }

    public function saveSilence(Silence $silence): Silence
    {
        $values = [
            'scope' => $silence->scope->value,
            'target' => $silence->target,
            'starts_at' => $this->time($silence->startsAt),
            'ends_at' => $this->time($silence->endsAt),
            'reason' => mb_substr($silence->reason, 0, 500),
            'created_by' => mb_substr($silence->createdBy, 0, 190),
            'ended_at' => null === $silence->endedAt ? null : $this->time($silence->endedAt),
        ];
        if (null !== $silence->id) {
            $this->connection->update($this->table('silence'), $values, ['id' => $silence->id]);

            return $silence;
        }

        $this->connection->insert($this->table('silence'), $values);

        return $silence->withId((int) $this->connection->lastInsertId());
    }

    // ------------------------------------------------------------------ events

    public function recordEvent(SignalEvent $item): void
    {
        $this->connection->insert($this->table('event'), [
            'type' => $item->type,
            'subject' => mb_substr((string) $item->subject, 0, 255),
            'message' => mb_substr($item->message, 0, 2000),
            'attributes' => self::json($item->attributes),
            'occurred_at' => $this->time($item->occurredAt ?? $this->clock->now()),
        ]);
    }

    public function eventsSince(string $type, \DateTimeImmutable $since): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT * FROM %s WHERE type = ? AND occurred_at >= ? ORDER BY occurred_at, id', $this->table('event')),
            [$type, $this->time($since)],
        );

        return array_map(fn (array $row): SignalEvent => new SignalEvent(
            self::str($row['type']),
            ObjectReference::fromString(self::str($row['subject'])),
            self::str($row['message']),
            self::attributes(self::str($row['attributes'])),
            $this->date(self::str($row['occurred_at'])),
        ), $rows);
    }

    public function pruneEvents(\DateTimeImmutable $before): int
    {
        return (int) $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE occurred_at < ?', $this->table('event')), [$this->time($before)]);
    }

    // ------------------------------------------------------------------ pending states and ticks

    public function pendingOf(int $ruleId): array
    {
        $pending = [];
        foreach ($this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s WHERE rule_id = ?', $this->table('pending')), [$ruleId]) as $row) {
            $key = self::str($row['alert_key']);
            $pending[$key] = new PendingState($key, self::int($row['rule_id']), $this->date(self::str($row['since'])), $this->date(self::str($row['last_seen_at'])));
        }

        return $pending;
    }

    public function keepPending(PendingState $state): void
    {
        $values = ['rule_id' => $state->ruleId, 'since' => $this->time($state->since), 'last_seen_at' => $this->time($state->lastSeenAt)];
        if (0 === $this->connection->update($this->table('pending'), $values, ['alert_key' => $state->key])) {
            $this->connection->insert($this->table('pending'), ['alert_key' => $state->key] + $values);
        }
    }

    public function forgetPending(string $key): void
    {
        $this->connection->delete($this->table('pending'), ['alert_key' => $key]);
    }

    public function beat(\DateTimeImmutable $at): void
    {
        if (0 === $this->connection->update($this->table('meta'), ['value' => $this->time($at)], ['name' => 'tick'])) {
            $this->connection->insert($this->table('meta'), ['name' => 'tick', 'value' => $this->time($at)]);
        }
    }

    public function lastBeat(): ?\DateTimeImmutable
    {
        $value = $this->connection->fetchOne(\sprintf('SELECT value FROM %s WHERE name = ?', $this->table('meta')), ['tick']);

        return \is_string($value) ? $this->date($value) : null;
    }

    // ------------------------------------------------------------------ deliveries

    public function deliveriesForAlert(int $alertId): array
    {
        return $this->deliveries('WHERE alert_id = ? ORDER BY at DESC, id DESC', [$alertId]);
    }

    public function lastOnChannel(string $channel, int $limit = 3): array
    {
        return $this->deliveries(\sprintf('WHERE channel = ? AND status IN (?, ?, ?) ORDER BY at DESC, id DESC LIMIT %d', max(1, $limit)), [$channel, DeliveryStatus::Sent->value, DeliveryStatus::Failed->value, DeliveryStatus::Retrying->value]);
    }

    public function countDeliveriesSince(\DateTimeImmutable $since, ?DeliveryStatus $status = null, ?string $channel = null): int
    {
        $sql = \sprintf('SELECT COUNT(*) FROM %s WHERE at >= ?', $this->table('delivery'));
        $parameters = [$this->time($since)];
        if (null !== $channel) {
            $sql .= ' AND channel = ?';
            $parameters[] = $channel;
        }
        if (null === $status) {
            $sql .= ' AND status IN (?, ?, ?)';
            array_push($parameters, DeliveryStatus::Sent->value, DeliveryStatus::Failed->value, DeliveryStatus::Retrying->value);
        } else {
            $sql .= ' AND status = ?';
            $parameters[] = $status->value;
        }

        return self::int($this->connection->fetchOne($sql, $parameters));
    }

    public function pruneDeliveries(\DateTimeImmutable $before): int
    {
        return (int) $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE alert_id IS NULL AND at < ?', $this->table('delivery')), [$this->time($before)]);
    }

    // ------------------------------------------------------------------ preferences

    public function preferenceOf(string $email): Preference
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE email = ?', $this->table('preference')), [mb_strtolower($email)]);
        if (false === $row) {
            return new Preference($email);
        }

        return new Preference(
            $email,
            Severity::tryFrom(self::str($row['minimum'])) ?? Severity::Info,
            array_values(array_filter(explode(',', self::str($row['muted_products'])), static fn (string $product): bool => '' !== $product)),
        );
    }

    public function savePreference(Preference $preference): void
    {
        $email = mb_strtolower($preference->email);
        $values = ['minimum' => $preference->minimum->value, 'muted_products' => implode(',', $preference->mutedProducts)];
        if (0 === $this->connection->update($this->table('preference'), $values, ['email' => $email])) {
            $this->connection->insert($this->table('preference'), ['email' => $email] + $values);
        }
    }

    // ------------------------------------------------------------------ schema

    public function schema(): Schema
    {
        $schema = new Schema();
        $time = ['length' => 19];
        $optionalTime = ['length' => 19, 'notnull' => false];

        $rules = $schema->createTable($this->table('rule'));
        $rules->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $rules->addColumn('name', Types::STRING, ['length' => 190]);
        $rules->addColumn('alert_type', Types::STRING, ['length' => 190]);
        $rules->addColumn('severity', Types::STRING, ['length' => 10]);
        $rules->addColumn('recipients', Types::TEXT);
        $rules->addColumn('filters', Types::TEXT);
        $rules->addColumn('event_count', Types::INTEGER, ['default' => 1]);
        $rules->addColumn('window_seconds', Types::INTEGER, ['default' => 3600]);
        $rules->addColumn('duration_seconds', Types::INTEGER, ['default' => 0]);
        $rules->addColumn('threshold', Types::FLOAT, ['notnull' => false]);
        $rules->addColumn('grouping', Types::STRING, ['length' => 10]);
        $rules->addColumn('notify_resolved', Types::BOOLEAN, ['default' => true]);
        $rules->addColumn('enabled', Types::BOOLEAN, ['default' => true]);
        $rules->addColumn('created_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $rules->addColumn('created_at', Types::STRING, $time);
        $rules->addColumn('updated_at', Types::STRING, $time);
        $rules->setPrimaryKey(['id']);
        $rules->addIndex(['alert_type'], $this->table('rule').'_by_type');

        $alerts = $schema->createTable($this->table('alert'));
        $alerts->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $alerts->addColumn('rule_id', Types::INTEGER);
        $alerts->addColumn('alert_key', Types::STRING, ['length' => 300]);
        $alerts->addColumn('open_key', Types::STRING, ['length' => 300, 'notnull' => false]);
        $alerts->addColumn('alert_type', Types::STRING, ['length' => 190]);
        $alerts->addColumn('kind', Types::STRING, ['length' => 10]);
        $alerts->addColumn('product', Types::STRING, ['length' => 64]);
        $alerts->addColumn('subject', Types::STRING, ['length' => 255]);
        $alerts->addColumn('severity', Types::STRING, ['length' => 10]);
        $alerts->addColumn('state', Types::STRING, ['length' => 16]);
        $alerts->addColumn('occurrences', Types::INTEGER, ['default' => 1]);
        $alerts->addColumn('last_message', Types::TEXT);
        $alerts->addColumn('attributes', Types::TEXT);
        $alerts->addColumn('value', Types::FLOAT, ['notnull' => false]);
        $alerts->addColumn('first_seen_at', Types::STRING, $time);
        $alerts->addColumn('last_seen_at', Types::STRING, $time);
        $alerts->addColumn('opened_at', Types::STRING, $time);
        $alerts->addColumn('acknowledged_at', Types::STRING, $optionalTime);
        $alerts->addColumn('acknowledged_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $alerts->addColumn('acknowledge_note', Types::STRING, ['length' => 500, 'notnull' => false]);
        $alerts->addColumn('resolved_at', Types::STRING, $optionalTime);
        $alerts->addColumn('resolved_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $alerts->setPrimaryKey(['id']);
        $alerts->addUniqueIndex(['open_key'], $this->table('alert').'_open_key');
        $alerts->addIndex(['rule_id', 'opened_at'], $this->table('alert').'_by_rule');
        $alerts->addIndex(['resolved_at'], $this->table('alert').'_by_resolution');

        $entries = $schema->createTable($this->table('entry'));
        $entries->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $entries->addColumn('alert_id', Types::INTEGER);
        $entries->addColumn('kind', Types::STRING, ['length' => 16]);
        $entries->addColumn('at', Types::STRING, $time);
        $entries->addColumn('message', Types::TEXT);
        $entries->addColumn('actor', Types::STRING, ['length' => 190, 'notnull' => false]);
        $entries->addColumn('subject', Types::STRING, ['length' => 255, 'notnull' => false]);
        $entries->setPrimaryKey(['id']);
        $entries->addIndex(['alert_id', 'at'], $this->table('entry').'_by_alert');

        $events = $schema->createTable($this->table('event'));
        $events->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $events->addColumn('type', Types::STRING, ['length' => 190]);
        $events->addColumn('subject', Types::STRING, ['length' => 255]);
        $events->addColumn('message', Types::TEXT);
        $events->addColumn('attributes', Types::TEXT);
        $events->addColumn('occurred_at', Types::STRING, $time);
        $events->setPrimaryKey(['id']);
        $events->addIndex(['type', 'occurred_at'], $this->table('event').'_by_type');

        $pending = $schema->createTable($this->table('pending'));
        $pending->addColumn('alert_key', Types::STRING, ['length' => 300]);
        $pending->addColumn('rule_id', Types::INTEGER);
        $pending->addColumn('since', Types::STRING, $time);
        $pending->addColumn('last_seen_at', Types::STRING, $time);
        $pending->setPrimaryKey(['alert_key']);
        $pending->addIndex(['rule_id'], $this->table('pending').'_by_rule');

        $silences = $schema->createTable($this->table('silence'));
        $silences->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $silences->addColumn('scope', Types::STRING, ['length' => 10]);
        $silences->addColumn('target', Types::STRING, ['length' => 300, 'notnull' => false]);
        $silences->addColumn('starts_at', Types::STRING, $time);
        $silences->addColumn('ends_at', Types::STRING, $time);
        $silences->addColumn('reason', Types::STRING, ['length' => 500]);
        $silences->addColumn('created_by', Types::STRING, ['length' => 190]);
        $silences->addColumn('ended_at', Types::STRING, $optionalTime);
        $silences->setPrimaryKey(['id']);
        $silences->addIndex(['ends_at'], $this->table('silence').'_by_end');

        $deliveries = $schema->createTable($this->table('delivery'));
        $deliveries->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $deliveries->addColumn('alert_id', Types::INTEGER, ['notnull' => false]);
        $deliveries->addColumn('at', Types::STRING, $time);
        $deliveries->addColumn('reason', Types::STRING, ['length' => 10]);
        $deliveries->addColumn('channel', Types::STRING, ['length' => 64]);
        $deliveries->addColumn('recipient', Types::STRING, ['length' => 190]);
        $deliveries->addColumn('status', Types::STRING, ['length' => 20]);
        $deliveries->addColumn('attempts', Types::INTEGER, ['default' => 0]);
        $deliveries->addColumn('error', Types::STRING, ['length' => 500, 'notnull' => false]);
        $deliveries->addColumn('retry_at', Types::STRING, $optionalTime);
        $deliveries->setPrimaryKey(['id']);
        $deliveries->addIndex(['alert_id'], $this->table('delivery').'_by_alert');
        $deliveries->addIndex(['channel', 'at'], $this->table('delivery').'_by_channel');
        $deliveries->addIndex(['at'], $this->table('delivery').'_by_time');
        $deliveries->addIndex(['status', 'retry_at'], $this->table('delivery').'_retries');

        $preferences = $schema->createTable($this->table('preference'));
        $preferences->addColumn('email', Types::STRING, ['length' => 190]);
        $preferences->addColumn('minimum', Types::STRING, ['length' => 10]);
        $preferences->addColumn('muted_products', Types::STRING, ['length' => 500]);
        $preferences->setPrimaryKey(['email']);

        $meta = $schema->createTable($this->table('meta'));
        $meta->addColumn('name', Types::STRING, ['length' => 64]);
        $meta->addColumn('value', Types::STRING, ['length' => 255]);
        $meta->setPrimaryKey(['name']);

        return $schema;
    }

    public function exists(): bool
    {
        return $this->connection->createSchemaManager()->tablesExist([$this->table('alert')]);
    }

    /**
     * @return list<string>
     */
    public function setupSql(): array
    {
        $manager = $this->connection->createSchemaManager();
        $platform = $this->connection->getDatabasePlatform();
        $comparator = $manager->createComparator();
        $sql = [];
        foreach ($this->schema()->getTables() as $table) {
            if (!$manager->tablesExist([$table->getName()])) {
                $sql = [...$sql, ...$platform->getCreateTableSQL($table)];
                continue;
            }

            $diff = $comparator->compareTables($manager->introspectTable($table->getName()), $table);
            if (!$diff->isEmpty()) {
                $sql = [...$sql, ...$platform->getAlterTableSQL($diff)];
            }
        }

        return $sql;
    }

    /**
     * @return list<string>
     */
    public function setup(): array
    {
        $sql = $this->setupSql();
        foreach ($sql as $statement) {
            $this->connection->executeStatement($statement);
        }

        return $sql;
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param list<mixed>  $parameters
     * @param list<string> $types
     *
     * @return list<Rule>
     */
    private function rules(string $clause, array $parameters = [], array $types = []): array
    {
        $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s %s', $this->table('rule'), $clause), $parameters, $types);

        return array_map(fn (array $row): Rule => new Rule(
            self::int($row['id']),
            self::str($row['name']),
            self::str($row['alert_type']),
            Severity::from(self::str($row['severity'])),
            Recipients::fromArray(self::decode(self::str($row['recipients']))),
            self::filters(self::str($row['filters'])),
            self::int($row['event_count']),
            self::int($row['window_seconds']),
            self::int($row['duration_seconds']),
            null === $row['threshold'] ? null : self::float($row['threshold']),
            Grouping::from(self::str($row['grouping'])),
            self::bool($row['notify_resolved']),
            self::bool($row['enabled']),
            self::nstr($row['created_by']),
            $this->date(self::str($row['created_at'])),
            $this->date(self::str($row['updated_at'])),
        ), $rows);
    }

    /**
     * @param list<mixed> $parameters
     *
     * @return list<Alert>
     */
    private function alerts(string $clause, array $parameters = []): array
    {
        $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s %s', $this->table('alert'), $clause), $parameters);

        return array_map(fn (array $row): Alert => new Alert(
            self::int($row['id']),
            self::int($row['rule_id']),
            self::str($row['alert_key']),
            self::str($row['alert_type']),
            SignalKind::from(self::str($row['kind'])),
            self::str($row['product']),
            self::str($row['subject']),
            Severity::from(self::str($row['severity'])),
            AlertState::from(self::str($row['state'])),
            self::int($row['occurrences']),
            self::str($row['last_message']),
            $this->date(self::str($row['first_seen_at'])),
            $this->date(self::str($row['last_seen_at'])),
            $this->date(self::str($row['opened_at'])),
            self::attributes(self::str($row['attributes'])),
            null === $row['value'] ? null : self::float($row['value']),
            $this->ndate($row['acknowledged_at']),
            self::nstr($row['acknowledged_by']),
            self::nstr($row['acknowledge_note']),
            $this->ndate($row['resolved_at']),
            self::nstr($row['resolved_by']),
        ), $rows);
    }

    /**
     * @return array<string, mixed>
     */
    private function alertRow(Alert $alert): array
    {
        return [
            'rule_id' => $alert->ruleId,
            'alert_key' => mb_substr($alert->key, 0, 300),
            'open_key' => $alert->state->isOpen() ? mb_substr($alert->key, 0, 300) : null,
            'alert_type' => $alert->alertType,
            'kind' => $alert->kind->value,
            'product' => mb_substr($alert->product, 0, 64),
            'subject' => mb_substr($alert->subject, 0, 255),
            'severity' => $alert->severity->value,
            'state' => $alert->state->value,
            'occurrences' => $alert->count,
            'last_message' => mb_substr($alert->lastMessage, 0, 2000),
            'attributes' => self::json($alert->attributes),
            'value' => $alert->value,
            'first_seen_at' => $this->time($alert->firstSeenAt),
            'last_seen_at' => $this->time($alert->lastSeenAt),
            'opened_at' => $this->time($alert->openedAt),
            'acknowledged_at' => null === $alert->acknowledgedAt ? null : $this->time($alert->acknowledgedAt),
            'acknowledged_by' => $alert->acknowledgedBy,
            'acknowledge_note' => null === $alert->acknowledgeNote ? null : mb_substr($alert->acknowledgeNote, 0, 500),
            'resolved_at' => null === $alert->resolvedAt ? null : $this->time($alert->resolvedAt),
            'resolved_by' => $alert->resolvedBy,
        ];
    }

    /**
     * @param list<mixed> $parameters
     *
     * @return list<Silence>
     */
    private function silences(string $clause, array $parameters = []): array
    {
        $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s %s', $this->table('silence'), $clause), $parameters);

        return array_map(fn (array $row): Silence => new Silence(
            self::int($row['id']),
            SilenceScope::from(self::str($row['scope'])),
            self::nstr($row['target']),
            $this->date(self::str($row['starts_at'])),
            $this->date(self::str($row['ends_at'])),
            self::str($row['reason']),
            self::str($row['created_by']),
            $this->ndate($row['ended_at']),
        ), $rows);
    }

    public function recordDelivery(Delivery $delivery): void
    {
        $this->connection->insert($this->table('delivery'), [
            'alert_id' => $delivery->alertId,
            'at' => $this->time($delivery->at),
            'reason' => $delivery->reason->value,
            'channel' => mb_substr($delivery->channel, 0, 64),
            'recipient' => mb_substr($delivery->recipient, 0, 190),
            'status' => $delivery->status->value,
            'attempts' => $delivery->attempts,
            'error' => $delivery->error,
            'retry_at' => null === $delivery->retryAt ? null : $this->time($delivery->retryAt),
        ]);
    }

    public function updateDelivery(Delivery $delivery): void
    {
        if (null === $delivery->id) {
            throw new \LogicException('Only a recorded delivery can be updated.');
        }

        $this->connection->update($this->table('delivery'), [
            'status' => $delivery->status->value,
            'attempts' => $delivery->attempts,
            'error' => null === $delivery->error ? null : mb_substr($delivery->error, 0, 500),
            'retry_at' => null === $delivery->retryAt ? null : $this->time($delivery->retryAt),
        ], ['id' => $delivery->id]);
    }

    public function dueRetries(\DateTimeImmutable $now, int $limit = 50): array
    {
        return $this->deliveries(\sprintf('WHERE status = ? AND retry_at <= ? ORDER BY retry_at, id LIMIT %d', max(1, $limit)), [DeliveryStatus::Retrying->value, $this->time($now)]);
    }

    /**
     * @param list<mixed> $parameters
     *
     * @return list<Delivery>
     */
    private function deliveries(string $clause, array $parameters): array
    {
        $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s %s', $this->table('delivery'), $clause), $parameters);

        return array_map(fn (array $row): Delivery => new Delivery(
            null === $row['alert_id'] ? null : self::int($row['alert_id']),
            $this->date(self::str($row['at'])),
            Reason::from(self::str($row['reason'])),
            self::str($row['channel']),
            self::str($row['recipient']),
            DeliveryStatus::from(self::str($row['status'])),
            self::int($row['attempts']),
            self::nstr($row['error']),
            $this->ndate($row['retry_at']),
            self::int($row['id']),
        ), $rows);
    }

    private function table(string $name): string
    {
        return $this->prefix.$name;
    }

    private function time(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format(self::TIME);
    }

    private function date(string $value): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!'.self::TIME, $value, new \DateTimeZone('UTC'))
            ?: throw new \UnexpectedValueException(\sprintf('"%s" is not a Flagman time.', $value));
    }

    private function ndate(mixed $value): ?\DateTimeImmutable
    {
        return \is_string($value) && '' !== $value ? $this->date($value) : null;
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @return array<mixed>
     */
    private static function decode(string $json): array
    {
        try {
            $value = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return \is_array($value) ? $value : [];
    }

    /**
     * @return array<string, string|int|float|bool>
     */
    private static function attributes(string $json): array
    {
        $attributes = [];
        foreach (self::decode($json) as $name => $value) {
            if (\is_string($value) || \is_int($value) || \is_float($value) || \is_bool($value)) {
                $attributes[(string) $name] = $value;
            }
        }

        return $attributes;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function filters(string $json): array
    {
        $filters = [];
        foreach (self::decode($json) as $name => $values) {
            if (\is_array($values)) {
                $filters[(string) $name] = array_values(array_map(strval(...), array_filter($values, \is_scalar(...))));
            }
        }

        return $filters;
    }

    private static function str(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function nstr(mixed $value): ?string
    {
        return null === $value ? null : self::str($value);
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function float(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function bool(mixed $value): bool
    {
        return true === $value || 1 === $value || '1' === $value || 't' === $value || 'true' === $value;
    }
}

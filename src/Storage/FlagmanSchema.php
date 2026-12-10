<?php

declare(strict_types=1);

namespace Flagman\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Switchyard\Kit\Doctrine\UtcDateTimeImmutableType;
use Switchyard\Kit\Schema\DbalSchemaProvider;
use Switchyard\Kit\Schema\UpgradeStep;

/**
 * The Flagman tables for `switchyard:setup` and `flagman:setup`. An alert keeps its rule id after the rule
 * is deleted, so that column has no foreign key; entries, deliveries and pending states go with their parent.
 */
final class FlagmanSchema extends DbalSchemaProvider
{
    private const array TIMES = [
        'rule' => ['created_at' => false, 'updated_at' => false],
        'alert' => ['first_seen_at' => false, 'last_seen_at' => false, 'opened_at' => false, 'acknowledged_at' => true, 'resolved_at' => true],
        'entry' => ['at' => false],
        'event' => ['occurred_at' => false],
        'pending' => ['since' => false, 'last_seen_at' => false],
        'silence' => ['starts_at' => false, 'ends_at' => false, 'ended_at' => true],
        'delivery' => ['at' => false, 'retry_at' => true],
        'digest' => ['last_due_at' => true, 'created_at' => false, 'updated_at' => false],
    ];

    private const array JSON = [
        'rule' => ['recipients', 'filters'],
        'alert' => ['attributes'],
        'event' => ['attributes'],
        'digest' => ['sections', 'recipients'],
    ];

    public function __construct(Connection $connection, private readonly string $prefix = 'flagman_')
    {
        parent::__construct($connection);

        if (!Type::hasType(UtcDateTimeImmutableType::NAME)) {
            Type::addType(UtcDateTimeImmutableType::NAME, UtcDateTimeImmutableType::class);
        }
    }

    public function product(): string
    {
        return 'flagman';
    }

    protected function define(Schema $schema): void
    {
        $time = UtcDateTimeImmutableType::NAME;
        $optional = ['notnull' => false];

        $rules = $schema->createTable($this->table('rule'));
        $rules->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $rules->addColumn('name', Types::STRING, ['length' => 190]);
        $rules->addColumn('alert_type', Types::STRING, ['length' => 190]);
        $rules->addColumn('severity', Types::STRING, ['length' => 10]);
        $rules->addColumn('recipients', Types::JSON);
        $rules->addColumn('filters', Types::JSON);
        $rules->addColumn('event_count', Types::INTEGER, ['default' => 1]);
        $rules->addColumn('window_seconds', Types::INTEGER, ['default' => 3600]);
        $rules->addColumn('duration_seconds', Types::INTEGER, ['default' => 0]);
        $rules->addColumn('threshold', Types::FLOAT, $optional);
        $rules->addColumn('grouping', Types::STRING, ['length' => 10]);
        $rules->addColumn('notify_resolved', Types::BOOLEAN, ['default' => true]);
        $rules->addColumn('enabled', Types::BOOLEAN, ['default' => true]);
        $rules->addColumn('created_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $rules->addColumn('created_at', $time);
        $rules->addColumn('updated_at', $time);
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
        $alerts->addColumn('attributes', Types::JSON);
        $alerts->addColumn('value', Types::FLOAT, $optional);
        $alerts->addColumn('first_seen_at', $time);
        $alerts->addColumn('last_seen_at', $time);
        $alerts->addColumn('opened_at', $time);
        $alerts->addColumn('acknowledged_at', $time, $optional);
        $alerts->addColumn('acknowledged_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $alerts->addColumn('acknowledge_note', Types::STRING, ['length' => 500, 'notnull' => false]);
        $alerts->addColumn('resolved_at', $time, $optional);
        $alerts->addColumn('resolved_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $alerts->setPrimaryKey(['id']);
        $alerts->addUniqueIndex(['open_key'], $this->table('alert').'_open_key');
        $alerts->addIndex(['rule_id', 'opened_at'], $this->table('alert').'_by_rule');
        $alerts->addIndex(['resolved_at'], $this->table('alert').'_by_resolution');
        $alerts->addIndex(['subject', 'opened_at'], $this->table('alert').'_by_subject');

        $entries = $schema->createTable($this->table('entry'));
        $entries->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $entries->addColumn('alert_id', Types::INTEGER);
        $entries->addColumn('kind', Types::STRING, ['length' => 16]);
        $entries->addColumn('at', $time);
        $entries->addColumn('message', Types::TEXT);
        $entries->addColumn('actor', Types::STRING, ['length' => 190, 'notnull' => false]);
        $entries->addColumn('subject', Types::STRING, ['length' => 255, 'notnull' => false]);
        $entries->setPrimaryKey(['id']);
        $entries->addIndex(['alert_id', 'at'], $this->table('entry').'_by_alert');
        $entries->addIndex(['subject'], $this->table('entry').'_by_subject');
        $entries->addForeignKeyConstraint($this->table('alert'), ['alert_id'], ['id'], ['onDelete' => 'CASCADE'], $this->table('entry').'_alert');

        $events = $schema->createTable($this->table('event'));
        $events->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $events->addColumn('type', Types::STRING, ['length' => 190]);
        $events->addColumn('subject', Types::STRING, ['length' => 255]);
        $events->addColumn('message', Types::TEXT);
        $events->addColumn('attributes', Types::JSON);
        $events->addColumn('occurred_at', $time);
        $events->setPrimaryKey(['id']);
        $events->addIndex(['type', 'occurred_at'], $this->table('event').'_by_type');

        $pending = $schema->createTable($this->table('pending'));
        $pending->addColumn('alert_key', Types::STRING, ['length' => 300]);
        $pending->addColumn('rule_id', Types::INTEGER);
        $pending->addColumn('since', $time);
        $pending->addColumn('last_seen_at', $time);
        $pending->setPrimaryKey(['alert_key']);
        $pending->addIndex(['rule_id'], $this->table('pending').'_by_rule');
        $pending->addForeignKeyConstraint($this->table('rule'), ['rule_id'], ['id'], ['onDelete' => 'CASCADE'], $this->table('pending').'_rule');

        $silences = $schema->createTable($this->table('silence'));
        $silences->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $silences->addColumn('scope', Types::STRING, ['length' => 10]);
        $silences->addColumn('target', Types::STRING, ['length' => 300, 'notnull' => false]);
        $silences->addColumn('starts_at', $time);
        $silences->addColumn('ends_at', $time);
        $silences->addColumn('reason', Types::STRING, ['length' => 500]);
        $silences->addColumn('created_by', Types::STRING, ['length' => 190]);
        $silences->addColumn('ended_at', $time, $optional);
        $silences->setPrimaryKey(['id']);
        $silences->addIndex(['ends_at'], $this->table('silence').'_by_end');

        $digests = $schema->createTable($this->table('digest'));
        $digests->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $digests->addColumn('name', Types::STRING, ['length' => 190]);
        $digests->addColumn('frequency', Types::STRING, ['length' => 10]);
        $digests->addColumn('weekday', Types::SMALLINT, ['default' => 1]);
        $digests->addColumn('due_time', Types::STRING, ['length' => 5]);
        $digests->addColumn('timezone', Types::STRING, ['length' => 64]);
        $digests->addColumn('sections', Types::JSON);
        $digests->addColumn('recipients', Types::JSON);
        $digests->addColumn('send_when_empty', Types::BOOLEAN, ['default' => false]);
        $digests->addColumn('enabled', Types::BOOLEAN, ['default' => true]);
        $digests->addColumn('last_due_at', $time, $optional);
        $digests->addColumn('created_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $digests->addColumn('created_at', $time);
        $digests->addColumn('updated_at', $time);
        $digests->setPrimaryKey(['id']);

        $deliveries = $schema->createTable($this->table('delivery'));
        $deliveries->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $deliveries->addColumn('alert_id', Types::INTEGER, $optional);
        $deliveries->addColumn('at', $time);
        $deliveries->addColumn('reason', Types::STRING, ['length' => 10]);
        $deliveries->addColumn('channel', Types::STRING, ['length' => 64]);
        $deliveries->addColumn('recipient', Types::STRING, ['length' => 190]);
        $deliveries->addColumn('status', Types::STRING, ['length' => 20]);
        $deliveries->addColumn('attempts', Types::INTEGER, ['default' => 0]);
        $deliveries->addColumn('error', Types::STRING, ['length' => 500, 'notnull' => false]);
        $deliveries->addColumn('retry_at', $time, $optional);
        $deliveries->addColumn('digest_id', Types::INTEGER, $optional);
        $deliveries->setPrimaryKey(['id']);
        $deliveries->addIndex(['alert_id'], $this->table('delivery').'_by_alert');
        $deliveries->addIndex(['channel', 'at'], $this->table('delivery').'_by_channel');
        $deliveries->addIndex(['at'], $this->table('delivery').'_by_time');
        $deliveries->addIndex(['status', 'retry_at'], $this->table('delivery').'_retries');
        $deliveries->addForeignKeyConstraint($this->table('alert'), ['alert_id'], ['id'], ['onDelete' => 'CASCADE'], $this->table('delivery').'_alert');
        $deliveries->addIndex(['digest_id', 'at'], $this->table('delivery').'_by_digest');
        $deliveries->addForeignKeyConstraint($this->table('digest'), ['digest_id'], ['id'], ['onDelete' => 'CASCADE'], $this->table('delivery').'_digest');

        $preferences = $schema->createTable($this->table('preference'));
        $preferences->addColumn('email', Types::STRING, ['length' => 190]);
        $preferences->addColumn('minimum', Types::STRING, ['length' => 10]);
        $preferences->addColumn('muted_products', Types::STRING, ['length' => 500]);
        $preferences->setPrimaryKey(['email']);

        $meta = $schema->createTable($this->table('meta'));
        $meta->addColumn('name', Types::STRING, ['length' => 64]);
        $meta->addColumn('value', Types::STRING, ['length' => 255]);
        $meta->setPrimaryKey(['name']);
    }

    /**
     * The step names no table: the comparison that follows it repeats the type changes, which are then no-ops,
     * and adds the foreign keys. MySQL and SQLite convert the text in place; PostgreSQL needs the casts.
     */
    protected function upgradeSteps(): array
    {
        return [new UpgradeStep('0.3-typed-columns', [], function (Connection $connection): array {
            $existing = array_values(array_filter(array_keys(self::TIMES + ['preference' => [], 'meta' => []]), fn (string $table): bool => $connection->createSchemaManager()->tablesExist([$this->table($table)])));

            return [
                ...$this->orphansSql($existing),
                ...$this->blanksSql($existing),
                ...($connection->getDatabasePlatform() instanceof PostgreSQLPlatform ? $this->postgresSql($existing) : []),
            ];
        })];
    }

    /**
     * @param list<string> $existing
     *
     * @return list<string>
     */
    private function orphansSql(array $existing): array
    {
        $sql = [];
        foreach (['entry' => ['alert', 'alert_id'], 'delivery' => ['alert', 'alert_id'], 'pending' => ['rule', 'rule_id']] as $child => [$parent, $column]) {
            if (!\in_array($child, $existing, true)) {
                continue;
            }
            $sql[] = \in_array($parent, $existing, true)
                ? \sprintf('DELETE FROM %s WHERE %s IS NOT NULL AND %s NOT IN (SELECT id FROM %s)', $this->table($child), $column, $column, $this->table($parent))
                : \sprintf('DELETE FROM %s', $this->table($child));
        }

        return $sql;
    }

    /**
     * MySQL refuses an empty string in a date or JSON column.
     *
     * @param list<string> $existing
     *
     * @return list<string>
     */
    private function blanksSql(array $existing): array
    {
        $sql = [];
        foreach (self::TIMES as $table => $columns) {
            if (!\in_array($table, $existing, true)) {
                continue;
            }
            foreach (array_keys(array_filter($columns)) as $column) {
                $sql[] = \sprintf("UPDATE %s SET %s = NULL WHERE %s = ''", $this->table($table), $column, $column);
            }
            foreach (self::JSON[$table] ?? [] as $column) {
                $sql[] = \sprintf("UPDATE %s SET %s = '[]' WHERE %s = ''", $this->table($table), $column, $column);
            }
        }

        return $sql;
    }

    /**
     * @param list<string> $existing
     *
     * @return list<string>
     */
    private function postgresSql(array $existing): array
    {
        $sql = [];
        foreach (self::TIMES as $table => $columns) {
            if (!\in_array($table, $existing, true)) {
                continue;
            }
            $changes = [];
            foreach (array_keys($columns) as $column) {
                $changes[] = \sprintf('ALTER COLUMN %s DROP DEFAULT', $column);
                $changes[] = \sprintf('ALTER COLUMN %s TYPE TIMESTAMP(0) WITHOUT TIME ZONE USING %s::timestamp(0)', $column, $column);
            }
            foreach (self::JSON[$table] ?? [] as $column) {
                $changes[] = \sprintf('ALTER COLUMN %s TYPE JSON USING %s::json', $column, $column);
            }
            $sql[] = \sprintf('ALTER TABLE %s %s', $this->table($table), implode(', ', $changes));
        }

        return $sql;
    }

    private function table(string $name): string
    {
        return $this->prefix.$name;
    }
}

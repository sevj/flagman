<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\Types\Types;
use Flagman\Alert\AlertFilter;
use Flagman\Storage\DbalStorage;
use Flagman\Storage\FlagmanSchema;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class FlagmanSchemaTest extends TestCase
{
    public function testAFreshInstallHasNothingLeftAndRecordsTheConversion(): void
    {
        $connection = self::sqlite();
        $schema = new FlagmanSchema($connection);

        $schema->apply();

        self::assertSame([], $schema->pendingSql());
        self::assertSame(['0.3-typed-columns'], $connection->fetchFirstColumn("SELECT step FROM switchyard_schema_version WHERE product = 'flagman'"));
        self::assertCount(10, $schema->tables());
    }

    public function testADeliveryHasOneIndexForItsDigest(): void
    {
        $connection = self::sqlite();
        (new FlagmanSchema($connection))->apply();

        $indexes = array_filter(
            $connection->createSchemaManager()->listTableIndexes('flagman_delivery'),
            static fn ($index): bool => \in_array('digest_id', $index->getColumns(), true),
        );

        self::assertSame(['flagman_delivery_by_digest'], array_values(array_map(static fn ($index): string => $index->getName(), $indexes)));
    }

    public function testTheTextColumnsOfAnSqliteInstallAreConvertedWithTheirRows(): void
    {
        $this->assertConverted(self::sqlite());
    }

    public function testTheTextColumnsOfAPostgresqlInstallAreConvertedWithTheirRows(): void
    {
        $url = getenv('FLAGMAN_TEST_POSTGRES_URL');
        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped('Set FLAGMAN_TEST_POSTGRES_URL to run the conversion on PostgreSQL.');
        }

        $connection = DriverManager::getConnection(new DsnParser(['postgresql' => 'pdo_pgsql'])->parse($url));
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            $connection->executeStatement('DROP TABLE '.$table.' CASCADE');
        }

        $this->assertConverted($connection);
    }

    private function assertConverted(Connection $connection): void
    {
        foreach (self::previousSchema()->toSql($connection->getDatabasePlatform()) as $statement) {
            $connection->executeStatement($statement);
        }
        $connection->insert('flagman_rule', ['id' => 1, 'name' => 'Failed runs', 'alert_type' => 'fluxx.run.failed', 'severity' => 'critical', 'recipients' => '{"users":["ops@example.com"]}', 'filters' => '{"product":["fluxx"]}', 'grouping' => 'subject', 'created_at' => '2026-11-28 09:00:00', 'updated_at' => '2026-11-28 09:30:00']);
        $connection->insert('flagman_alert', ['id' => 1, 'rule_id' => 1, 'alert_key' => 'k1', 'open_key' => null, 'alert_type' => 'fluxx.run.failed', 'kind' => 'event', 'product' => 'fluxx', 'subject' => 'fluxx:run:42', 'severity' => 'critical', 'state' => 'resolved', 'last_message' => 'Boom', 'attributes' => '{"step":"load"}', 'first_seen_at' => '2026-11-28 10:00:00', 'last_seen_at' => '2026-11-28 10:05:00', 'opened_at' => '2026-11-28 10:00:00', 'acknowledged_at' => '', 'resolved_at' => '2026-11-28 11:00:00']);
        $connection->insert('flagman_entry', ['alert_id' => 1, 'kind' => 'opened', 'at' => '2026-11-28 10:00:00', 'message' => 'Opened']);
        $connection->insert('flagman_entry', ['alert_id' => 7, 'kind' => 'opened', 'at' => '2026-11-28 10:00:00', 'message' => 'Of a pruned alert']);
        $connection->insert('flagman_delivery', ['alert_id' => 1, 'at' => '2026-11-28 10:00:01', 'reason' => 'opened', 'channel' => 'email', 'recipient' => 'ops@example.com', 'status' => 'sent', 'retry_at' => null]);
        $connection->insert('flagman_pending', ['alert_key' => 'gone', 'rule_id' => 9, 'since' => '2026-11-28 10:00:00', 'last_seen_at' => '2026-11-28 10:00:00']);

        $schema = new FlagmanSchema($connection);
        $schema->apply();

        self::assertSame([], $schema->pendingSql());
        $storage = new DbalStorage($connection, new MockClock('2026-11-28 12:00:00', 'UTC'));
        $rule = $storage->rule(1);
        self::assertNotNull($rule);
        self::assertSame(['fluxx'], $rule->filters['product'] ?? null);
        self::assertSame('2026-11-28T09:30:00+00:00', $rule->updatedAt?->format(\DATE_ATOM));
        $alerts = $storage->searchAlerts(new AlertFilter(open: false, resolvedSince: new \DateTimeImmutable('2026-11-28 10:30:00', new \DateTimeZone('UTC'))));
        self::assertCount(1, $alerts);
        self::assertSame(['step' => 'load'], $alerts[0]->attributes);
        self::assertNull($alerts[0]->acknowledgedAt);
        self::assertSame('2026-11-28T11:00:00+00:00', $alerts[0]->resolvedAt?->format(\DATE_ATOM));
        self::assertCount(1, $storage->entries(1));
        self::assertCount(1, $storage->deliveriesForAlert(1));
        self::assertSame(1, self::rows($connection, 'flagman_entry'), 'The entry of a pruned alert is gone.');
        self::assertSame(0, self::rows($connection, 'flagman_pending'), 'The pending state of a deleted rule is gone.');

        self::assertSame(1, $storage->pruneAlerts(new \DateTimeImmutable('2026-11-29 00:00:00', new \DateTimeZone('UTC'))));
        self::assertSame(0, self::rows($connection, 'flagman_entry'));
    }

    private static function sqlite(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    private static function rows(Connection $connection, string $table): int
    {
        $count = $connection->fetchOne('SELECT COUNT(*) FROM '.$table);
        self::assertIsNumeric($count);

        return (int) $count;
    }

    private static function previousSchema(): Schema
    {
        $schema = new Schema();
        $time = ['length' => 19];
        $optional = ['length' => 19, 'notnull' => false];

        $rules = $schema->createTable('flagman_rule');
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

        $alerts = $schema->createTable('flagman_alert');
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
        $alerts->addColumn('acknowledged_at', Types::STRING, $optional);
        $alerts->addColumn('acknowledged_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $alerts->addColumn('acknowledge_note', Types::STRING, ['length' => 500, 'notnull' => false]);
        $alerts->addColumn('resolved_at', Types::STRING, $optional);
        $alerts->addColumn('resolved_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $alerts->setPrimaryKey(['id']);

        $entries = $schema->createTable('flagman_entry');
        $entries->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $entries->addColumn('alert_id', Types::INTEGER);
        $entries->addColumn('kind', Types::STRING, ['length' => 16]);
        $entries->addColumn('at', Types::STRING, $time);
        $entries->addColumn('message', Types::TEXT);
        $entries->addColumn('actor', Types::STRING, ['length' => 190, 'notnull' => false]);
        $entries->addColumn('subject', Types::STRING, ['length' => 255, 'notnull' => false]);
        $entries->setPrimaryKey(['id']);

        $pending = $schema->createTable('flagman_pending');
        $pending->addColumn('alert_key', Types::STRING, ['length' => 300]);
        $pending->addColumn('rule_id', Types::INTEGER);
        $pending->addColumn('since', Types::STRING, $time);
        $pending->addColumn('last_seen_at', Types::STRING, $time);
        $pending->setPrimaryKey(['alert_key']);

        $deliveries = $schema->createTable('flagman_delivery');
        $deliveries->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $deliveries->addColumn('alert_id', Types::INTEGER, ['notnull' => false]);
        $deliveries->addColumn('at', Types::STRING, $time);
        $deliveries->addColumn('reason', Types::STRING, ['length' => 10]);
        $deliveries->addColumn('channel', Types::STRING, ['length' => 64]);
        $deliveries->addColumn('recipient', Types::STRING, ['length' => 190]);
        $deliveries->addColumn('status', Types::STRING, ['length' => 20]);
        $deliveries->addColumn('attempts', Types::INTEGER, ['default' => 0]);
        $deliveries->addColumn('error', Types::STRING, ['length' => 500, 'notnull' => false]);
        $deliveries->addColumn('retry_at', Types::STRING, $optional);
        $deliveries->setPrimaryKey(['id']);

        return $schema;
    }
}

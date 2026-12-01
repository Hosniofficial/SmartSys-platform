<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Tests\Integration\Support\MySqlSchemaDumpImporter;

require_once dirname(__DIR__, 2) . '/database/migrations/053_add_scalability_indexes.php';

final class ScalabilityIndexesMigrationMySqlIntegrationTest extends TestCase
{
    private const EXPECTED = [
        ['sales', 'idx_sales_tenant_created', ['tenant_id', 'created_at']],
        ['sales', 'idx_sales_tenant_status_created', ['tenant_id', 'status', 'created_at']],
        ['products', 'idx_products_tenant_barcode', ['tenant_id', 'barcode']],
        ['products', 'idx_products_tenant_code', ['tenant_id', 'product_code']],
        ['products', 'idx_products_tenant_active_name', ['tenant_id', 'active', 'name']],
        ['customers', 'idx_customers_tenant_name', ['tenant_id', 'name']],
    ];

    private static ?mysqli $server = null;
    private static ?PDO $db = null;
    private static ?string $schema = null;

    public static function setUpBeforeClass(): void
    {
        if (getenv('RUN_MYSQL_MIGRATION_TESTS') !== '1') {
            self::markTestSkipped('Set RUN_MYSQL_MIGRATION_TESTS=1 to create an isolated temporary MySQL schema.');
        }

        \Dotenv\Dotenv::createImmutable(dirname(__DIR__, 2))->safeLoad();
        $host = (string) ($_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost');
        if (!in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)) {
            self::fail('Refusing migration integration tests unless DB_HOST is local.');
        }
        $port = (int) ($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: 3306);
        $username = (string) ($_ENV['DB_USERNAME'] ?? getenv('DB_USERNAME') ?: 'root');
        $password = (string) ($_ENV['DB_PASSWORD'] ?? getenv('DB_PASSWORD') ?: '');

        self::$schema = 'smartsys_scale_idx_it_' . bin2hex(random_bytes(8));
        self::$server = new mysqli($host, $username, $password, '', $port);
        self::$server->set_charset('utf8mb4');
        self::$server->query('CREATE DATABASE `' . self::$schema . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        self::$server->select_db(self::$schema);

        try {
            MySqlSchemaDumpImporter::import(self::$server, __DIR__ . '/Fixtures/mysql_schema.sql');
            self::$db = new PDO(
                "mysql:host={$host};port={$port};dbname=" . self::$schema . ';charset=utf8mb4',
                $username,
                $password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
        } catch (Throwable $error) {
            self::dropSchema();
            throw $error;
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::dropSchema();
    }

    private static function dropSchema(): void
    {
        self::$db = null;
        if (self::$schema !== null && self::$server instanceof mysqli) {
            self::$server->query('DROP DATABASE IF EXISTS `' . self::$schema . '`');
        }
        self::$schema = null;
        if (self::$server instanceof mysqli) {
            self::$server->close();
            self::$server = null;
        }
    }

    /** @return list<string> */
    private function columns(string $table, string $index): array
    {
        $stmt = self::$db->prepare(
            'SELECT column_name FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? ORDER BY seq_in_index'
        );
        $stmt->execute([$table, $index]);

        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testUpCreatesAllIndexesIsIdempotentAndDownRemovesOnlyThem(): void
    {
        $migration = new AddScalabilityIndexes(self::$db);

        $migration->up();
        foreach (self::EXPECTED as [$table, $index, $columns]) {
            self::assertSame($columns, $this->columns($table, $index), "{$table}.{$index}");
        }

        $migration->up(); // second run must be a no-op
        self::assertSame(['tenant_id', 'barcode'], $this->columns('products', 'idx_products_tenant_barcode'));

        $migration->down();
        foreach (self::EXPECTED as [$table, $index]) {
            self::assertSame([], $this->columns($table, $index), "{$table}.{$index} should be gone");
        }

        // Pre-existing indexes are untouched by down().
        self::assertNotSame([], $this->columns('sales', 'idx_sales_created_at'));
    }

    public function testExactBarcodeLookupUsesTheNewIndex(): void
    {
        (new AddScalabilityIndexes(self::$db))->up();

        self::$db->exec("INSERT INTO plans (code, name, price, currency, billing_cycle_days, features_json, is_active)
                         VALUES ('idx-it', 'Idx', 0, 'EGP', 30, '{}', 1)");
        $planId = (int) self::$db->lastInsertId();
        self::$db->prepare("INSERT INTO tenants (company_name, plan_id, status) VALUES ('Idx IT', ?, 'active')")->execute([$planId]);
        $tenantId = (int) self::$db->lastInsertId();
        $insert = self::$db->prepare('INSERT INTO products (tenant_id, name, sale_price, product_code, barcode, active) VALUES (?, ?, 1, ?, ?, 1)');
        for ($i = 1; $i <= 300; $i++) {
            $insert->execute([$tenantId, "P{$i}", "C{$i}", sprintf('%013d', $i)]);
        }
        self::$db->query('ANALYZE TABLE products')->fetchAll();

        $plan = self::$db->query(
            "EXPLAIN SELECT * FROM products WHERE tenant_id = {$tenantId} AND barcode = '0000000000150'"
        )->fetch();

        self::assertStringContainsString('idx_products_tenant_barcode', (string) $plan['key']);
    }

    public function testConflictingIndexWithTheSameNameRequiresManualReview(): void
    {
        (new AddScalabilityIndexes(self::$db))->down(); // start from a clean slate
        self::$db->exec('ALTER TABLE customers ADD INDEX idx_customers_tenant_name (phone)');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('manual review');
        try {
            (new AddScalabilityIndexes(self::$db))->up();
        } finally {
            self::$db->exec('ALTER TABLE customers DROP INDEX idx_customers_tenant_name');
        }
    }
}

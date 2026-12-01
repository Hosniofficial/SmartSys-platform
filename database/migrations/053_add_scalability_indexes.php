<?php

declare(strict_types=1);

/**
 * Composite indexes for the hottest tenant-scoped queries on large tables.
 *
 * - sales (tenant_id, created_at) and (tenant_id, status, created_at): default sales list ordering,
 *   status filters and date-range reports; without them MySQL scans the whole tenant range.
 * - products (tenant_id, barcode) and (tenant_id, product_code): exact barcode scans and code lookups
 *   at the POS (previously a full table scan).
 * - products (tenant_id, active, name): active catalog listing in name order.
 * - customers (tenant_id, name): customer listing in name order.
 *
 * Only plain (non-unique) indexes are added, so existing data can never make the migration fail.
 * The migration is idempotent and reversible.
 */
final class AddScalabilityIndexes
{
    /** @var array<string, array<string, list<string>>> table => index name => columns */
    private const INDEXES = [
        'sales' => [
            'idx_sales_tenant_created'        => ['tenant_id', 'created_at'],
            'idx_sales_tenant_status_created' => ['tenant_id', 'status', 'created_at'],
        ],
        'products' => [
            'idx_products_tenant_barcode'     => ['tenant_id', 'barcode'],
            'idx_products_tenant_code'        => ['tenant_id', 'product_code'],
            'idx_products_tenant_active_name' => ['tenant_id', 'active', 'name'],
        ],
        'customers' => [
            'idx_customers_tenant_name'       => ['tenant_id', 'name'],
        ],
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function up(): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new RuntimeException('Migration 053 requires a MySQL-compatible database.');
        }

        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                $this->ensureIndex($table, $name, $columns);
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                if ($this->indexColumns($table, $name) === $columns) {
                    $this->pdo->exec("ALTER TABLE `{$table}` DROP INDEX `{$name}`");
                }
            }
        }
    }

    /** @param list<string> $columns */
    private function ensureIndex(string $table, string $name, array $columns): void
    {
        foreach ($columns as $column) {
            if (!$this->columnExists($table, $column)) {
                throw new RuntimeException("Migration 053 requires column {$table}.{$column}.");
            }
        }

        $existing = $this->indexColumns($table, $name);
        if ($existing === $columns) {
            return;
        }
        if ($existing !== []) {
            throw new RuntimeException(
                "Migration 053 found index {$table}.{$name} with unexpected columns; manual review is required."
            );
        }

        $list = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns));
        $this->pdo->exec("ALTER TABLE `{$table}` ADD INDEX `{$name}` ({$list})");
    }

    /** @return list<string> */
    private function indexColumns(string $table, string $name): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT column_name FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?
             ORDER BY seq_in_index'
        );
        $stmt->execute([$table, $name]);

        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private function columnExists(string $table, string $column): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
        );
        $stmt->execute([$table, $column]);

        return (int) $stmt->fetchColumn() > 0;
    }
}

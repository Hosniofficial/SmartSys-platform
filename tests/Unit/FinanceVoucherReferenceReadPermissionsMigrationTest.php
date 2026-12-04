<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/database/migrations/054_grant_finance_voucher_reference_read_permissions.php';

use PHPUnit\Framework\TestCase;

final class FinanceVoucherReferenceReadPermissionsMigrationTest extends TestCase
{
    public function testGrantsOnlyReadOnlyReferencePermissionsToGlobalFinanceRoleAndCanBeRetried(): void
    {
        $db = $this->database();
        $db->exec("INSERT INTO roles VALUES
            (9, 'finance_officer', NULL), (2, 'admin', NULL), (20, 'finance_officer', 4)");
        $db->exec("INSERT INTO permissions VALUES
            (11, 'branch.view', NULL),
            (12, 'customer.view', NULL),
            (13, 'supplier.view', NULL),
            (14, 'payment_method.view', NULL),
            (15, 'customer.view', 4)");

        $migration = new GrantFinanceVoucherReferenceReadPermissions($db);
        $migration->up();
        $migration->up();

        self::assertSame(
            [
                ['role_id' => 9, 'permission_id' => 11],
                ['role_id' => 9, 'permission_id' => 12],
                ['role_id' => 9, 'permission_id' => 13],
                ['role_id' => 9, 'permission_id' => 14],
            ],
            $db->query(
                'SELECT role_id, permission_id FROM role_permissions ORDER BY permission_id'
            )->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->sqliteCreateFunction('NOW', static fn (): string => date('Y-m-d H:i:s'));
        $db->exec('CREATE TABLE permissions (id INTEGER, name TEXT, tenant_id INTEGER)');
        $db->exec('CREATE TABLE roles (id INTEGER, name TEXT, tenant_id INTEGER)');
        $db->exec(
            'CREATE TABLE role_permissions (
                role_id INTEGER,
                permission_id INTEGER,
                created_at TEXT,
                tenant_id INTEGER
            )'
        );
        return $db;
    }
}

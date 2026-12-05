<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/database/migrations/055_add_customer_statement_view_permission.php';

use PHPUnit\Framework\TestCase;

final class CustomerStatementViewPermissionMigrationTest extends TestCase
{
    public function testGrantsOnlyStatementReadPermissionToFinanceRolesAndCanBeRetried(): void
    {
        $db = $this->database();
        $db->exec("INSERT INTO roles (id, name, tenant_id) VALUES
            (9, 'finance_officer', NULL), (20, 'finance_officer', 4), (2, 'admin', NULL)");
        $db->exec("INSERT INTO permissions (id, name, tenant_id) VALUES
            (11, 'customer.view', NULL), (12, 'accounting.view', NULL)");

        $migration = new AddCustomerStatementViewPermission($db);
        $migration->up();
        $migration->up();

        self::assertSame(
            [
                ['role_id' => 9, 'permission_id' => 13, 'tenant_id' => null],
                ['role_id' => 20, 'permission_id' => 13, 'tenant_id' => 4],
            ],
            $db->query(
                'SELECT role_id, permission_id, tenant_id
                 FROM role_permissions ORDER BY role_id'
            )->fetchAll(PDO::FETCH_ASSOC)
        );
        self::assertSame(
            'customer.statement.view',
            $db->query('SELECT name FROM permissions WHERE id = 13')->fetchColumn()
        );
    }

    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE permissions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            display_name TEXT,
            description TEXT,
            category TEXT,
            tenant_id INTEGER,
            created_at TEXT
        )');
        $db->exec('CREATE TABLE roles (id INTEGER, name TEXT, tenant_id INTEGER)');
        $db->exec('CREATE TABLE role_permissions (
            role_id INTEGER,
            permission_id INTEGER,
            created_at TEXT,
            tenant_id INTEGER
        )');
        return $db;
    }
}

<?php

declare(strict_types=1);

use App\Handlers\BootstrapHandler;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class BranchScopedBootstrapDataTest extends TestCase
{
    public function testBootstrapBranchAndUserListsRespectAssignedBranchScope(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE branches (
            id INTEGER PRIMARY KEY,
            tenant_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            active INTEGER NOT NULL,
            created_at TEXT NOT NULL
        )');
        $db->exec('CREATE TABLE users (
            id INTEGER PRIMARY KEY,
            tenant_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            status TEXT NOT NULL,
            branch_id INTEGER NULL
        )');
        $db->exec("INSERT INTO branches VALUES
            (1, 4, 'Main', 1, '2026-01-01'),
            (2, 4, 'Assigned', 1, '2026-01-02'),
            (3, 5, 'Other tenant', 1, '2026-01-03')");
        $db->exec("INSERT INTO users VALUES
            (10, 4, 'Assigned cashier', 'active', 2),
            (11, 4, 'Other branch cashier', 'active', 1),
            (12, 4, 'Inactive cashier', 'inactive', 2)");

        $handler = new BootstrapHandler($db);
        $branchesMethod = new ReflectionMethod(BootstrapHandler::class, 'getActiveBranches');
        $branchesMethod->setAccessible(true);
        $usersMethod = new ReflectionMethod(BootstrapHandler::class, 'getActiveUsers');
        $usersMethod->setAccessible(true);

        self::assertSame(
            [['id' => 2, 'name' => 'Assigned']],
            $branchesMethod->invoke($handler, 4, [2])
        );
        self::assertSame(
            [['id' => 10, 'name' => 'Assigned cashier']],
            $usersMethod->invoke($handler, 4, ['id', 'name'], [2])
        );
    }

    public function testPosBootstrapLoadsCurrentCashierSessionUsingCashierId(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE branches (
            id INTEGER PRIMARY KEY,
            tenant_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            active INTEGER NOT NULL,
            created_at TEXT NOT NULL
        )');
        $db->exec('CREATE TABLE categories (
            id INTEGER PRIMARY KEY,
            tenant_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            active INTEGER NOT NULL
        )');
        $db->exec('CREATE TABLE payment_methods (
            id INTEGER PRIMARY KEY,
            tenant_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            kind TEXT NOT NULL,
            is_active INTEGER NOT NULL
        )');
        $db->exec('CREATE TABLE cashier_sessions (
            id INTEGER PRIMARY KEY,
            tenant_id INTEGER NOT NULL,
            branch_id INTEGER NOT NULL,
            cashier_id INTEGER NOT NULL,
            status TEXT NOT NULL,
            start_time TEXT NOT NULL
        )');
        $db->exec('CREATE TABLE settings (
            tenant_id INTEGER NULL,
            key_name TEXT NOT NULL,
            value TEXT NULL,
            updated_at TEXT NOT NULL
        )');
        $db->exec("INSERT INTO branches VALUES (1, 4, 'Assigned', 1, '2026-01-01')");
        $db->exec("INSERT INTO payment_methods VALUES (1, 4, 'Cash', 'cash', 1)");
        $db->exec("INSERT INTO cashier_sessions VALUES
            (7, 4, 1, 10, 'open', '2026-01-02 09:00:00'),
            (8, 4, 1, 11, 'open', '2026-01-02 10:00:00')");
        $db->exec("INSERT INTO settings VALUES
            (4, 'tax.tax_enabled', '1', '2026-01-01'),
            (4, 'tax.tax_rate', '14', '2026-01-01'),
            (4, 'invoice.show_tax_in_price', '0', '2026-01-01'),
            (4, 'pos.require_approval', '1', '2026-01-01')");

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/bootstrap/pos')
            ->withAttribute('tenant_id', 4)
            ->withAttribute('user', ['id' => 10, 'branch_id' => 1])
            ->withAttribute('branch_scope_ids', [1]);

        $response = (new BootstrapHandler($db))->getPosData($request, new Response());
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('success', $body['status'] ?? null);
        self::assertSame(7, $body['data']['currentSession']['id'] ?? null);
        self::assertSame(10, $body['data']['currentSession']['cashierId'] ?? null);
        self::assertSame('1', $body['data']['settings']['tax.tax_enabled'] ?? null);
        self::assertSame('14', $body['data']['settings']['tax.tax_rate'] ?? null);
        self::assertSame('0', $body['data']['settings']['invoice.show_tax_in_price'] ?? null);
        self::assertSame('1', $body['data']['settings']['pos.require_approval'] ?? null);
    }
}

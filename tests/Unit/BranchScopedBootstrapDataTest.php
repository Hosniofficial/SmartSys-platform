<?php

declare(strict_types=1);

use App\Handlers\BootstrapHandler;
use PHPUnit\Framework\TestCase;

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
}

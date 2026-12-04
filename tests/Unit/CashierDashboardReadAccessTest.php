<?php

declare(strict_types=1);

use App\Handlers\AdminSettingsHandler;
use App\Handlers\TerminalsHandler;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

final class CashierDashboardReadAccessTest extends TestCase
{
    public function testCurrencyEndpointReturnsOnlySafeDisplayValues(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE settings (
            tenant_id INTEGER NOT NULL,
            key_name TEXT NOT NULL,
            value TEXT NULL,
            type TEXT NOT NULL
        )');
        $insert = $db->prepare('INSERT INTO settings (tenant_id, key_name, value, type) VALUES (?, ?, ?, ?)');
        $insert->execute([7, 'company.currency_code', 'USD', 'string']);
        $insert->execute([7, 'company.currency_symbol', '$', 'string']);
        $insert->execute([7, 'notifications.smtp_password', 'secret', 'string']);

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/settings/currency')
            ->withAttribute('tenant_id', 7)
            ->withAttribute('user', ['id' => 11]);

        $response = (new AdminSettingsHandler($db))
            ->getCurrencySettings($request, (new ResponseFactory())->createResponse());
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'company.currency_code' => 'USD',
            'company.currency_symbol' => '$',
        ], $body['data']);
    }

    public function testCashSessionPolicyReturnsOnlyTheCurrentUsersEffectivePolicy(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE settings (
            tenant_id INTEGER NULL,
            key_name TEXT NOT NULL,
            value TEXT NULL,
            updated_at TEXT NULL
        )');
        $insert = $db->prepare(
            'INSERT INTO settings (tenant_id, key_name, value, updated_at) VALUES (?, ?, ?, ?)'
        );
        $insert->execute([7, 'pos.sessions.enabled', '1', '2026-12-04 00:00:00']);
        $insert->execute([7, 'pos.sessions.enforce_for_roles', '[9,12]', '2026-12-04 00:00:00']);
        $insert->execute([7, 'cashier_session_exempt_roles', 'finance_officer', '2026-12-04 00:00:00']);
        $insert->execute([7, 'notifications.smtp_password', 'secret', '2026-12-04 00:00:00']);

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/settings/cash-session-policy')
            ->withAttribute('tenant_id', 7)
            ->withAttribute('user', ['id' => 11, 'role_id' => 9, 'role' => 'finance_officer']);

        $response = (new AdminSettingsHandler($db))
            ->getCashSessionPolicy($request, (new ResponseFactory())->createResponse());
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'sessionsEnabled' => true,
            'enforceForCurrentUser' => true,
            'currentUserExempt' => true,
        ], $body['data']);
    }

    public function testCashierCanReadOnlyAssignedBranchTerminalsUsingCamelCaseBranchId(): void
    {
        $db = $this->terminalDatabase();
        $db->exec("INSERT INTO users (id, tenant_id, branch_id) VALUES (11, 7, 3)");
        $db->exec("INSERT INTO terminals (id, tenant_id, branch_id, code, name, status) VALUES
            (1, 7, 3, 'A', 'Branch A', 'active'),
            (2, 7, 4, 'B', 'Branch B', 'active'),
            (3, 8, 3, 'C', 'Other Tenant', 'active')");

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/terminals')
            ->withAttribute('tenant_id', 7)
            ->withAttribute('user', ['id' => 11, 'tenant_id' => 7, 'role' => 'cashier'])
            ->withQueryParams(['branchId' => '3', 'status' => 'active']);

        $response = (new TerminalsHandler($db))->list($request, (new ResponseFactory())->createResponse());
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $body['data']);
        self::assertSame(1, $body['data'][0]['id']);
    }

    public function testCashierCannotReadTerminalsFromAnotherAssignedBranch(): void
    {
        $db = $this->terminalDatabase();
        $db->exec("INSERT INTO users (id, tenant_id, branch_id) VALUES (11, 7, 3)");

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/terminals')
            ->withAttribute('tenant_id', 7)
            ->withAttribute('user', ['id' => 11, 'tenant_id' => 7, 'role' => 'cashier'])
            ->withQueryParams(['branch_id' => '4']);

        $response = (new TerminalsHandler($db))->list($request, (new ResponseFactory())->createResponse());

        self::assertSame(403, $response->getStatusCode());
    }

    public function testBranchManagerCanReadAssignedBranchButNotAnotherBranch(): void
    {
        $db = $this->terminalDatabase();
        $db->exec("INSERT INTO users (id, tenant_id, branch_id) VALUES (11, 7, 3)");
        $db->exec("INSERT INTO terminals (id, tenant_id, branch_id, code, name, status) VALUES
            (1, 7, 3, 'A', 'Assigned Branch', 'active'),
            (2, 7, 4, 'B', 'Other Branch', 'active')");

        $handler = new TerminalsHandler($db);
        $responseFactory = new ResponseFactory();
        $user = ['id' => 11, 'tenant_id' => 7, 'role' => 'manager'];

        $assignedRequest = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/terminals')
            ->withAttribute('tenant_id', 7)
            ->withAttribute('user', $user)
            ->withQueryParams(['branchId' => '3', 'status' => 'active']);
        $assignedResponse = $handler->list($assignedRequest, $responseFactory->createResponse());

        $otherBranchRequest = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/terminals')
            ->withAttribute('tenant_id', 7)
            ->withAttribute('user', $user)
            ->withQueryParams(['branchId' => '4', 'status' => 'active']);
        $otherBranchResponse = $handler->list($otherBranchRequest, $responseFactory->createResponse());

        self::assertSame(200, $assignedResponse->getStatusCode());
        self::assertSame(403, $otherBranchResponse->getStatusCode());
    }

    private function terminalDatabase(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE users (
            id INTEGER PRIMARY KEY,
            tenant_id INTEGER NOT NULL,
            branch_id INTEGER NULL
        )');
        $db->exec('CREATE TABLE terminals (
            id INTEGER PRIMARY KEY,
            tenant_id INTEGER NOT NULL,
            branch_id INTEGER NOT NULL,
            code TEXT NOT NULL,
            name TEXT NOT NULL,
            status TEXT NOT NULL
        )');

        return $db;
    }
}

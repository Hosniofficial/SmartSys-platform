<?php

declare(strict_types=1);

use App\Handlers\SessionsHandler;
use App\Handlers\ReturnsHandler;
use App\Middleware\BranchScopeMiddleware;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class BranchScopeMiddlewareTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                tenant_id INTEGER NOT NULL,
                branch_id INTEGER NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE branch_user_permissions (
                tenant_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                branch_id INTEGER NOT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE branches (
                id INTEGER PRIMARY KEY,
                tenant_id INTEGER NOT NULL
            )'
        );
        $this->db->exec('INSERT INTO branches (id, tenant_id) VALUES (1, 4), (2, 4), (7, 4), (9, 5)');
        $this->db->exec(
            'CREATE TABLE purchases (
                id INTEGER PRIMARY KEY,
                tenant_id INTEGER NOT NULL,
                branch_id INTEGER NOT NULL
            )'
        );
        $this->db->exec('INSERT INTO purchases (id, tenant_id, branch_id) VALUES (20, 4, 1), (21, 4, 2)');
        $this->db->exec(
            'CREATE TABLE repair_orders (
                id INTEGER PRIMARY KEY,
                tenant_id INTEGER NOT NULL,
                branch_id INTEGER NOT NULL
            )'
        );
        $this->db->exec('INSERT INTO repair_orders (id, tenant_id, branch_id) VALUES (30, 4, 1), (31, 4, 2)');
        $this->db->exec(
            'INSERT INTO users (id, tenant_id, branch_id)
             VALUES (10, 4, 2), (11, 4, NULL), (12, 4, NULL), (13, 4, 2)'
        );
        $this->db->exec("INSERT INTO branch_user_permissions (tenant_id, user_id, branch_id) VALUES (4, 11, 7)");
        $this->db->exec(
            'INSERT INTO branch_user_permissions (tenant_id, user_id, branch_id)
             VALUES (4, 12, 2), (4, 12, 7), (4, 13, 7)'
        );
    }

    public function testDefaultsBranchScopedReadsToTheAssignedBranch(): void
    {
        $handler = new BranchScopeCapturingHandler();
        $response = (new BranchScopeMiddleware($this->db))->process(
            $this->request('/api/v1/inventory/stock'),
            $handler
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(2, $handler->request?->getQueryParams()['branch_id']);
        self::assertSame([2], $handler->request?->getAttribute('branch_scope_ids'));
    }

    public function testRejectsARequestedBranchOutsideTheUsersAssignment(): void
    {
        $handler = new BranchScopeCapturingHandler();
        $response = (new BranchScopeMiddleware($this->db))->process(
            $this->request('/api/v1/inventory/stock', ['branchId' => 1]),
            $handler
        );

        self::assertSame(403, $response->getStatusCode());
        self::assertFalse($handler->called);
    }

    public function testNormalizesCamelCaseBranchQueryForBranchScopedHandlers(): void
    {
        $handler = new BranchScopeCapturingHandler();
        $response = (new BranchScopeMiddleware($this->db))->process(
            $this->request('/api/v1/products', ['branchId' => 2]),
            $handler
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(2, $handler->request?->getQueryParams()['branch_id']);
        self::assertSame([2], $handler->request?->getAttribute('branch_scope_ids'));
    }

    public function testDefaultsBranchScopedWritePayloadToTheAssignedBranch(): void
    {
        $handler = new BranchScopeCapturingHandler();
        $request = $this->request('/api/v1/customers', [], [
            'id' => 10,
            'tenant_id' => 4,
            'role' => 'manager',
        ])->withMethod('POST')->withParsedBody(['name' => 'Assigned customer']);
        $response = (new BranchScopeMiddleware($this->db))->process($request, $handler);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(2, $handler->request?->getParsedBody()['branch_id']);
    }

    public function testRejectsProductAssignmentsToUnassignedBranches(): void
    {
        $handler = new BranchScopeCapturingHandler();
        $request = $this->request('/api/v1/products', [], [
            'id' => 10,
            'tenant_id' => 4,
            'role' => 'manager',
        ])->withMethod('POST')->withParsedBody([
            'name' => 'Assigned product',
            'branch_assignments' => ['branch_ids' => [1]],
        ]);
        $response = (new BranchScopeMiddleware($this->db))->process($request, $handler);

        self::assertSame(403, $response->getStatusCode());
        self::assertFalse($handler->called);
    }

    public function testChecksBranchIdsInBranchResourcePaths(): void
    {
        $handler = new BranchScopeCapturingHandler();
        $response = (new BranchScopeMiddleware($this->db))->process(
            $this->request('/api/v1/branches/1/stock'),
            $handler
        );

        self::assertSame(403, $response->getStatusCode());
        self::assertFalse($handler->called);
    }

    public function testChecksTheBranchOfARecordRequestedById(): void
    {
        $handler = new BranchScopeCapturingHandler();
        $response = (new BranchScopeMiddleware($this->db))->process(
            $this->request('/api/v1/purchases/20'),
            $handler
        );

        self::assertSame(403, $response->getStatusCode());
        self::assertFalse($handler->called);
    }

    public function testChecksRepairOrderBranchAndDefaultsRepairWrites(): void
    {
        $middleware = new BranchScopeMiddleware($this->db);

        $unauthorizedHandler = new BranchScopeCapturingHandler();
        $unauthorizedResponse = $middleware->process(
            $this->request('/api/v1/repairs/30'),
            $unauthorizedHandler
        );
        self::assertSame(403, $unauthorizedResponse->getStatusCode());
        self::assertFalse($unauthorizedHandler->called);

        $writeHandler = new BranchScopeCapturingHandler();
        $writeResponse = $middleware->process(
            $this->request('/api/v1/repairs', [], [
                'id' => 10,
                'tenant_id' => 4,
                'role' => 'manager',
            ])->withMethod('POST')->withParsedBody(['customer_id' => 9]),
            $writeHandler
        );
        self::assertSame(200, $writeResponse->getStatusCode());
        self::assertSame(2, $writeHandler->request?->getParsedBody()['branch_id']);
    }

    public function testUsesBranchAclWhenTheUserHasNoPrimaryBranch(): void
    {
        $handler = new BranchScopeCapturingHandler();
        $response = (new BranchScopeMiddleware($this->db))->process(
            $this->request('/api/v1/products', [], [
                'id' => 11,
                'tenant_id' => 4,
                'role' => 'manager',
            ]),
            $handler
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([7], $handler->request?->getAttribute('branch_scope_ids'));
        self::assertSame(7, $handler->request?->getAttribute('user')['branch_id']);
    }

    public function testRequiresExplicitBranchForMultiBranchWritesButAllowsAssignedBranchLists(): void
    {
        $middleware = new BranchScopeMiddleware($this->db);
        $multiBranchUser = ['id' => 12, 'tenant_id' => 4, 'role' => 'manager'];

        $listHandler = new BranchScopeCapturingHandler();
        $listResponse = $middleware->process(
            $this->request('/api/v1/branches', [], $multiBranchUser),
            $listHandler
        );
        self::assertSame(200, $listResponse->getStatusCode());
        self::assertSame([2, 7], $listHandler->request?->getAttribute('branch_scope_ids'));

        $writeHandler = new BranchScopeCapturingHandler();
        $writeResponse = $middleware->process(
            $this->request('/api/v1/customers', [], $multiBranchUser)
                ->withMethod('POST')
                ->withParsedBody(['name' => 'Customer']),
            $writeHandler
        );
        self::assertSame(400, $writeResponse->getStatusCode());
        self::assertFalse($writeHandler->called);
    }

    public function testPrimaryBranchIsAuthoritativeOverSecondaryAclRows(): void
    {
        $handler = new BranchScopeCapturingHandler();
        $response = (new BranchScopeMiddleware($this->db))->process(
            $this->request('/api/v1/inventory/stock', ['branch_id' => 2], [
                'id' => 13,
                'tenant_id' => 4,
                'role' => 'manager',
            ]),
            $handler
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([2], $handler->request?->getAttribute('branch_scope_ids'));
        self::assertSame(2, $handler->request?->getAttribute('user')['branch_id']);

        $secondaryHandler = new BranchScopeCapturingHandler();
        $secondaryResponse = (new BranchScopeMiddleware($this->db))->process(
            $this->request('/api/v1/inventory/stock', ['branch_id' => 7], [
                'id' => 13,
                'tenant_id' => 4,
                'role' => 'manager',
            ]),
            $secondaryHandler
        );
        self::assertSame(403, $secondaryResponse->getStatusCode());
        self::assertFalse($secondaryHandler->called);
    }

    public function testAdministratorsCanSelectAnotherBranch(): void
    {
        $handler = new BranchScopeCapturingHandler();
        $response = (new BranchScopeMiddleware($this->db))->process(
            $this->request('/api/v1/inventory/stock', ['branchId' => 1], [
                'id' => 10,
                'tenant_id' => 4,
                'role' => 'admin',
            ]),
            $handler
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($handler->called);
        self::assertSame(1, $handler->request?->getQueryParams()['branch_id']);
    }

    public function testManagersAreNotExemptFromSessionBranchScope(): void
    {
        $handler = (new ReflectionClass(SessionsHandler::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(SessionsHandler::class, 'canViewAllBranches');
        $method->setAccessible(true);

        self::assertFalse($method->invoke($handler, ['id' => 10, 'tenant_id' => 4, 'role' => 'manager']));
        self::assertTrue($method->invoke($handler, ['id' => 10, 'tenant_id' => 4, 'role' => 'admin']));

        $returnsMethod = new ReflectionMethod(ReturnsHandler::class, 'canViewAllBranches');
        $returnsMethod->setAccessible(true);
        $returnsHandler = (new ReflectionClass(ReturnsHandler::class))->newInstanceWithoutConstructor();
        self::assertFalse($returnsMethod->invoke($returnsHandler, ['id' => 10, 'tenant_id' => 4, 'role' => 'manager']));
        self::assertTrue($returnsMethod->invoke($returnsHandler, ['id' => 10, 'tenant_id' => 4, 'role' => 'admin']));
    }

    private function request(string $path, array $query = [], array $user = [
        'id' => 10,
        'tenant_id' => 4,
        'role' => 'manager',
    ]): ServerRequestInterface {
        return (new ServerRequestFactory())
            ->createServerRequest('GET', $path)
            ->withQueryParams($query)
            ->withAttribute('tenant_id', 4)
            ->withAttribute('user', $user);
    }
}

final class BranchScopeCapturingHandler implements RequestHandlerInterface
{
    public bool $called = false;
    public ?ServerRequestInterface $request = null;

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->called = true;
        $this->request = $request;
        return new Response();
    }
}

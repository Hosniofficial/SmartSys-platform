<?php

declare(strict_types=1);

use App\Handlers\ProductBranchHandler;
use DI\Container;
use PHPUnit\Framework\TestCase;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class ProductBranchOpeningBalanceAuthorizationTest extends TestCase
{
    public function testPostRouteRequiresOpeningBalancePermission(): void
    {
        $db = $this->createPermissionDatabase();
        $container = new Container();
        $container->set(PDO::class, $db);

        AppFactory::setContainer($container);
        $app = AppFactory::create();
        $app->group('/api/v1', function ($group) use ($container): void {
            (require __DIR__ . '/../../app/routes/product-branch.php')($group, $container);
        });
        $app->addRoutingMiddleware();

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/api/v1/product-branch/opening-balance/post')
            ->withHeader('X-Tenant-Id', '10')
            ->withParsedBody([])
            ->withAttribute('tenant_id', 10)
            ->withAttribute('user', ['id' => 1, 'tenant_id' => 10, 'role' => 'employee']);

        self::assertSame(403, $app->handle($request)->getStatusCode());

        $db->exec("INSERT INTO permissions VALUES (1, 'accounting.opening_balance.commit', NULL, 1)");
        $db->exec('INSERT INTO role_permissions VALUES (4, 1, NULL)');

        self::assertSame(422, $app->handle($request)->getStatusCode());
    }

    public function testMappingBranchMustMatchTheAuthenticatedUsersScope(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE product_branch_gl_mapping (id INTEGER PRIMARY KEY, tenant_id INTEGER, product_id INTEGER, branch_id INTEGER)');
        $db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, tenant_id INTEGER, name TEXT)');
        $db->exec('CREATE TABLE branches (id INTEGER PRIMARY KEY, tenant_id INTEGER, name TEXT, cost_center_id INTEGER)');
        $db->exec("INSERT INTO products VALUES (12, 10, 'Test product')");
        $db->exec("INSERT INTO branches VALUES (2, 10, 'Other branch', NULL)");
        $db->exec('INSERT INTO product_branch_gl_mapping VALUES (8, 10, 12, 2)');

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/api/v1/product-branch/opening-balance/post')
            ->withHeader('X-Tenant-Id', '10')
            ->withParsedBody([
                'mapping_id' => 8,
                'branch_id' => 1,
                'quantity' => 2,
                'unit_cost' => 5,
            ])
            ->withAttribute('tenant_id', 10)
            ->withAttribute('user', [
                'id' => 7,
                'tenant_id' => 10,
                'role' => 'inventory_clerk',
                'branch_id' => 1,
            ])
            ->withAttribute('branch_scope_ids', [1]);

        $response = (new ProductBranchHandler($db))->postOpeningBalance($request, new Response());

        self::assertSame(403, $response->getStatusCode());
        self::assertFalse($db->inTransaction());
    }

    private function createPermissionDatabase(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, tenant_id INTEGER, role_id INTEGER, is_owner INTEGER NOT NULL DEFAULT 0)');
        $db->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT NOT NULL, tenant_id INTEGER, is_system_role INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1)');
        $db->exec('CREATE TABLE users_role (user_id INTEGER NOT NULL, role_id INTEGER NOT NULL, tenant_id INTEGER)');
        $db->exec('CREATE TABLE role_permissions (role_id INTEGER NOT NULL, permission_id INTEGER NOT NULL, tenant_id INTEGER)');
        $db->exec('CREATE TABLE permissions (id INTEGER PRIMARY KEY, name TEXT NOT NULL, tenant_id INTEGER, is_active INTEGER NOT NULL DEFAULT 1)');
        $db->exec('CREATE TABLE permission_overrides (tenant_id INTEGER NOT NULL, subject_type TEXT NOT NULL, subject_id INTEGER NOT NULL, permission_id INTEGER NOT NULL, effect TEXT NOT NULL)');
        $db->exec("INSERT INTO users VALUES (1, 10, 4, 0)");
        $db->exec("INSERT INTO roles VALUES (4, 'employee', 10, 0, 1)");
        $db->exec('INSERT INTO users_role VALUES (1, 4, 10)');

        return $db;
    }
}

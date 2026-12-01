<?php

declare(strict_types=1);

use App\Middleware\PermissionMiddleware;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

/**
 * Several PermissionMiddleware instances can wrap one route (group + route level). The permission
 * queries must run once per request, and the security decision must not change.
 */
final class PermissionMiddlewareReuseTest extends TestCase
{
    private CountingPdo $db;

    protected function setUp(): void
    {
        $this->db = new CountingPdo('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, tenant_id INTEGER NULL, role_id INTEGER NULL, is_owner INTEGER NOT NULL DEFAULT 0)');
        $this->db->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT NOT NULL, tenant_id INTEGER NULL, is_system_role INTEGER NOT NULL DEFAULT 0)');
        $this->db->exec('CREATE TABLE users_role (user_id INTEGER NOT NULL, role_id INTEGER NOT NULL, tenant_id INTEGER NULL, PRIMARY KEY (user_id, role_id))');
        $this->db->exec('CREATE TABLE role_permissions (role_id INTEGER NOT NULL, permission_id INTEGER NOT NULL, tenant_id INTEGER NULL, PRIMARY KEY (role_id, permission_id))');
        $this->db->exec('CREATE TABLE permissions (id INTEGER PRIMARY KEY, name TEXT NOT NULL, tenant_id INTEGER NULL, is_active INTEGER NOT NULL DEFAULT 1)');
        $this->db->exec("CREATE TABLE permission_overrides (tenant_id INTEGER NOT NULL, subject_type TEXT NOT NULL, subject_id INTEGER NOT NULL, permission_id INTEGER NOT NULL, effect TEXT NOT NULL, reason TEXT NOT NULL, created_by INTEGER NOT NULL, updated_at TEXT NULL, PRIMARY KEY (tenant_id, subject_type, subject_id, permission_id))");
        $this->db->exec("INSERT INTO users VALUES (1, 10, 4, 0)");
        $this->db->exec("INSERT INTO roles VALUES (4, 'employee', NULL, 1)");
        $this->db->exec("INSERT INTO permissions VALUES (1, 'product.view', NULL, 1), (2, 'product.create', NULL, 1)");
        $this->db->exec("INSERT INTO role_permissions VALUES (4, 1, NULL)");
        $this->db->exec("INSERT INTO users_role VALUES (1, 4, 10)");
    }

    private function request(): ServerRequestInterface
    {
        return (new ServerRequestFactory())
            ->createServerRequest('GET', '/products')
            ->withAttribute('user', ['id' => 1, 'tenant_id' => 10, 'role' => 'employee']);
    }

    private function chain(array $middlewares): RequestHandlerInterface
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };
        // First element wraps the others, like Slim's group-then-route stacking.
        foreach (array_reverse($middlewares) as $middleware) {
            $handler = new class($middleware, $handler) implements RequestHandlerInterface {
                public function __construct(private PermissionMiddleware $mw, private RequestHandlerInterface $next)
                {
                }

                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return $this->mw->process($request, $this->next);
                }
            };
        }

        return $handler;
    }

    public function testStackedMiddlewareResolvesPermissionsOnlyOnce(): void
    {
        $single = $this->chain([PermissionMiddleware::require('product.view', $this->db)]);
        $single->handle($this->request()); // warm-up: the roles schema lookup is cached per connection
        $before = $this->db->statements;
        $single->handle($this->request());
        $perRequestSingle = $this->db->statements - $before;
        self::assertGreaterThan(0, $perRequestSingle);

        $stacked = $this->chain([
            PermissionMiddleware::require('product.view', $this->db),
            PermissionMiddleware::require('product.view', $this->db),
            PermissionMiddleware::require('product.view', $this->db),
        ]);
        $before = $this->db->statements;
        $response = $stacked->handle($this->request());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($perRequestSingle, $this->db->statements - $before, 'three stacked checks must cost the same as one');
    }

    public function testReusedGrantsDoNotWeakenALaterStricterCheck(): void
    {
        $stacked = $this->chain([
            PermissionMiddleware::require('product.view', $this->db),
            PermissionMiddleware::require('product.create', $this->db),
        ]);

        self::assertSame(403, $stacked->handle($this->request())->getStatusCode());
    }

    public function testGrantsAreNotReusedAcrossDifferentUsers(): void
    {
        $this->db->exec("INSERT INTO users VALUES (2, 10, 4, 0)");
        $this->db->exec("INSERT INTO users_role VALUES (2, 4, 10)");

        $chain = $this->chain([PermissionMiddleware::require('product.view', $this->db)]);
        $other = $this->request()
            ->withAttribute('user', ['id' => 2, 'tenant_id' => 10, 'role' => 'employee'])
            ->withAttribute('granted_permissions', ['product.create'])
            ->withAttribute('granted_permissions_user_id', 1);

        // Stale grants that belong to user 1 must be ignored for user 2 and re-resolved from the database.
        self::assertSame(200, $chain->handle($other)->getStatusCode());
    }
}

final class CountingPdo extends PDO
{
    public int $statements = 0;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->statements++;

        return parent::prepare($query, $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->statements++;

        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}

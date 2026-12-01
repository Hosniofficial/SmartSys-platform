<?php

declare(strict_types=1);

use App\Traits\AuthorizesRequests;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

/** can() must reuse the grants PermissionMiddleware resolved for the same user and request. */
final class AuthorizesRequestsReuseTest extends TestCase
{
    private function subject(): object
    {
        return new class {
            use AuthorizesRequests;

            public function check(ServerRequestInterface $request, string $permission): bool
            {
                return $this->can($request, $permission);
            }
        };
    }

    private function request(int $userId = 5): ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest('GET', '/x')
            ->withAttribute('user', ['id' => $userId, 'tenant_id' => 3, 'role' => 'employee']);
    }

    public function testReusesGrantsResolvedEarlierInTheSameRequest(): void
    {
        $request = $this->request()
            ->withAttribute('granted_permissions', ['product.view', 'sale.view'])
            ->withAttribute('granted_permissions_user_id', 5);

        // The subject has no database at all, so any answer here comes from the cached grants.
        $subject = $this->subject();
        self::assertTrue($subject->check($request, 'product.view'));
        self::assertTrue($subject->check($request, 'sale.view'));
        self::assertFalse($subject->check($request, 'product.delete'));
    }

    public function testGrantsOfAnotherUserAreNeverReused(): void
    {
        $request = $this->request(5)
            ->withAttribute('granted_permissions', ['product.view'])
            ->withAttribute('granted_permissions_user_id', 99);

        self::assertFalse($this->subject()->check($request, 'product.view'));
    }

    public function testWithoutCachedGrantsAndWithoutDatabaseAccessIsDenied(): void
    {
        self::assertFalse($this->subject()->check($this->request(), 'product.view'));
    }
}

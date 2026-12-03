<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\CorsMiddleware;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class CorsMiddlewareTest extends TestCase
{
    public function testExposesProductTruncationHeaderToBrowserClients(): void
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/products')
            ->withHeader('Origin', 'https://app.example.test');
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return (new Response())->withHeader('X-Result-Truncated', 'true');
            }
        };

        $response = (new CorsMiddleware())->process($request, $handler);

        self::assertSame('true', $response->getHeaderLine('X-Result-Truncated'));
        self::assertStringContainsString(
            'X-Result-Truncated',
            $response->getHeaderLine('Access-Control-Expose-Headers')
        );
    }
}

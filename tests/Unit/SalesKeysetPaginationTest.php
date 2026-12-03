<?php

declare(strict_types=1);

use App\Handlers\SalesHandler;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class SalesKeysetPaginationTest extends TestCase
{
    public function testCursorPagesAreStableAcrossTiedTimestampsAndCanNavigateBack(): void
    {
        $db = $this->createDatabase();
        $handler = new SalesHandler($db);

        $firstPage = $this->request($handler, [
            'cursor' => '1',
            'page' => 1,
            'per_page' => 2,
            'sort' => 'created_at',
            'order' => 'desc',
        ]);
        self::assertSame([5, 4], $this->saleIds($firstPage));
        self::assertTrue($firstPage['meta']['hasNext']);
        self::assertFalse($firstPage['meta']['hasPrevious']);
        self::assertArrayNotHasKey('total', $firstPage['meta']);

        $secondPage = $this->request($handler, [
            'cursor' => '1',
            'cursor_at' => '2026-12-01 10:00:00',
            'cursor_id' => 4,
            'cursor_direction' => 'next',
            'page' => 2,
            'per_page' => 2,
            'sort' => 'created_at',
            'order' => 'desc',
        ]);
        self::assertSame([3, 2], $this->saleIds($secondPage));
        self::assertTrue($secondPage['meta']['hasNext']);
        self::assertTrue($secondPage['meta']['hasPrevious']);

        $previousPage = $this->request($handler, [
            'cursor' => '1',
            'cursor_at' => '2026-12-01 10:00:00',
            'cursor_id' => 3,
            'cursor_direction' => 'previous',
            'page' => 1,
            'per_page' => 2,
            'sort' => 'created_at',
            'order' => 'desc',
        ]);
        self::assertSame([5, 4], $this->saleIds($previousPage));
        self::assertFalse($previousPage['meta']['hasPrevious']);
        self::assertTrue($previousPage['meta']['hasNext']);
    }

    public function testIdCursorPagesCanNavigateForwardAndBack(): void
    {
        $handler = new SalesHandler($this->createDatabase());

        $firstPage = $this->request($handler, [
            'cursor' => '1',
            'page' => 1,
            'per_page' => 2,
            'sort' => 'id',
            'order' => 'asc',
        ]);
        self::assertSame([1, 2], $this->saleIds($firstPage));

        $secondPage = $this->request($handler, [
            'cursor' => '1',
            'cursor_id' => 2,
            'cursor_direction' => 'next',
            'page' => 2,
            'per_page' => 2,
            'sort' => 'id',
            'order' => 'asc',
        ]);
        self::assertSame([3, 4], $this->saleIds($secondPage));

        $previousPage = $this->request($handler, [
            'cursor' => '1',
            'cursor_id' => 3,
            'cursor_direction' => 'previous',
            'page' => 1,
            'per_page' => 2,
            'sort' => 'id',
            'order' => 'asc',
        ]);
        self::assertSame([1, 2], $this->saleIds($previousPage));
    }

    public function testCursorRejectsMalformedAnchors(): void
    {
        $handler = new SalesHandler($this->createDatabase());
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/sales')
            ->withAttribute('tenant_id', 1)
            ->withAttribute('user', ['tenant_id' => 1, 'role' => 'admin'])
            ->withQueryParams([
                'cursor' => '1',
                'cursor_at' => 'not-a-date',
                'cursor_id' => 3,
            ]);

        $response = $handler->list($request, new Response());
        $decoded = json_decode((string) $response->getBody(), true);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('error', $decoded['status'] ?? null);
    }

    private function request(SalesHandler $handler, array $query): array
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/sales')
            ->withAttribute('tenant_id', 1)
            ->withAttribute('user', ['tenant_id' => 1, 'role' => 'admin'])
            ->withQueryParams($query);

        $response = $handler->list($request, new Response());
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }

    private function saleIds(array $response): array
    {
        return array_map(
            static fn (array $sale): int => (int) $sale['id'],
            $response['data']['items'] ?? []
        );
    }

    private function createDatabase(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE sales (
            id INTEGER PRIMARY KEY,
            tenant_id INTEGER NOT NULL,
            customer_id INTEGER,
            user_id INTEGER,
            branch_id INTEGER,
            created_at TEXT NOT NULL,
            total_amount REAL NOT NULL,
            net_total_amount REAL,
            tax_amount REAL,
            status TEXT NOT NULL,
            discount_type TEXT,
            discount_value REAL
        )');
        $db->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, tenant_id INTEGER, name TEXT)');
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, tenant_id INTEGER, name TEXT)');
        $db->exec('CREATE TABLE payments (
            id INTEGER PRIMARY KEY, sale_id INTEGER, tenant_id INTEGER, amount REAL,
            status TEXT, is_draft INTEGER, type TEXT, payment_date TEXT
        )');
        $db->exec('CREATE TABLE customer_payment_allocations (
            sale_id INTEGER, tenant_id INTEGER, payment_id INTEGER, allocated_amount REAL
        )');
        $db->exec('CREATE TABLE returns (
            id INTEGER PRIMARY KEY, sale_id INTEGER, tenant_id INTEGER, return_type TEXT,
            grand_total REAL, paid_amount REAL
        )');
        $db->exec('CREATE TABLE return_credit_allocations (
            sale_id INTEGER, tenant_id INTEGER, allocated_amount REAL
        )');

        $insert = $db->prepare(
            "INSERT INTO sales (id, tenant_id, created_at, total_amount, net_total_amount, tax_amount, status)
             VALUES (?, 1, '2026-12-01 10:00:00', 100, 100, 0, 'draft')"
        );
        for ($id = 1; $id <= 5; $id++) {
            $insert->execute([$id]);
        }

        return $db;
    }
}

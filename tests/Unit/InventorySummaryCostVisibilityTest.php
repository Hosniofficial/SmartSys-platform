<?php

declare(strict_types=1);

use App\Handlers\InventoryHandler;
use App\Security\Permissions;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class InventorySummaryCostVisibilityTest extends TestCase
{
    public function testSummaryDoesNotReturnInventoryValueWithoutPurchaseCostPermission(): void
    {
        $db = $this->database();
        $request = $this->request([Permissions::INVENTORY_VIEW]);

        $response = (new InventoryHandler($db))->getSummary($request, new Response());
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(1, $body['data']['totalProducts']);
        self::assertNull($body['data']['totalValue']);
    }

    public function testSummaryReturnsInventoryValueWithPurchaseCostPermission(): void
    {
        $db = $this->database();
        $request = $this->request([
            Permissions::INVENTORY_VIEW,
            Permissions::PRODUCT_PURCHASE_PRICE_VIEW,
        ]);

        $response = (new InventoryHandler($db))->getSummary($request, new Response());
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(20, $body['data']['totalValue']);
    }

    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE products (
            id INTEGER PRIMARY KEY,
            tenant_id INTEGER,
            active INTEGER,
            min_quantity REAL,
            purchase_price REAL
        )');
        $db->exec('CREATE TABLE branch_products (
            product_id INTEGER,
            tenant_id INTEGER,
            branch_id INTEGER,
            quantity REAL,
            minimum_quantity REAL,
            quantity_cost REAL
        )');
        $db->exec('INSERT INTO products VALUES (1, 5, 1, 2, 10)');
        $db->exec('INSERT INTO branch_products VALUES (1, 5, 8, 2, 2, NULL)');

        return $db;
    }

    private function request(array $permissions)
    {
        return (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/inventory/summary')
            ->withAttribute('tenant_id', 5)
            ->withAttribute('user', ['id' => 17])
            ->withAttribute('granted_permissions', $permissions)
            ->withAttribute('granted_permissions_user_id', 17);
    }
}

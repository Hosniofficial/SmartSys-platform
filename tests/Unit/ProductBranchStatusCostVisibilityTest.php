<?php

declare(strict_types=1);

use App\Handlers\ProductBranchHandler;
use App\Security\Permissions;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class ProductBranchStatusCostVisibilityTest extends TestCase
{
    public function testStatusHidesCostFieldsWithoutPurchaseCostPermission(): void
    {
        $response = $this->request([Permissions::INVENTORY_VIEW]);
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertNull($body['data']['products'][0]['averageCost']);
        self::assertNull($body['data']['products'][0]['glValue']);
    }

    public function testStatusReturnsCostFieldsWithPurchaseCostPermission(): void
    {
        $response = $this->request([
            Permissions::INVENTORY_VIEW,
            Permissions::PRODUCT_PURCHASE_PRICE_VIEW,
        ]);
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertEquals(10, $body['data']['products'][0]['averageCost']);
        self::assertEquals(20, $body['data']['products'][0]['glValue']);
    }

    private function request(array $permissions): Response
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE products (
            id INTEGER,
            tenant_id INTEGER,
            name TEXT,
            product_code TEXT,
            has_batch_number INTEGER,
            has_expiry_date INTEGER,
            has_serial_number INTEGER
        )');
        $db->exec('CREATE TABLE branches (id INTEGER, tenant_id INTEGER, name TEXT)');
        $db->exec('CREATE TABLE product_branch_gl_mapping (
            id INTEGER,
            tenant_id INTEGER,
            product_id INTEGER,
            branch_id INTEGER,
            activation_status TEXT,
            gl_reconciliation_status TEXT,
            average_cost REAL,
            last_gl_posting_date TEXT,
            inventory_gl_account_id INTEGER
        )');
        $db->exec('CREATE TABLE branch_products (
            product_id INTEGER,
            branch_id INTEGER,
            tenant_id INTEGER,
            quantity REAL
        )');
        $db->exec('CREATE TABLE accounts (id INTEGER, tenant_id INTEGER, code TEXT, name TEXT)');
        $db->exec("INSERT INTO products VALUES (1, 5, 'Sample', 'P-1', 0, 0, 0)");
        $db->exec("INSERT INTO branches VALUES (2, 5, 'Main')");
        $db->exec("INSERT INTO product_branch_gl_mapping VALUES
            (3, 5, 1, 2, 'ACTIVE_IN_BRANCH', 'PENDING', 10, NULL, NULL)");
        $db->exec('INSERT INTO branch_products VALUES (1, 2, 5, 2)');

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/product-branch/status')
            ->withAttribute('tenant_id', 5)
            ->withAttribute('granted_permissions', $permissions);

        return (new ProductBranchHandler($db))->getProductsStatus($request, new Response());
    }
}

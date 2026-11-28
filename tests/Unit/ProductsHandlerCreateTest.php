<?php

declare(strict_types=1);

use App\Handlers\ProductsHandler;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class ProductsHandlerCreateTest extends TestCase
{
    public function testCreateInsertsProductCodeBeforeFinalizingGeneratedSku(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec(
            'CREATE TABLE products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_code TEXT NOT NULL,
                name TEXT NOT NULL,
                sale_price NUMERIC NOT NULL,
                purchase_price NUMERIC,
                min_sale_price NUMERIC,
                fixed_discount_percentage NUMERIC NOT NULL DEFAULT 0,
                min_quantity NUMERIC,
                description TEXT,
                active INTEGER NOT NULL,
                category_id INTEGER,
                barcode TEXT,
                unit_id INTEGER,
                has_expiry_date INTEGER NOT NULL DEFAULT 0,
                has_serial_number INTEGER NOT NULL DEFAULT 0,
                has_batch_number INTEGER NOT NULL DEFAULT 0,
                tenant_id INTEGER NOT NULL,
                product_type TEXT NOT NULL,
                default_expiry_date TEXT,
                default_batch_number TEXT,
                default_serial_number TEXT
            )'
        );

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/api/v1/products')
            ->withAttribute('tenant_id', 4)
            ->withParsedBody([
                'name' => 'Test product',
                'sale_price' => 10,
                'product_type' => 'stock',
            ]);

        $response = (new ProductsHandler($db))->create($request, new Response());
        $product = $db->query('SELECT product_code FROM products WHERE id = 1')->fetch(PDO::FETCH_ASSOC);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('PRD-000001', $product['product_code']);
    }
}

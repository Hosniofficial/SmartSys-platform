<?php

declare(strict_types=1);

use App\Handlers\WarrantyHandler;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class WarrantyHandlerCreateTest extends TestCase
{
    public function testCreateTreatsBlankPurchaseDateAsNullAndPersistsItems(): void
    {
        $db = $this->createDatabase();
        $db->exec('INSERT INTO products (id) VALUES (1)');

        $response = (new WarrantyHandler($db))->create($this->request([
            'purchase_date' => '',
            'items' => [
                ['product_id' => 1, 'quantity' => 1, 'issue_notes' => 'Test only'],
            ],
        ]), new Response());

        $request = $db->query('SELECT purchase_date FROM warranty_requests WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        $itemCount = (int) $db->query('SELECT COUNT(*) FROM warranty_items')->fetchColumn();

        self::assertSame(200, $response->getStatusCode());
        self::assertNull($request['purchase_date']);
        self::assertSame(1, $itemCount);
    }

    public function testCreateRollsBackRequestWhenItemInsertFails(): void
    {
        $db = $this->createDatabase();
        $db->exec('INSERT INTO products (id) VALUES (1)');

        $response = (new WarrantyHandler($db))->create($this->request([
            'items' => [
                ['product_id' => 999, 'quantity' => 1, 'issue_notes' => 'Test only'],
            ],
        ]), new Response());

        $requestCount = (int) $db->query('SELECT COUNT(*) FROM warranty_requests')->fetchColumn();

        self::assertSame(500, $response->getStatusCode());
        self::assertSame(0, $requestCount);
    }

    private function request(array $data)
    {
        return (new ServerRequestFactory())
            ->createServerRequest('POST', '/api/v1/warranty/requests')
            ->withAttribute('tenant_id', 4)
            ->withAttribute('user', ['id' => 7])
            ->withParsedBody(array_merge([
                'customer_id' => null,
                'invoice_id' => null,
                'status' => 'open',
                'priority' => 'medium',
                'issue_description' => 'Production test record',
                'product_serial' => 'PROD-TEST-SERIAL',
                'purchase_date' => null,
                'items' => [],
            ], $data));
    }

    private function createDatabase(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA foreign_keys = ON');
        $db->sqliteCreateFunction('NOW', static fn (): string => date('Y-m-d H:i:s'));
        $db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY)');
        $db->exec(
            'CREATE TABLE warranty_requests (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tenant_id INTEGER NOT NULL,
                customer_id INTEGER,
                invoice_id INTEGER,
                status TEXT NOT NULL,
                priority TEXT NOT NULL,
                issue_description TEXT,
                purchase_date TEXT,
                product_serial TEXT,
                created_by INTEGER NOT NULL,
                assigned_to INTEGER,
                sla_due_at TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $db->exec(
            'CREATE TABLE warranty_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tenant_id INTEGER NOT NULL,
                warranty_request_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                quantity NUMERIC NOT NULL,
                issue_notes TEXT,
                created_at TEXT NOT NULL,
                FOREIGN KEY (warranty_request_id) REFERENCES warranty_requests(id) ON DELETE CASCADE,
                FOREIGN KEY (product_id) REFERENCES products(id)
            )'
        );

        return $db;
    }
}

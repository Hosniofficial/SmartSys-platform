<?php

declare(strict_types=1);

use App\Handlers\BranchInventoryReportHandler;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class BranchInventoryTransferReportTest extends TestCase
{
    public function testBranchReportCountsOnlyTheRelevantTransferLegAndTenantReportBalancesOut(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE products (
            id INTEGER PRIMARY KEY, tenant_id INTEGER, name TEXT, purchase_price REAL
        )');
        $db->exec('CREATE TABLE branches (id INTEGER PRIMARY KEY, name TEXT)');
        $db->exec('CREATE TABLE inventory_transactions (
            id INTEGER PRIMARY KEY, tenant_id INTEGER, movement_date TEXT, reference_type TEXT,
            reference_id INTEGER, movement_type TEXT, quantity REAL, notes TEXT, product_id INTEGER,
            unit_cost REAL, branch_from INTEGER, branch_to INTEGER,
            serial TEXT, batch_number TEXT, expiry_date TEXT
        )');
        $db->exec('CREATE TABLE branch_products (
            tenant_id INTEGER, branch_id INTEGER, product_id INTEGER, quantity REAL, quantity_cost REAL
        )');
        $db->exec("INSERT INTO products VALUES (7, 4, 'Test product', 5)");
        $db->exec("INSERT INTO branches VALUES (1, 'Source'), (2, 'Destination')");
        $db->exec("INSERT INTO branch_products VALUES (4, 1, 7, 7, 35), (4, 2, 7, 3, 15)");
        $db->exec("INSERT INTO inventory_transactions VALUES
            (1, 4, '2026-11-01 09:00:00', 'initial_stock', 1, 'initial_stock', 10, 'Opening stock', 7, 5, NULL, 1, NULL, 'OPEN-01', '2027-11-01'),
            (2, 4, '2026-11-02 09:00:00', 'transfer', 17, 'transfer_out', 3, 'Transfer out', 7, 5, 1, 2, NULL, NULL, NULL),
            (3, 4, '2026-11-02 09:00:00', 'transfer', 17, 'transfer_in', 3, 'Transfer in', 7, 5, 1, 2, NULL, NULL, NULL)");

        $handler = new BranchInventoryReportHandler($db);
        $source = $this->fetchReport($handler, ['branch_id' => 1]);
        $destination = $this->fetchReport($handler, ['branch_id' => 2]);
        $tenantTransfers = $this->fetchReport($handler, ['type' => 'transfer']);
        $tenantAll = $this->fetchReport($handler);
        $openingStock = $this->fetchReport($handler, [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-01',
            'branch_id' => 1,
        ]);

        self::assertCount(1, $source['items']);
        self::assertSame('transfer_out', $source['items'][0]['type']);
        self::assertSame('Source', $source['items'][0]['fromBranch']);
        self::assertSame('Destination', $source['items'][0]['toBranch']);
        self::assertEquals(3.0, $source['items'][0]['out']);
        self::assertEquals(0.0, $source['items'][0]['in']);
        self::assertEquals(7.0, $source['finalBalance']);

        self::assertCount(1, $destination['items']);
        self::assertSame('transfer_in', $destination['items'][0]['type']);
        self::assertEquals(0.0, $destination['items'][0]['out']);
        self::assertEquals(3.0, $destination['items'][0]['in']);
        self::assertEquals(3.0, $destination['finalBalance']);

        self::assertCount(2, $tenantTransfers['items']);
        self::assertEquals(10.0, $tenantAll['finalBalance']);
        self::assertSame('initialStock', $openingStock['items'][0]['type']);
        self::assertSame('OPEN-01', $openingStock['items'][0]['batchNumber']);
        self::assertSame('2027-11-01', $openingStock['items'][0]['expiryDate']);
    }

    private function fetchReport(BranchInventoryReportHandler $handler, array $filters = []): array
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/branches/reports/inventory/movements')
            ->withAttribute('tenant_id', 4)
            ->withQueryParams(array_merge([
                'start_date' => '2026-11-02',
                'end_date' => '2026-11-02',
            ], $filters));
        $response = $handler->inventoryMovementsReport($request, new Response(), []);
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('success', $body['status'] ?? null);
        return $body['data'];
    }
}

<?php

declare(strict_types=1);

use App\Handlers\ProductsHandler;
use App\Services\CostingService;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Tests\Integration\Support\MySqlSchemaDumpImporter;

/**
 * Guards the scalability work against a real MySQL schema:
 *  - batch COGS gives exactly the same numbers as the per-sale calculation it replaces,
 *  - the product catalog endpoint paginates, searches, is capped, and survives huge id lists.
 */
final class ScalabilityMySqlIntegrationTest extends TestCase
{
    private static ?mysqli $server = null;
    private static ?PDO $db = null;
    private static ?string $schema = null;
    private static int $tenant;
    private static int $user;
    /** @var array<int,int> */
    private static array $saleIds = [];
    private static ?string $previousCap = null;

    public static function setUpBeforeClass(): void
    {
        if (getenv('RUN_MYSQL_SCALE_TESTS') !== '1') {
            self::markTestSkipped('Set RUN_MYSQL_SCALE_TESTS=1 to create an isolated temporary MySQL schema.');
        }

        \Dotenv\Dotenv::createImmutable(dirname(__DIR__, 2))->safeLoad();
        $host = (string) ($_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost');
        if (!in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)) {
            self::fail('Refusing MySQL integration tests unless DB_HOST is local.');
        }
        $port = (int) ($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: 3306);
        $username = (string) ($_ENV['DB_USERNAME'] ?? getenv('DB_USERNAME') ?: 'root');
        $password = (string) ($_ENV['DB_PASSWORD'] ?? getenv('DB_PASSWORD') ?: '');

        self::$schema = 'smartsys_scale_it_' . bin2hex(random_bytes(8));
        self::$server = new mysqli($host, $username, $password, '', $port);
        self::$server->set_charset('utf8mb4');
        self::$server->query('CREATE DATABASE `' . self::$schema . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        self::$server->select_db(self::$schema);

        try {
            MySqlSchemaDumpImporter::import(self::$server, __DIR__ . '/Fixtures/mysql_schema.sql');
            self::$db = new PDO(
                "mysql:host={$host};port={$port};dbname=" . self::$schema . ';charset=utf8mb4',
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            self::seed();
        } catch (Throwable $error) {
            self::dropSchema();
            throw $error;
        }

        self::$previousCap = isset($_ENV['PRODUCTS_LIST_MAX_ROWS']) ? (string) $_ENV['PRODUCTS_LIST_MAX_ROWS'] : null;
    }

    public static function tearDownAfterClass(): void
    {
        self::dropSchema();
        if (self::$previousCap === null) {
            unset($_ENV['PRODUCTS_LIST_MAX_ROWS']);
        } else {
            $_ENV['PRODUCTS_LIST_MAX_ROWS'] = self::$previousCap;
        }
    }

    protected function tearDown(): void
    {
        unset($_ENV['PRODUCTS_LIST_MAX_ROWS']);
    }

    private static function dropSchema(): void
    {
        self::$db = null;
        if (self::$schema !== null && self::$server instanceof mysqli) {
            self::$server->query('DROP DATABASE IF EXISTS `' . self::$schema . '`');
        }
        self::$schema = null;
        if (self::$server instanceof mysqli) {
            self::$server->close();
            self::$server = null;
        }
    }

    private static function seed(): void
    {
        mt_srand(42);
        $db = self::$db;
        $db->exec("INSERT INTO plans (code, name, price, currency, billing_cycle_days, features_json, is_active)
                   VALUES ('scale-it', 'Scale IT', 0, 'EGP', 30, '{}', 1)");
        $planId = (int) $db->lastInsertId();
        $db->prepare("INSERT INTO tenants (company_name, plan_id, status) VALUES ('Scale IT', ?, 'active')")->execute([$planId]);
        self::$tenant = (int) $db->lastInsertId();
        $db->prepare(
            "INSERT INTO users (username, password, name, status, tenant_id, email) VALUES ('scale-it-user', 'x', 'U', 'active', ?, 'scale@example.test')"
        )->execute([self::$tenant]);
        self::$user = (int) $db->lastInsertId();

        // 30 stock products (some with catalog cost 0), plus one service product that must be ignored.
        $insertProduct = $db->prepare(
            'INSERT INTO products (tenant_id, name, sale_price, product_code, barcode, active, purchase_price, product_type)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)'
        );
        for ($i = 1; $i <= 30; $i++) {
            $insertProduct->execute([self::$tenant, sprintf('Item %02d', $i), 20 + $i, "SKU-{$i}", sprintf('600000000%04d', $i), $i % 5 === 0 ? 0 : 5 + $i, 'stock']);
        }
        $insertProduct->execute([self::$tenant, 'Service A', 100, 'SVC-1', '7000000000001', 0, 'service']);
        $productIds = array_map('intval', $db->query('SELECT id FROM products ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));

        // Purchase history on different days with different costs (weighted average cost depends on the day).
        $insertPurchase = $db->prepare(
            "INSERT INTO purchases (tenant_id, supplier_id, invoice_number, invoice_date, total_amount, paid_amount, user_id, created_at, status)
             VALUES (?, NULL, ?, ?, 1000, 1000, ?, ?, 'completed')"
        );
        $insertPurchaseItem = $db->prepare(
            'INSERT INTO purchase_items (tenant_id, purchase_id, product_id, quantity, price, cost, total) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([40, 25, 12] as $n => $daysAgo) {
            $date = date('Y-m-d', strtotime("-{$daysAgo} days"));
            $insertPurchase->execute([self::$tenant, "PUR-{$n}", $date, self::$user, "{$date} 09:00:00"]);
            $purchaseId = (int) $db->lastInsertId();
            foreach (array_slice($productIds, 0, 18) as $k => $pid) {
                $cost = 4 + $k * 0.37 + $n * 1.13;
                $qty = 10 + ($k * 3) % 17;
                $insertPurchaseItem->execute([self::$tenant, $purchaseId, $pid, $qty, $cost, $cost, $qty * $cost]);
            }
        }
        // A purchase return lowers the average for a few products.
        $db->prepare(
            "INSERT INTO returns (return_number, invoice_id, invoice_number, return_type, return_date, created_by, tenant_id, status, created_at, total_amount)
             VALUES ('PR-1', 1, 'PUR-0', 'purchase', ?, ?, ?, 'completed', NOW(), 10)"
        )->execute([date('Y-m-d', strtotime('-20 days')), self::$user, self::$tenant]);
        $returnId = (int) $db->lastInsertId();
        $db->prepare('INSERT INTO return_items (return_id, product_id, tenant_id, quantity, unit_price) VALUES (?, ?, ?, 3, 5)')
            ->execute([$returnId, $productIds[0], self::$tenant]);

        // 60 sales over 30 days: mixed products (with / without history / service), quantities, conversion factors.
        $insertSale = $db->prepare(
            "INSERT INTO sales (tenant_id, customer_id, sale_date, total_amount, net_total_amount, paid_amount, status, user_id, created_at, invoice_number)
             VALUES (?, NULL, ?, 100, 100, 100, 'completed', ?, ?, ?)"
        );
        $insertItem = $db->prepare(
            'INSERT INTO sales_items (sale_id, product_id, quantity, sale_price, purchase_price, tenant_id, conversion_factor)
             VALUES (?, ?, ?, 10, ?, ?, ?)'
        );
        for ($i = 1; $i <= 60; $i++) {
            $day = date('Y-m-d', strtotime('-' . (1 + $i % 30) . ' days'));
            $time = sprintf('%02d:%02d:00', $i % 24, ($i * 7) % 60);
            $insertSale->execute([self::$tenant, $day, self::$user, "{$day} {$time}", "INV-{$i}"]);
            $saleId = (int) $db->lastInsertId();
            self::$saleIds[] = $saleId;
            $items = 1 + $i % 4;
            for ($k = 0; $k < $items; $k++) {
                $pid = $productIds[($i * 3 + $k * 5) % count($productIds)];
                $insertItem->execute([$saleId, $pid, 1 + ($i + $k) % 5, ($i + $k) % 3 === 0 ? 0 : 3.5 + $k, self::$tenant, $k % 2 === 0 ? 1 : 12]);
            }
        }
        // A sale without any items.
        $insertSale->execute([self::$tenant, date('Y-m-d'), self::$user, date('Y-m-d H:i:s'), 'INV-EMPTY']);
        self::$saleIds[] = (int) $db->lastInsertId();
    }

    private function request(array $query = []): \Psr\Http\Message\ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest('GET', '/products')
            ->withAttribute('tenant_id', self::$tenant)
            ->withAttribute('user', ['id' => self::$user, 'tenant_id' => self::$tenant, 'role' => 'admin', 'is_owner' => 1])
            ->withQueryParams($query);
    }

    public function testBatchCogsMatchesPerSaleCogsExactly(): void
    {
        $costing = new CostingService(self::$db);

        $rows = self::$db->prepare('SELECT id, created_at, sale_date FROM sales WHERE tenant_id = ? ORDER BY id');
        $rows->execute([self::$tenant]);
        $sales = $rows->fetchAll();
        self::assertGreaterThan(50, count($sales));

        $batch = $costing->computeCOGSForSales(
            self::$tenant,
            array_map(static fn (array $s): array => ['id' => (int) $s['id'], 'date' => $s['created_at']], $sales)
        );

        $nonZero = 0;
        foreach ($sales as $sale) {
            $expected = (float) $costing->computeCOGSForSale(self::$tenant, (int) $sale['id'], $sale['created_at']);
            $actual = $batch[(int) $sale['id']];
            self::assertEqualsWithDelta($expected, $actual, 1e-9, 'sale ' . $sale['id']);
            self::assertSame(round($expected, 2), round($actual, 2));
            $nonZero += $expected > 0 ? 1 : 0;
        }
        self::assertGreaterThan(40, $nonZero, 'the dataset must exercise real cost calculations');
    }

    public function testBatchCogsFallsBackToTheSaleDateWhenNoDateIsGiven(): void
    {
        $costing = new CostingService(self::$db);
        $ids = array_slice(self::$saleIds, 0, 15);

        $batch = $costing->computeCOGSForSales(self::$tenant, array_map(static fn (int $id): array => ['id' => $id, 'date' => null], $ids));

        foreach ($ids as $id) {
            self::assertEqualsWithDelta((float) $costing->computeCOGSForSale(self::$tenant, $id, null), $batch[$id], 1e-9, "sale {$id}");
        }
    }

    public function testBatchCogsUsesFarFewerQueriesThanPerSaleCosting(): void
    {
        $costing = new CostingService(self::$db);
        $payload = array_map(static fn (int $id): array => ['id' => $id, 'date' => null], self::$saleIds);

        $before = (int) self::$db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];
        $costing->computeCOGSForSales(self::$tenant, $payload);
        $batchQueries = (int) self::$db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1] - $before - 1;

        $before = (int) self::$db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];
        foreach (self::$saleIds as $id) {
            $costing->computeCOGSForSale(self::$tenant, $id, null);
        }
        $singleQueries = (int) self::$db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1] - $before - 1;

        self::assertLessThan($singleQueries / 3, $batchQueries, "batch={$batchQueries} single={$singleQueries}");
    }

    /** @return array{data: array<string,mixed>, meta: array<string,mixed>} */
    private function listProducts(array $query): array
    {
        $body = json_decode((string) (new ProductsHandler(self::$db))->getAll($this->request($query), new Response())->getBody(), true);
        self::assertSame('success', $body['status']);

        return $body;
    }

    public function testProductListPaginatesAndSearchesOnTheServer(): void
    {
        // 30 stock products + 1 active service product.
        $page2 = $this->listProducts(['per_page' => 10, 'page' => 2]);
        self::assertCount(10, $page2['data']['products']);
        self::assertSame(31, $page2['meta']['total']);
        self::assertSame(2, $page2['meta']['currentPage']);
        self::assertSame('Item 11', $page2['data']['products'][0]['name']);

        $found = $this->listProducts(['per_page' => 10, 'q' => 'Item 07']);
        self::assertCount(1, $found['data']['products']);
        self::assertSame(1, $found['meta']['total']);

        $byBarcode = $this->listProducts(['per_page' => 10, 'q' => '6000000000012']);
        self::assertCount(1, $byBarcode['data']['products']);

        // LIKE wildcards typed by a user are literals, not patterns.
        $wild = $this->listProducts(['per_page' => 10, 'q' => '%']);
        self::assertSame(0, $wild['meta']['total']);
        self::assertSame([], $wild['data']['products']);
    }

    public function testLegacyProductListIsCappedAndFlagged(): void
    {
        $handler = new ProductsHandler(self::$db);

        $_ENV['PRODUCTS_LIST_MAX_ROWS'] = '10';
        $capped = $handler->getAll($this->request(), new Response());
        self::assertCount(10, json_decode((string) $capped->getBody(), true)['data']);
        self::assertSame('true', $capped->getHeaderLine('X-Result-Truncated'));

        $_ENV['PRODUCTS_LIST_MAX_ROWS'] = '1000';
        $full = $handler->getAll($this->request(), new Response());
        self::assertCount(31, json_decode((string) $full->getBody(), true)['data']);
        self::assertSame('', $full->getHeaderLine('X-Result-Truncated'));
    }

    public function testIdLookupsAreChunkedBelowThePlaceholderLimit(): void
    {
        $method = new ReflectionMethod(ProductsHandler::class, 'fetchRowsByIds');
        $method->setAccessible(true);

        // 70,000 ids would exceed MySQL's 65,535 placeholder limit in a single statement.
        $rows = $method->invoke(
            new ProductsHandler(self::$db),
            'SELECT id FROM products WHERE id IN ({IN}) AND tenant_id = ?',
            range(1, 70000),
            [self::$tenant]
        );

        self::assertCount(31, $rows);
    }
}

<?php

declare(strict_types=1);

use App\Handlers\AccountingReportsHandler;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class AccountingReportsDrilldownTest extends TestCase
{
    public function testCashFlowDetailsApplyTenantBranchDateAndPaginationScopes(): void
    {
        $db = $this->createDrilldownDatabase();
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/reports/accounting/cash-flow/details')
            ->withAttribute('tenant_id', 5)
            ->withQueryParams([
                'reference_type' => 'cash_voucher',
                'account_id' => 1,
                'account_code' => '1002',
                'branch_id' => 4,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'page' => 1,
                'per_page' => 1,
            ]);

        $response = (new AccountingReportsHandler($db))->cashFlowDetails($request, new Response());
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertArrayHasKey('items', $body['data'] ?? [], (string) $response->getBody());
        self::assertSame(2, $body['meta']['total']);
        self::assertSame(2, $body['meta']['lastPage']);
        self::assertCount(1, $body['data']['items']);
        self::assertSame(11, $body['data']['items'][0]['journalEntryId']);
        self::assertSame('cash_voucher', $body['data']['items'][0]['sourceType']);
        self::assertSame(56, $body['data']['items'][0]['sourceId']);

        $secondPageRequest = $request->withQueryParams([
            'reference_type' => 'cash_voucher',
            'account_id' => 1,
            'account_code' => '1002',
            'branch_id' => 4,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'page' => 2,
            'per_page' => 1,
        ]);
        $secondPageResponse = (new AccountingReportsHandler($db))->cashFlowDetails($secondPageRequest, new Response());
        $secondPageBody = json_decode((string) $secondPageResponse->getBody(), true);

        self::assertSame(10, $secondPageBody['data']['items'][0]['journalEntryId']);

        $boundedRequest = $request->withQueryParams([
            'reference_type' => 'cash_voucher',
            'account_id' => 1,
            'account_code' => '1002',
            'branch_id' => 4,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'per_page' => 101,
        ]);
        $boundedResponse = (new AccountingReportsHandler($db))->cashFlowDetails($boundedRequest, new Response());
        $boundedBody = json_decode((string) $boundedResponse->getBody(), true);

        self::assertSame(200, $boundedResponse->getStatusCode(), (string) $boundedResponse->getBody());
        self::assertSame(100, $boundedBody['meta']['perPage']);
        self::assertCount(2, $boundedBody['data']['items']);
    }

    public function testJournalEntryDetailsIncludeBalancedLinesAndBranchScopedReversalLink(): void
    {
        $db = $this->createDrilldownDatabase();
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/reports/accounting/journal-entries/14')
            ->withAttribute('tenant_id', 5)
            ->withQueryParams(['branch_id' => 4]);

        $response = (new AccountingReportsHandler($db))->journalEntryDetails(
            $request,
            new Response(),
            ['entry_id' => '14']
        );
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(10, $body['data']['entry']['linkedEntryId']);
        self::assertCount(2, $body['data']['lines']);
        self::assertEquals(10, $body['data']['debitTotal']);
        self::assertEquals(10, $body['data']['creditTotal']);
        self::assertSame('cash_voucher', $body['data']['source']['type']);
        self::assertSame(55, $body['data']['source']['id']);
    }

    public function testJournalEntryDetailsHideEntriesOutsideTheSelectedBranchOrTenant(): void
    {
        $db = $this->createDrilldownDatabase();
        $handler = new AccountingReportsHandler($db);

        $wrongBranchRequest = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/reports/accounting/journal-entries/12')
            ->withAttribute('tenant_id', 5)
            ->withQueryParams(['branch_id' => 4]);
        $wrongBranchResponse = $handler->journalEntryDetails(
            $wrongBranchRequest,
            new Response(),
            ['entry_id' => '12']
        );

        $wrongTenantRequest = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/reports/accounting/journal-entries/13')
            ->withAttribute('tenant_id', 5);
        $wrongTenantResponse = $handler->journalEntryDetails(
            $wrongTenantRequest,
            new Response(),
            ['entry_id' => '13']
        );

        self::assertSame(404, $wrongBranchResponse->getStatusCode());
        self::assertSame(404, $wrongTenantResponse->getStatusCode());
    }

    public function testGenericPaymentReferenceDoesNotLinkToAnUnrelatedPaymentWithTheSameId(): void
    {
        $db = $this->createDrilldownDatabase();
        $db->exec("INSERT INTO payments VALUES (77, 5, NULL, 10, NULL, NULL, NULL, 'debt_payment')");
        $db->exec("INSERT INTO cash_transactions
            (id, tenant_id, branch_id, journal_entry_id, reference_type, reference_id)
            VALUES (77, 5, NULL, 15, 'debt_payment', 99)");
        $db->exec("INSERT INTO journal_entries VALUES
            (15, 5, '2026-12-20 10:00:00', 'دفعة عامة', 'payment', 77, 'posted', NULL, NULL, NULL, '2026-12-20')");
        $db->exec("INSERT INTO journal_entry_lines VALUES
            (11, 5, 15, 1, 'وارد', 10, 0, NULL), (12, 5, 15, 2, 'مقاصة', 0, 10, NULL)");
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/reports/accounting/journal-entries/15')
            ->withAttribute('tenant_id', 5);

        $handler = new AccountingReportsHandler($db);
        $response = $handler->journalEntryDetails(
            $request,
            new Response(),
            ['entry_id' => '15']
        );
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertNull($body['data']['source']);

        $cashFlowRequest = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/reports/accounting/cash-flow/details')
            ->withAttribute('tenant_id', 5)
            ->withQueryParams([
                'reference_type' => 'payment',
                'account_id' => 1,
                'account_code' => '1002',
            ]);
        $cashFlowResponse = $handler->cashFlowDetails($cashFlowRequest, new Response());
        $cashFlowBody = json_decode((string) $cashFlowResponse->getBody(), true);

        self::assertSame(200, $cashFlowResponse->getStatusCode(), (string) $cashFlowResponse->getBody());
        self::assertNull($cashFlowBody['data']['items'][0]['sourceType']);
    }

    public function testPurchaseReturnPaymentLinksToPurchaseReturnSource(): void
    {
        $db = $this->createDrilldownDatabase();
        $db->exec("INSERT INTO returns VALUES (70, 5, 4, NULL)");
        $db->exec("INSERT INTO payments VALUES (78, 5, NULL, NULL, NULL, 70, 16, 'payment_for_return')");
        $db->exec("INSERT INTO journal_entries VALUES
            (16, 5, '2026-12-20 10:00:00', 'رد مرتجع مشتريات', 'payment_for_return', 78, 'posted', NULL, NULL, NULL, '2026-12-20')");
        $db->exec("INSERT INTO journal_entry_lines VALUES
            (13, 5, 16, 1, 'وارد', 10, 0, NULL), (14, 5, 16, 2, 'مقاصة', 0, 10, NULL)");
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/reports/accounting/journal-entries/16')
            ->withAttribute('tenant_id', 5);
        $request = $request->withQueryParams(['branch_id' => 4]);

        $response = (new AccountingReportsHandler($db))->journalEntryDetails(
            $request,
            new Response(),
            ['entry_id' => '16']
        );
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('purchase_return', $body['data']['source']['type']);
        self::assertSame(70, $body['data']['source']['id']);
    }

    public function testCashFlowDetailsRejectInvalidPaginationValues(): void
    {
        $db = new PDO('sqlite::memory:');
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/reports/accounting/cash-flow/details')
            ->withAttribute('tenant_id', 5)
            ->withQueryParams([
                'reference_type' => 'cash_voucher',
                'account_code' => '1002',
                'per_page' => 0,
            ]);

        $response = (new AccountingReportsHandler($db))->cashFlowDetails($request, new Response());

        self::assertSame(400, $response->getStatusCode());

        $overflowRequest = $request->withQueryParams([
            'reference_type' => 'cash_voucher',
            'account_code' => '1002',
            'page' => PHP_INT_MAX,
            'per_page' => 100,
        ]);
        $overflowResponse = (new AccountingReportsHandler($db))->cashFlowDetails($overflowRequest, new Response());

        self::assertSame(400, $overflowResponse->getStatusCode());
    }

    private function createDrilldownDatabase(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE settings (
            tenant_id INTEGER, key_name TEXT, value TEXT, updated_at TEXT
        )');
        $db->exec("INSERT INTO settings VALUES (5, 'app.timezone', 'UTC', '2026-01-01')");
        $db->exec('CREATE TABLE branches (id INTEGER, tenant_id INTEGER)');
        $db->exec('CREATE TABLE sales (id INTEGER, tenant_id INTEGER, branch_id INTEGER, journal_entry_id INTEGER)');
        $db->exec('CREATE TABLE purchases (id INTEGER, tenant_id INTEGER, branch_id INTEGER, journal_entry_id INTEGER)');
        $db->exec('CREATE TABLE returns (id INTEGER, tenant_id INTEGER, branch_id INTEGER, journal_entry_id INTEGER)');
        $db->exec('CREATE TABLE cash_vouchers (id INTEGER, tenant_id INTEGER, branch_id INTEGER, journal_entry_id INTEGER)');
        $db->exec('CREATE TABLE payments (
            id INTEGER, tenant_id INTEGER, branch_id INTEGER, sale_id INTEGER, purchase_id INTEGER,
            return_id INTEGER, journal_entry_id INTEGER, type TEXT
        )');
        $db->exec('CREATE TABLE cash_transactions (
            id INTEGER, tenant_id INTEGER, branch_id INTEGER, journal_entry_id INTEGER,
            reference_type TEXT, reference_id INTEGER
        )');
        $db->exec('CREATE TABLE inventory_transactions (tenant_id INTEGER, journal_entry_id INTEGER, branch_from INTEGER, branch_to INTEGER)');
        $db->exec('CREATE TABLE journal_entries (
            id INTEGER, tenant_id INTEGER, entry_date TEXT, description TEXT,
            reference_type TEXT, reference_id INTEGER, status TEXT, reversal_of INTEGER,
            voucher_id INTEGER, cost_center_id INTEGER, created_at TEXT
        )');
        $db->exec('CREATE TABLE journal_entry_lines (
            id INTEGER, tenant_id INTEGER, journal_entry_id INTEGER, account_id INTEGER,
            description TEXT, debit_amount REAL, credit_amount REAL, cost_center_id INTEGER
        )');
        $db->exec('CREATE TABLE accounts (
            id INTEGER, tenant_id INTEGER, code TEXT, name TEXT, type TEXT
        )');

        $db->exec("INSERT INTO branches VALUES (4, 5), (8, 5), (4, 6)");
        $db->exec("INSERT INTO accounts VALUES
            (1, 5, '1002', 'البنك', 'asset'),
            (2, 5, '2101', 'مقاصة', 'liability'),
            (3, 6, '1002', 'بنك مستأجر آخر', 'asset')");
        $db->exec("INSERT INTO cash_vouchers VALUES
            (55, 5, 4, 10), (56, 5, 4, 11), (57, 5, 8, 12), (58, 6, 4, 13)");
        $db->exec("INSERT INTO journal_entries VALUES
            (10, 5, '2026-12-01 10:00:00', 'سند فرع 4', 'cash_voucher', 55, 'posted', NULL, NULL, NULL, '2026-12-01'),
            (11, 5, '2026-12-31 10:00:00', 'سند فرع 4', 'cash_voucher', 56, 'posted', NULL, NULL, NULL, '2026-12-31'),
            (12, 5, '2026-12-15 10:00:00', 'سند فرع 8', 'cash_voucher', 57, 'posted', NULL, NULL, NULL, '2026-12-15'),
            (13, 6, '2026-12-15 10:00:00', 'سند مستأجر آخر', 'cash_voucher', 58, 'posted', NULL, NULL, NULL, '2026-12-15'),
            (14, 5, '2026-12-02 10:00:00', 'عكس سند فرع 4', 'reversal', 10, 'posted', 10, NULL, NULL, '2026-12-02')");
        $db->exec("INSERT INTO journal_entry_lines VALUES
            (1, 5, 10, 1, 'وارد', 60, 0, NULL), (2, 5, 10, 2, 'مقاصة', 0, 60, NULL),
            (3, 5, 11, 1, 'وارد', 70, 0, NULL), (4, 5, 11, 2, 'مقاصة', 0, 70, NULL),
            (5, 5, 12, 1, 'وارد', 30, 0, NULL), (6, 5, 12, 2, 'مقاصة', 0, 30, NULL),
            (7, 6, 13, 3, 'وارد', 40, 0, NULL), (8, 6, 13, 3, 'مقاصة', 0, 40, NULL),
            (9, 5, 14, 1, 'عكس وارد', 0, 10, NULL), (10, 5, 14, 2, 'عكس مقاصة', 10, 0, NULL)");

        return $db;
    }
}

<?php

declare(strict_types=1);

use App\Handlers\AccountingReportsHandler;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class AccountingReportsDateRangeTest extends TestCase
{
    public function testIncomeStatementUsesTenantLocalDaysForUtcDateBounds(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE settings (
            tenant_id INTEGER, key_name TEXT, value TEXT, updated_at TEXT
        )');
        $db->exec("INSERT INTO settings VALUES (5, 'app.timezone', 'Africa/Cairo', '2026-10-01')");
        $db->exec('CREATE TABLE accounts (
            id INTEGER PRIMARY KEY, tenant_id INTEGER, type TEXT
        )');
        $db->exec('CREATE TABLE journal_entry_lines (
            id INTEGER PRIMARY KEY, account_id INTEGER, tenant_id INTEGER,
            journal_entry_id INTEGER, debit_amount REAL, credit_amount REAL
        )');
        $db->exec('CREATE TABLE journal_entries (
            id INTEGER PRIMARY KEY, tenant_id INTEGER, entry_date TEXT
        )');
        $db->exec("INSERT INTO accounts VALUES (1, 5, 'revenue')");
        $db->exec("INSERT INTO journal_entries VALUES
            (10, 5, '2026-10-01 12:00:00'),
            (11, 5, '2026-10-02 00:00:00')");
        $db->exec('INSERT INTO journal_entry_lines VALUES
            (1, 1, 5, 10, 0, 750),
            (2, 1, 5, 11, 0, 250)');

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/reports/accounting/income-statement')
            ->withAttribute('tenant_id', 5)
            ->withQueryParams([
                'start_date' => '2026-09-30T21:00:00.000Z',
                'end_date' => '2026-10-01T20:59:59.999Z',
            ]);

        $response = (new AccountingReportsHandler($db))->incomeStatement($request, new Response());
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('success', $body['status'] ?? null);
        self::assertEquals(750, $body['data']['revenues']);
        self::assertSame('2026-10-01', $body['data']['filters']['startDate']);
        self::assertSame('2026-10-01', $body['data']['filters']['endDate']);
    }

    public function testIncomeStatementReturnsBadRequestForInvalidDate(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE settings (
            tenant_id INTEGER, key_name TEXT, value TEXT, updated_at TEXT
        )');

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/reports/accounting/income-statement')
            ->withAttribute('tenant_id', 5)
            ->withQueryParams([
                'start_date' => '2026-02-30',
                'end_date' => '2026-03-01',
            ]);

        $response = (new AccountingReportsHandler($db))->incomeStatement($request, new Response());
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(400, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('error', $body['status'] ?? null);
        self::assertStringContainsString('valid YYYY-MM-DD', $body['message'] ?? '');
    }

    public function testCashFlowBranchScopeIncludesSalePaymentsAndTheirReversals(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE branches (id INTEGER, tenant_id INTEGER)');
        $db->exec('CREATE TABLE sales (id INTEGER, tenant_id INTEGER, branch_id INTEGER, journal_entry_id INTEGER)');
        $db->exec('CREATE TABLE purchases (id INTEGER, tenant_id INTEGER, branch_id INTEGER, journal_entry_id INTEGER)');
        $db->exec('CREATE TABLE returns (id INTEGER, tenant_id INTEGER, branch_id INTEGER, journal_entry_id INTEGER)');
        $db->exec('CREATE TABLE cash_vouchers (id INTEGER, tenant_id INTEGER, branch_id INTEGER, journal_entry_id INTEGER)');
        $db->exec('CREATE TABLE payments (id INTEGER, tenant_id INTEGER, branch_id INTEGER, sale_id INTEGER, purchase_id INTEGER, return_id INTEGER, journal_entry_id INTEGER)');
        $db->exec('CREATE TABLE cash_transactions (id INTEGER, tenant_id INTEGER, branch_id INTEGER, journal_entry_id INTEGER, reference_type TEXT)');
        $db->exec('CREATE TABLE inventory_transactions (tenant_id INTEGER, journal_entry_id INTEGER, branch_from INTEGER, branch_to INTEGER)');
        $db->exec('CREATE TABLE journal_entries (id INTEGER, tenant_id INTEGER, status TEXT, reference_type TEXT, reference_id INTEGER, voucher_id INTEGER, entry_date TEXT)');
        $db->exec('CREATE TABLE journal_entry_lines (id INTEGER, tenant_id INTEGER, journal_entry_id INTEGER, account_id INTEGER, debit_amount REAL, credit_amount REAL)');
        $db->exec('CREATE TABLE accounts (id INTEGER, tenant_id INTEGER, code TEXT, name TEXT, type TEXT)');
        $db->exec("INSERT INTO branches VALUES (4, 5), (8, 5)");
        $db->exec("INSERT INTO accounts VALUES (1, 5, '1002', 'البنك', 'asset')");
        $db->exec("INSERT INTO sales VALUES (10, 5, 4, NULL), (20, 5, 8, NULL)");
        $db->exec("INSERT INTO payments VALUES (101, 5, NULL, 10, NULL, NULL, 1001), (102, 5, NULL, 20, NULL, NULL, 1002)");
        $db->exec("INSERT INTO cash_vouchers VALUES (55, 5, 4, 50)");
        $db->exec("INSERT INTO journal_entries VALUES
            (1001, 5, 'posted', 'customer_payment', 101, NULL, '2026-12-01'),
            (1002, 5, 'posted', 'customer_payment', 102, NULL, '2026-12-01'),
            (50, 5, 'reversed', 'cash_voucher', 55, NULL, '2026-12-01'),
            (51, 5, 'posted', 'reversal', 50, NULL, '2026-12-01')");
        $db->exec("INSERT INTO journal_entry_lines VALUES
            (1, 5, 1001, 1, 150, 0), (2, 5, 1002, 1, 700, 0),
            (3, 5, 50, 1, 50, 0), (4, 5, 51, 1, 0, 50)");

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/reports/accounting/cash-flow')
            ->withAttribute('tenant_id', 5)
            ->withQueryParams(['branch_id' => 4]);
        $response = (new AccountingReportsHandler($db))->cashFlow($request, new Response());
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('success', $body['status'] ?? null);
        $items = $body['data']['sections']['operating']['items'] ?? [];
        $byReference = [];
        foreach ($items as $item) {
            $byReference[$item['reference_type']] = $item;
        }
        self::assertSame(150.0, (float) $byReference['customer_payment']['net']);
        self::assertSame('مقبوضات من العملاء', $byReference['customer_payment']['label']);
        self::assertSame(-50.0, (float) $byReference['reversal']['net']);
        $references = array_column($items, 'reference_type');
        sort($references);
        self::assertSame(['cash_voucher', 'customer_payment', 'reversal'], $references);
    }
}

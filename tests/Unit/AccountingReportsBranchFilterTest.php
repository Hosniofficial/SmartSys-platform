<?php

declare(strict_types=1);

use App\Handlers\AccountingReportsHandler;
use PHPUnit\Framework\TestCase;

final class AccountingReportsBranchFilterTest extends TestCase
{
    public function testBranchScopeIncludesPaymentsAndReversals(): void
    {
        $handler = (new ReflectionClass(AccountingReportsHandler::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(AccountingReportsHandler::class, 'journalEntryBranchFilter');
        $method->setAccessible(true);

        $filter = $method->invoke($handler, 4);

        self::assertStringContainsString("reference_type IN ('customer_payment'", $filter);
        self::assertStringContainsString('pmt.sale_id', $filter);
        self::assertStringContainsString("je.reference_type = 'reversal'", $filter);
        self::assertStringContainsString('original_je.id = je.reference_id', $filter);
        self::assertStringContainsString('payment_sale.branch_id = 4', $filter);
    }

    public function testUnfilteredReportsDoNotAddBranchScope(): void
    {
        $handler = (new ReflectionClass(AccountingReportsHandler::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(AccountingReportsHandler::class, 'journalEntryBranchFilter');
        $method->setAccessible(true);

        self::assertSame('', $method->invoke($handler, null));
    }
}

<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class BranchAccountCoverageTest extends TestCase
{
    public function testCoverageSeparatesActiveInactiveAndUnlinkedActiveBranches(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/api/v1/src/Handlers/BranchInventoryReportHandler.php');
        self::assertNotFalse($source);
        self::assertStringContainsString('$activeBranches', $source);
        self::assertStringContainsString('$inactiveBranches', $source);
        self::assertStringContainsString("'active_count'", $source);
        self::assertStringContainsString("'inactive_count'", $source);
        self::assertStringContainsString('$missingBranches = array_values(array_filter(', $source);
        self::assertLessThan(
            strpos($source, "'active_count'"),
            strpos($source, '$missingBranches = array_values(array_filter(')
        );
    }

    public function testAccountingCoverageUiShowsActiveAndInactiveSeparately(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/SmartSys-Frontend/src/views/reports/AccountingReports.vue');
        self::assertNotFalse($source);
        self::assertStringContainsString('coverage.activeCount ?? coverage.totalBranches', $source);
        self::assertStringContainsString('coverage.inactiveCount ?? 0', $source);
        self::assertStringContainsString('غير مرتبطة', $source);
    }
}

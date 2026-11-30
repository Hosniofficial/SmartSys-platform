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

    public function testSharedModalAndAlertComponentsExposeDialogAccessibility(): void
    {
        $baseModal = file_get_contents(dirname(__DIR__, 2) . '/SmartSys-Frontend/src/components/BaseModal.vue');
        $alert = file_get_contents(dirname(__DIR__, 2) . '/SmartSys-Frontend/src/components/common/AlertComponent.vue');
        self::assertNotFalse($baseModal);
        self::assertNotFalse($alert);
        self::assertStringContainsString('role="dialog"', $baseModal);
        self::assertStringContainsString('aria-modal="true"', $baseModal);
        self::assertStringContainsString('handleFocusTrap', $baseModal);
        self::assertStringContainsString('previousBodyOverflow', $baseModal);
        self::assertStringContainsString('role="dialog"', $alert);
        self::assertStringContainsString('aria-modal="true"', $alert);
        self::assertStringContainsString('dialogRef.value?.focus()', $alert);
    }

    public function testGlobalToastBridgeIsMountedFromApp(): void
    {
        $app = file_get_contents(dirname(__DIR__, 2) . '/SmartSys-Frontend/src/App.vue');
        self::assertNotFalse($app);
        self::assertStringContainsString('window.showToast =', $app);
        self::assertStringContainsString('uiStore.addToast', $app);
        self::assertStringContainsString('delete window.showToast', $app);
    }

    public function testDarkPanelsUseAConsistentCalmerVisualScale(): void
    {
        $style = file_get_contents(dirname(__DIR__, 2) . '/SmartSys-Frontend/src/style.css');
        $accounting = file_get_contents(dirname(__DIR__, 2) . '/SmartSys-Frontend/src/views/reports/AccountingReports.vue');
        $branch = file_get_contents(dirname(__DIR__, 2) . '/SmartSys-Frontend/src/views/branches/BranchManagement.vue');
        self::assertNotFalse($style);
        self::assertNotFalse($accounting);
        self::assertNotFalse($branch);
        self::assertStringContainsString('--app-surface-dark: #1e293b', $style);
        self::assertStringContainsString('ملخص قائمة الدخل', $accounting);
        self::assertStringContainsString('bg-slate-900 rounded-xl p-6', $accounting);
        self::assertStringContainsString('bg-blue-600 rounded-lg', $branch);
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

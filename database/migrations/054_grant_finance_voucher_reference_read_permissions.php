<?php

declare(strict_types=1);

/** Grant finance officers the read-only reference data needed to create vouchers. */
final class GrantFinanceVoucherReferenceReadPermissions
{
    private PDO $pdo;

    private const PERMISSIONS = [
        'branch.view',
        'customer.view',
        'supplier.view',
        'payment_method.view',
    ];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function up(): void
    {
        $roleStmt = $this->pdo->query(
            "SELECT id FROM roles
             WHERE tenant_id IS NULL AND name = 'finance_officer'
             LIMIT 1"
        );
        $roleId = $roleStmt->fetchColumn();
        if ($roleId === false) {
            throw new RuntimeException('The global finance_officer role is missing.');
        }

        $placeholders = implode(',', array_fill(0, count(self::PERMISSIONS), '?'));
        $permissionStmt = $this->pdo->prepare(
            "SELECT id, name FROM permissions
             WHERE tenant_id IS NULL AND name IN ({$placeholders})"
        );
        $permissionStmt->execute(self::PERMISSIONS);
        $permissionIds = [];
        foreach ($permissionStmt->fetchAll(PDO::FETCH_ASSOC) as $permission) {
            $permissionIds[$permission['name']] = (int) $permission['id'];
        }

        $missing = array_diff(self::PERMISSIONS, array_keys($permissionIds));
        if ($missing !== []) {
            throw new RuntimeException(
                'Required global permissions are missing: ' . implode(', ', $missing)
            );
        }

        $exists = $this->pdo->prepare(
            'SELECT 1 FROM role_permissions
             WHERE role_id = ? AND permission_id = ? AND tenant_id IS NULL
             LIMIT 1'
        );
        $insert = $this->pdo->prepare(
            'INSERT INTO role_permissions (role_id, permission_id, created_at, tenant_id)
             VALUES (?, ?, NOW(), NULL)'
        );

        $startedTransaction = !$this->pdo->inTransaction();
        if ($startedTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            foreach (self::PERMISSIONS as $permissionName) {
                $permissionId = $permissionIds[$permissionName];
                $exists->execute([(int) $roleId, $permissionId]);
                if (!$exists->fetchColumn()) {
                    $insert->execute([(int) $roleId, $permissionId]);
                }
            }

            if ($startedTransaction) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function down(): void
    {
        echo "No rollback: reviewed role assignments are retained for auditability.\n";
    }
}

<?php

declare(strict_types=1);

/** Grant finance officers read-only access to customer account statements. */
final class AddCustomerStatementViewPermission
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function up(): void
    {
        $permissionStmt = $this->pdo->prepare(
            'SELECT id, tenant_id FROM permissions WHERE name = ?'
        );
        $permissionStmt->execute(['customer.statement.view']);
        $permissionRows = $permissionStmt->fetchAll(PDO::FETCH_ASSOC);
        $permissionId = null;
        foreach ($permissionRows as $permission) {
            if ($permission['tenant_id'] === null) {
                $permissionId = (int) $permission['id'];
                break;
            }
        }

        if ($permissionId === null) {
            if ($permissionRows !== []) {
                throw new RuntimeException('customer.statement.view exists only in a tenant scope.');
            }

            $this->pdo->prepare(
                'INSERT INTO permissions (name, display_name, description, category, tenant_id, created_at)
                 VALUES (?, ?, ?, ?, NULL, CURRENT_TIMESTAMP)'
            )->execute([
                'customer.statement.view',
                'عرض كشف حساب العميل',
                'Read customer account statements without granting broader customer or accounting access',
                'customers',
            ]);
            $permissionId = (int) $this->pdo->lastInsertId();
        }

        $roles = $this->pdo->query(
            "SELECT id, tenant_id FROM roles WHERE LOWER(name) = 'finance_officer'"
        )->fetchAll(PDO::FETCH_ASSOC);
        if ($roles === []) {
            throw new RuntimeException('The finance_officer role is missing.');
        }

        $exists = $this->pdo->prepare(
            'SELECT 1 FROM role_permissions
             WHERE role_id = ? AND permission_id = ?
               AND ((tenant_id IS NULL AND ? IS NULL) OR tenant_id = ?)
             LIMIT 1'
        );
        $insert = $this->pdo->prepare(
            'INSERT INTO role_permissions (role_id, permission_id, created_at, tenant_id)
             VALUES (?, ?, CURRENT_TIMESTAMP, ?)'
        );

        $startedTransaction = !$this->pdo->inTransaction();
        if ($startedTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            foreach ($roles as $role) {
                $roleId = (int) $role['id'];
                $tenantId = $role['tenant_id'] === null ? null : (int) $role['tenant_id'];
                $exists->execute([$roleId, $permissionId, $tenantId, $tenantId]);
                if (!$exists->fetchColumn()) {
                    $insert->execute([$roleId, $permissionId, $tenantId]);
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

<?php

declare(strict_types=1);

final class CreatePurchaseItemSerials
{
    public const REQUIRES_BACKUP_CONFIRMATION = true;

    public function __construct(private PDO $pdo)
    {
    }

    public function up(): void
    {
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS purchase_item_serials (
                id INT NOT NULL AUTO_INCREMENT,
                tenant_id INT NOT NULL,
                purchase_item_id INT NOT NULL,
                product_id INT NOT NULL,
                serial_number VARCHAR(100) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_purchase_item_serial (tenant_id, purchase_item_id, serial_number),
                KEY idx_purchase_serial_product (tenant_id, product_id, serial_number),
                CONSTRAINT fk_purchase_item_serial_item
                    FOREIGN KEY (purchase_item_id) REFERENCES purchase_items (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->pdo->exec(
            "INSERT INTO purchase_item_serials (tenant_id, purchase_item_id, product_id, serial_number)
             SELECT tenant_id, id, product_id, serial
             FROM purchase_items
             WHERE serial IS NOT NULL AND TRIM(serial) <> ''
             ON DUPLICATE KEY UPDATE serial_number = VALUES(serial_number)"
        );
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Migration 052 is forward-only because purchase lines may contain multiple serials.'
        );
    }
}

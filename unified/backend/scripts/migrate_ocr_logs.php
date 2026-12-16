<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/MaintenanceScript.php';
if (!MaintenanceScript::enter(__FILE__, true)) {
    return;
}

/**
 * OROCONNECT — controlled ocr_logs setup (privileged, manual only).
 *
 * DB-RECOVERY-12B: runtime request paths must not execute DDL, so creation
 * lives here. Run manually with a privileged account against the target
 * database only (e.g. oroconnect_func_test on 127.0.0.1:3307). Never invoked
 * from normal API requests. Definition mirrors backend/schema.sql.
 */
require_once __DIR__ . '/../helpers/OcrLogsSchema.php';

$pdo = MaintenanceScript::database();
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS `ocr_logs` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `user_id` INT UNSIGNED NULL,
        `id_type` VARCHAR(50) NOT NULL,
        `extracted_name` VARCHAR(255) NULL,
        `extracted_address` TEXT NULL,
        `extracted_birthdate` DATE NULL,
        `extracted_id_number` VARCHAR(100) NULL,
        `confidence` ENUM(\'high\',\'medium\',\'low\') NOT NULL,
        `raw_text` LONGTEXT NULL,
        `image_path` VARCHAR(255) NULL,
        `processing_time_ms` INT NULL,
        `status` ENUM(\'success\',\'failed\') NOT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_ocr_logs_confidence` (`confidence`),
        KEY `idx_ocr_logs_status` (`status`),
        KEY `idx_ocr_logs_created_at` (`created_at`),
        CONSTRAINT `fk_ocr_logs_user`
            FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
            ON DELETE SET NULL
            ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

// Idempotent backfill for databases created from the older sql file without image_path.
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM ocr_logs LIKE 'image_path'");
    if ($stmt !== false && $stmt->fetchColumn() === false) {
        $pdo->exec('ALTER TABLE ocr_logs ADD COLUMN image_path VARCHAR(255) NULL AFTER raw_text');
    }
} catch (\Throwable $e) {
    error_log('[migrate_ocr_logs] image_path backfill: ' . $e->getMessage());
}

OcrLogsSchema::ensure($pdo);
echo OcrLogsSchema::exists($pdo) ? "ocr_logs ready\n" : "ocr_logs missing\n";

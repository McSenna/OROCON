<?php
/**
 * OROCONNECT — ocr_logs schema readiness check (DDL-free at runtime).
 *
 * DB-RECOVERY-12B: normal API requests run under least-privilege accounts
 * without CREATE/ALTER. Schema creation lives exclusively in the controlled
 * setup process (backend/schema.sql, backend/sql/2026_05_10_create_ocr_logs.sql,
 * backend/scripts/migrate_ocr_logs.php applied manually with a privileged
 * account). This helper only verifies, read-only, that the expected table
 * and columns exist; when they do, callers proceed exactly as before.
 */

declare(strict_types=1);

final class OcrLogsSchema
{
    public static function ensure(PDO $pdo): void
    {
        if (!self::exists($pdo)) {
            throw new RuntimeException('ocr_logs table is missing; run the controlled setup/migration on the target database.');
        }

        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM ocr_logs LIKE 'image_path'");
            $hasColumn = $stmt !== false && $stmt->fetchColumn() !== false;
        } catch (\Throwable $e) {
            throw new RuntimeException('ocr_logs schema check failed; run the controlled setup/migration.', 0, $e);
        }

        if (!$hasColumn) {
            throw new RuntimeException('ocr_logs.image_path column is missing; run the controlled setup/migration.');
        }
    }

    public static function exists(PDO $pdo): bool
    {
        $stmt = $pdo->query(
            "SHOW TABLES LIKE 'ocr_logs'"
        );
        return $stmt !== false && $stmt->fetchColumn() !== false;
    }
}

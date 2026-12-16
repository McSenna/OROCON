<?php
/**
 * OROCONNECT — official masterlist XLSX export (admin only).
 *
 * GET /admin/masterlist/export
 *
 * Read-only SELECT of whitelisted official columns; no database writes, no
 * DDL. Streams a real XLSX download with safe headers. Failures return a
 * generic JSON error that never exposes credentials or resident data.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../services/MasterlistExportService.php';

final class MasterlistExportController
{
    public static function download(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $rows = MasterlistExportService::fetchRows($pdo,$_GET);
            $xlsx = MasterlistExportService::buildXlsx($rows);
        } catch (\InvalidArgumentException) {
            jsonResponse(false,'Invalid masterlist filters.',[],422);
        } catch (\Throwable $e) {
            error_log('[Masterlist export] ' . 'Operation failed.');
            jsonResponse(false, 'Could not generate the masterlist export.', [], 500);
        }

        $filename = 'oroconnect-masterlist-' . date('Ymd-His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . (string) strlen($xlsx));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        echo $xlsx;
        exit;
    }
}

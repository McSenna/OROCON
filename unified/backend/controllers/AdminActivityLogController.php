<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../services/AdminActivityLogService.php';

final class AdminActivityLogController
{
    public static function index(): void
    {
        self::method();
        oroconnect_require_admin();
        try {
            $filters = AdminActivityLogService::filters($_GET);
            jsonResponse(true, 'Activity logs loaded.', AdminActivityLogService::listing(getDatabase(), $filters));
        } catch (InvalidArgumentException $e) {
            jsonResponse(false, $e->getMessage(), [], 422);
        } catch (Throwable $e) {
            error_log('[activity-logs] List failed.');
            jsonResponse(false, 'Could not load activity logs. Please retry.', [], 503);
        }
    }

    public static function summary(): void
    {
        self::method();
        oroconnect_require_admin();
        try {
            jsonResponse(true, 'Activity summary loaded.', ['summary' => AdminActivityLogService::summary(getDatabase())]);
        } catch (Throwable $e) {
            error_log('[activity-logs] Summary failed.');
            jsonResponse(false, 'Could not load activity summary. Please retry.', [], 503);
        }
    }

    public static function detail(int $id): void
    {
        self::method();
        oroconnect_require_admin();
        try {
            $item = AdminActivityLogService::detail(getDatabase(), $id);
            if ($item === null) jsonResponse(false, 'Activity log not found.', [], 404);
            jsonResponse(true, 'Activity log loaded.', ['item' => $item]);
        } catch (InvalidArgumentException $e) {
            jsonResponse(false, $e->getMessage(), [], 422);
        } catch (Throwable $e) {
            error_log('[activity-logs] Detail failed.');
            jsonResponse(false, 'Could not load activity log. Please retry.', [], 503);
        }
    }

    private static function method(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') jsonResponse(false, 'Method not allowed.', [], 405);
    }
}

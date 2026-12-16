<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../services/AdminAlertService.php';

final class AdminAlertController
{
    public static function index(): void
    {
        self::handle(false);
    }

    public static function read(): void
    {
        self::handle(true);
    }

    private static function handle(bool $write): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== ($write ? 'POST' : 'GET')) jsonResponse(false, 'Method not allowed.', [], 405);
        $admin = oroconnect_require_admin();
        header('Cache-Control: no-store');
        try {
            if (session_status() !== PHP_SESSION_ACTIVE) throw new RuntimeException('Administrator session unavailable.');
            $_SESSION['admin_alert_snapshots'] ??= [];
            if (!is_array($_SESSION['admin_alert_snapshots'])) throw new RuntimeException('Invalid snapshot storage.');
            $snapshots =& $_SESSION['admin_alert_snapshots'];
            $pdo = getDatabase();
            if ($write) {
                // CSRF enforcement remains in the existing API entry point.
                $raw = file_get_contents('php://input', false, null, 0, 2049);
                if ($raw === false || strlen($raw) > 2048) throw new InvalidArgumentException();
                $body = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
                if (!is_array($body)) throw new InvalidArgumentException();
                AdminAlertService::acknowledge($pdo, $admin['id'], $body, $snapshots);
                jsonResponse(true, 'Alerts marked as read.');
            }
            jsonResponse(true, 'Administrator alerts loaded.', AdminAlertService::listing($pdo, $admin['id'], $snapshots));
        } catch (InvalidArgumentException | JsonException $e) {
            jsonResponse(false, 'Invalid alert request.', [], 422);
        } catch (DomainException $e) {
            jsonResponse(false, $e->getMessage(), [], in_array($e->getCode(), [403, 404, 409], true) ? $e->getCode() : 403);
        } catch (Throwable $e) {
            error_log('[admin alerts] Operation unavailable.');
            jsonResponse(false, 'Administrator alerts are temporarily unavailable.', [], 503);
        }
    }
}

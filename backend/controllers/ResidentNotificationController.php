<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/session.php';

final class ResidentNotificationController
{
    public static function mine(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') jsonResponse(false, 'Method not allowed', [], 405);
        $userId = oroconnect_require_session_user_id();
        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare('SELECT id, title, message, created_at FROM user_notifications WHERE user_id = :id ORDER BY id DESC LIMIT 50');
            $stmt->execute([':id' => $userId]);
            jsonResponse(true, 'Notifications loaded.', ['notifications' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } catch (Throwable $e) {
            error_log('[resident notifications] ' . 'Operation failed.');
            jsonResponse(false, 'Could not load notifications.', [], 500);
        }
    }
}

<?php

declare(strict_types=1);

/**
 * OROCONNECT — resident verification status & timeline API.
 *
 * GET /verification/status/{user_id}
 * GET /verification/timeline/{user_id}
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../helpers/session.php';
require_once __DIR__ . '/../services/VerificationService.php';

final class VerificationController
{
    public static function status(int $userId): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        if ($userId < 1) {
            jsonResponse(false, 'Invalid user id.', [], 400);
        }

        if (!self::canAccessUser($userId)) {
            jsonResponse(false, 'Forbidden.', [], 403);
        }

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'SELECT id, name, email, verification_status, verification_updated_at, verification_notes
                 FROM users WHERE id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                jsonResponse(false, 'User not found.', [], 404);
            }

            jsonResponse(true, 'Verification status loaded.', [
                'verification' => [
                    'user_id' => (int) $row['id'],
                    'verification_status' => (string) $row['verification_status'],
                    'verification_updated_at' => $row['verification_updated_at'],
                    'verification_notes' => $row['verification_notes'],
                ],
            ]);
        } catch (\Throwable $e) {
            error_log('[Verification status] ' . 'Operation failed.');
            jsonResponse(false, 'Could not load verification status.', [], 500);
        }
    }

    public static function timeline(int $userId): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        if ($userId < 1) {
            jsonResponse(false, 'Invalid user id.', [], 400);
        }

        if (!self::canAccessUser($userId)) {
            jsonResponse(false, 'Forbidden.', [], 403);
        }

        try {
            $pdo = getDatabase();
            $events = VerificationService::getTimelineForUser($pdo, $userId);

            jsonResponse(true, 'Verification timeline loaded.', [
                'user_id' => $userId,
                'events' => $events,
            ]);
        } catch (\Throwable $e) {
            error_log('[Verification timeline] ' . 'Operation failed.');
            jsonResponse(false, 'Could not load verification timeline.', [], 500);
        }
    }

    private static function canAccessUser(int $userId): bool
    {
        $requester = oroconnect_current_user();
        if ($requester === null) {
            return false;
        }
        $role = strtolower((string) ($requester['role'] ?? ''));
        if ($role === 'admin') {
            return true;
        }

        $requesterId = (int) $requester['id'];

        return $requesterId > 0 && $requesterId === $userId;
    }
}

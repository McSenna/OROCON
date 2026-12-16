<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../helpers/response.php';

final class AnnouncementController
{
    private static function input(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $json = json_decode($raw, true);

        return is_array($json) ? array_merge($_POST, $json) : $_POST;
    }

    public static function index(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }

        try {
            $pdo = getDatabase();
            $rows = $pdo->query(
                'SELECT id, title, message, created_at, updated_at
                 FROM announcements
                 WHERE is_active = 1
                 ORDER BY updated_at DESC, id DESC
                 LIMIT 100'
            )->fetchAll(PDO::FETCH_ASSOC);
            jsonResponse(true, 'Announcements loaded.', ['announcements' => $rows]);
        } catch (Throwable $e) {
            error_log('[Announcements] public list: ' . 'Operation failed.');
            jsonResponse(false, 'Could not load announcements.', [], 500);
        }
    }

    public static function adminIndex(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $rows = $pdo->query(
                'SELECT id, title, message, is_active, created_at, updated_at
                 FROM announcements
                 ORDER BY updated_at DESC, id DESC
                 LIMIT 200'
            )->fetchAll(PDO::FETCH_ASSOC);
            jsonResponse(true, 'Announcements loaded.', ['announcements' => $rows]);
        } catch (Throwable $e) {
            error_log('[Announcements] admin list: ' . 'Operation failed.');
            jsonResponse(false, 'Could not load announcements.', [], 500);
        }
    }

    public static function create(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();

        [$title, $message] = self::content(self::input());
        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare('INSERT INTO announcements (title, message, is_active) VALUES (:title, :message, 1)');
            $stmt->execute([':title' => $title, ':message' => $message]);
            jsonResponse(true, 'Announcement created.', ['id' => (int) $pdo->lastInsertId()]);
        } catch (Throwable $e) {
            error_log('[Announcements] create: ' . 'Operation failed.');
            jsonResponse(false, 'Could not create announcement.', [], 500);
        }
    }

    public static function update(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();

        $input = self::input();
        $id = (int) ($input['id'] ?? 0);
        if ($id < 1) {
            jsonResponse(false, 'Valid announcement id is required.', [], 400);
        }
        [$title, $message] = self::content($input);

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare('UPDATE announcements SET title = :title, message = :message WHERE id = :id LIMIT 1');
            $stmt->execute([':title' => $title, ':message' => $message, ':id' => $id]);
            if ($stmt->rowCount() === 0) {
                $exists = $pdo->prepare('SELECT 1 FROM announcements WHERE id = :id LIMIT 1');
                $exists->execute([':id' => $id]);
                if (!$exists->fetchColumn()) {
                    jsonResponse(false, 'Announcement not found.', [], 404);
                }
            }
            jsonResponse(true, 'Announcement updated.', []);
        } catch (Throwable $e) {
            error_log('[Announcements] update: ' . 'Operation failed.');
            jsonResponse(false, 'Could not update announcement.', [], 500);
        }
    }

    public static function updateStatus(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();

        $input = self::input();
        $id = (int) ($input['id'] ?? 0);
        $isActive = filter_var($input['is_active'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($id < 1 || $isActive === null) {
            jsonResponse(false, 'Valid id and is_active are required.', [], 400);
        }

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare('UPDATE announcements SET is_active = :is_active WHERE id = :id LIMIT 1');
            $stmt->execute([':is_active' => $isActive ? 1 : 0, ':id' => $id]);
            if ($stmt->rowCount() === 0) {
                $exists = $pdo->prepare('SELECT 1 FROM announcements WHERE id = :id LIMIT 1');
                $exists->execute([':id' => $id]);
                if (!$exists->fetchColumn()) {
                    jsonResponse(false, 'Announcement not found.', [], 404);
                }
            }
            jsonResponse(true, $isActive ? 'Announcement activated.' : 'Announcement deactivated.', []);
        } catch (Throwable $e) {
            error_log('[Announcements] status: ' . 'Operation failed.');
            jsonResponse(false, 'Could not update announcement.', [], 500);
        }
    }

    /** @return array{string, string} */
    private static function content(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        $message = trim((string) ($input['message'] ?? ''));
        if ($title === '' || $message === '' || mb_strlen($title) > 160 || mb_strlen($message) > 5000) {
            jsonResponse(false, 'Title and message are required. Title must be 160 characters or fewer.', [], 400);
        }
        return [$title, $message];
    }
}

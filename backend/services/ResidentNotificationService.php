<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/MailService.php';
require_once __DIR__ . '/SMSService.php';

final class ResidentNotificationService
{
    public static function notify(int $userId, string $title, string $message, bool $email = true, bool $sms = false, string $template = 'service_update'): void
    {
        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare('INSERT INTO user_notifications (user_id, title, message) VALUES (:user_id, :title, :message)');
            $stmt->execute([':user_id' => $userId, ':title' => $title, ':message' => $message]);

            $user = $pdo->prepare('SELECT name, email, phone_number FROM users WHERE id = :id LIMIT 1');
            $user->execute([':id' => $userId]);
            $recipient = $user->fetch(PDO::FETCH_ASSOC);
            if (!$recipient) return;

            if ($email) {
                MailService::send(
                    (string) $recipient['email'],
                    $title . ' - OroConnect',
                    '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>',
                    $userId,
                    null,
                    null,
                    $template
                );
            }
            if ($sms) {
                SMSService::send((string) $recipient['phone_number'], $message, $userId, null, null, $template);
            }
        } catch (Throwable $e) {
            error_log('[resident notification] Notification processing failed.');
        }
    }
}

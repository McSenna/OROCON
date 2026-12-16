<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Centralized notification audit logging (email/SMS).
 * Fail-safe: never throws; logs to error_log on DB failure.
 */
class NotificationLogService
{
    public static function log(
        ?int $userId,
        string $type,
        string $recipient,
        string $message,
        string $status,
        ?string $providerResponse = null,
        ?array $payloadJson = null,
        ?string $templateType = null,
        int $retryCount = 0,
        int $maxRetries = 3,
        ?int $retryOfId = null
    ): bool {
        if ($type !== 'email' && $type !== 'sms') {
            error_log('NotificationLogService: invalid notification type.');
            return false;
        }

        if ($status !== 'success' && $status !== 'failed') {
            error_log('NotificationLogService: invalid notification status.');
            return false;
        }

        try {
            $payloadColumn = null;
            if ($payloadJson !== null) {
                $encoded = json_encode($payloadJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($encoded === false) {
                    error_log('NotificationLogService: payload encoding failed.');
                    return false;
                }
                $payloadColumn = $encoded;
            }
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'INSERT INTO notification_logs (
                    user_id, retry_of_id, type, recipient, message, status, provider_response,
                    payload_json, template_type, retry_count, max_retries
                 ) VALUES (
                    :user_id, :retry_of_id, :type, :recipient, :message, :status, :provider_response,
                    :payload_json, :template_type, :retry_count, :max_retries
                 )'
            );

            $inserted = $stmt->execute([
                ':user_id'           => $userId,
                ':retry_of_id'       => $retryOfId,
                ':type'              => $type,
                ':recipient'         => mb_substr($recipient, 0, 255),
                ':message'           => $message,
                ':status'            => $status,
                ':provider_response' => $providerResponse,
                ':payload_json'      => $payloadColumn,
                ':template_type'     => $templateType !== null && $templateType !== '' ? mb_substr($templateType, 0, 100) : null,
                ':retry_count'       => max(0, $retryCount),
                ':max_retries'       => max(0, $maxRetries),
            ]);

            if (!$inserted) {
                error_log('NotificationLogService insert failed.');
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            error_log('NotificationLogService insert failed.');
            return false;
        }
    }
}

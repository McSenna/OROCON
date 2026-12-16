<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Best-effort audit trail write for governance and incident response.
 *
 * @param array<string,mixed>|null $metadata
 */
function oroconnect_audit_log(string $actionType, int $actorId, ?int $targetUserId = null, ?array $metadata = null): void
{
    try {
        $pdo = getDatabase();
        $stmt = $pdo->prepare(
            'INSERT INTO admin_action_audit_logs (action_type, actor_user_id, target_user_id, metadata_json)
             VALUES (:action_type, :actor_user_id, :target_user_id, :metadata_json)'
        );
        $stmt->execute([
            ':action_type' => $actionType,
            ':actor_user_id' => $actorId,
            ':target_user_id' => $targetUserId,
            ':metadata_json' => $metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null,
        ]);
    } catch (\Throwable $e) {
        error_log('[audit_log] ' . 'Operation failed.');
    }
}

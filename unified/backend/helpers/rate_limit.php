<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Lightweight scaffold for action throttling.
 *
 * DB-RECOVERY-12B: the rate_limit_events table is created by the controlled
 * setup process (backend/schema.sql / migrations), never per request, so
 * least-privilege runtime accounts work without CREATE. Returns true when
 * request is within limit window.
 *
 * @param bool $failClosed When true, storage failures deny (false) instead of
 *                         silently allowing. Use for security-sensitive gates
 *                         (authentication, OTP issue/resend) so a database
 *                         failure can never silently permit unlimited attempts.
 * @param bool $throwOnFailure Opt-in outage signal for OCR. Throws a sanitized
 *                            RuntimeException instead of returning a quota result.
 */
function oroconnect_rate_limit_allow(string $scope, string $subjectKey, int $maxActions, int $windowSeconds, bool $failClosed = false, bool $throwOnFailure = false): bool
{
    if ($maxActions < 1 || $windowSeconds < 1) {
        return true;
    }
    try {
        $pdo = getDatabase();
        $insert = $pdo->prepare(
            'INSERT INTO rate_limit_events (scope, subject_key, created_at) VALUES (:scope, :subject_key, NOW())'
        );
        $insert->execute([':scope' => $scope, ':subject_key' => $subjectKey]);

        $count = $pdo->prepare(
            'SELECT COUNT(*) FROM rate_limit_events
             WHERE scope = :scope
               AND subject_key = :subject_key
               AND created_at >= (NOW() - INTERVAL :window SECOND)'
        );
        $count->bindValue(':scope', $scope);
        $count->bindValue(':subject_key', $subjectKey);
        $count->bindValue(':window', $windowSeconds, PDO::PARAM_INT);
        $count->execute();
        $n = (int) $count->fetchColumn();

        return $n <= $maxActions;
    } catch (\Throwable $e) {
        error_log('[rate_limit] ' . 'Operation failed.');
        // Opt-in for callers that must distinguish an outage (503) from a
        // reached quota (429). Existing caller defaults stay unchanged.
        if ($throwOnFailure) throw new RuntimeException('Rate-limit storage unavailable.');
        return !$failClosed;
    }
}

function oroconnect_rate_limit_reset(string $scope, string $subjectKey): void
{
    try {
        $pdo = getDatabase();
        $stmt = $pdo->prepare(
            'DELETE FROM rate_limit_events WHERE scope = :scope AND subject_key = :subject_key'
        );
        $stmt->execute([':scope' => $scope, ':subject_key' => $subjectKey]);
    } catch (\Throwable $e) {
        error_log('[rate_limit] ' . 'Operation failed.');
    }
}

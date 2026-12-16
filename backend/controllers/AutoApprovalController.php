<?php
/**
 * OROCONNECT — administrator review of masterlist-based automatic approvals.
 *
 * GET  /admin/auto-approvals          — list auto-approved accounts + suspension state
 * POST /admin/auto-approval/suspend   — suspend a disputed auto-approved account
 * POST /admin/auto-approval/reinstate — reinstate a suspended account after review
 *
 * Suspension freezes the account (login refused, live sessions die on next
 * request) without unlinking the resident or touching evidence/history.
 * Unlinking is intentionally NOT offered here; it is a separate authorized
 * operation by design.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../services/VerificationService.php';

final class AutoApprovalController
{
    /** @return array<string, mixed> */
    private static function readJsonBody(): array
    {
        $raw = (string) file_get_contents('php://input');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    public static function index(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $stmt = $pdo->query(
                "SELECT f.id AS verification_log_id,
                        f.user_id,
                        u.name AS user_name,
                        u.email AS user_email,
                        u.verification_status AS account_status,
                        u.verification_updated_at AS account_updated_at,
                        r.id AS resident_id,
                        r.first_name, r.middle_name, r.last_name, r.suffix,
                        r.purok AS resident_purok,
                        r.masterlist_status AS resident_masterlist_status,
                        r.record_source AS resident_record_source,
                        f.created_at AS approved_at,
                        f.review_notes AS approval_notes
                  FROM face_verification_logs f
                  INNER JOIN users u ON u.id = f.user_id
                  LEFT JOIN residents r ON r.user_id = f.user_id
                  WHERE f.verification_status = 'auto_approved'
                  ORDER BY f.created_at DESC
                  LIMIT 200"
            );
            jsonResponse(true, 'Automatic approvals loaded.', [
                'approvals' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            ]);
        } catch (\Throwable $e) {
            error_log('[Auto approval index] ' . 'Operation failed.');
            jsonResponse(false, 'Could not load automatic approvals.', [], 500);
        }
    }

    public static function suspend(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $admin = oroconnect_require_admin();

        $body = self::readJsonBody();
        $userId = (int) ($body['user_id'] ?? 0);
        $reason = trim((string) ($body['reason'] ?? ''));
        if ($userId < 1) {
            jsonResponse(false, 'user_id is required.', [], 422);
        }
        if ($reason === '') {
            jsonResponse(false, 'A suspension reason is required.', [], 422);
        }

        try {
            $pdo = getDatabase();
            $pdo->beginTransaction();
            try {
                $result = VerificationService::suspendAutoApproved($pdo, (int) $admin['id'], $userId, $reason);
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            jsonResponse(true, 'Account suspended pending review.', $result);
        } catch (RuntimeException $e) {
            jsonResponse(false, $e->getMessage(), [], 409);
        } catch (\Throwable $e) {
            error_log('[Auto approval suspend] ' . 'Operation failed.');
            jsonResponse(false, 'Could not suspend the account.', [], 500);
        }
    }

    public static function reinstate(): void    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $admin = oroconnect_require_admin();

        $body = self::readJsonBody();
        $userId = (int) ($body['user_id'] ?? 0);
        $reason = trim((string) ($body['reason'] ?? ''));
        if ($userId < 1) {
            jsonResponse(false, 'user_id is required.', [], 422);
        }
        if ($reason === '') {
            jsonResponse(false, 'A reinstatement reason is required.', [], 422);
        }

        try {
            $pdo = getDatabase();
            $pdo->beginTransaction();
            try {
                $result = VerificationService::reinstateAutoApproved($pdo, (int) $admin['id'], $userId, $reason);
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            jsonResponse(true, 'Account reinstated after review.', $result);
        } catch (RuntimeException $e) {
            jsonResponse(false, $e->getMessage(), [], 409);
        } catch (\Throwable $e) {
            error_log('[Auto approval reinstate] ' . 'Operation failed.');
            jsonResponse(false, 'Could not reinstate the account.', [], 500);
        }
    }

    /**
     * POST /admin/auto-approval/release
     * Body: user_id, resident_id, reason. Releases a disputed masterlist link
     * from a suspended account. The account stays suspended; nothing is
     * transferred or approved.
     */
    public static function release(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $admin = oroconnect_require_admin();

        $body = self::readJsonBody();
        $userId = (int) ($body['user_id'] ?? 0);
        $residentId = (int) ($body['resident_id'] ?? 0);
        $reason = trim((string) ($body['reason'] ?? ''));
        if ($userId < 1 || $residentId < 1) {
            jsonResponse(false, 'user_id and resident_id are required.', [], 422);
        }
        if ($reason === '') {
            jsonResponse(false, 'A release reason is required.', [], 422);
        }

        try {
            $pdo = getDatabase();
            $pdo->beginTransaction();
            try {
                $result = VerificationService::releaseDisputedLink($pdo, (int) $admin['id'], $userId, $residentId, $reason);
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            jsonResponse(true, 'Disputed link released. The account remains suspended.', $result);
        } catch (RuntimeException $e) {
            jsonResponse(false, $e->getMessage(), [], 409);
        } catch (\Throwable $e) {
            error_log('[Auto approval release] ' . 'Operation failed.');
            jsonResponse(false, 'Could not release the disputed link.', [], 500);
        }
    }
}

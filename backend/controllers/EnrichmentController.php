<?php
/**
 * OROCONNECT — administrator review of masterlist enrichment proposals.
 *
 * GET  /admin/enrichment-proposals?status=&resident_id=
 * POST /admin/enrichment/approve {history_id, reason}
 * POST /admin/enrichment/reject  {history_id, reason}
 *
 * Approving applies one proposed official-field update after re-reading the
 * live value under lock; a value changed since the proposal was recorded is
 * marked superseded instead of overwriting. Every decision is audited.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../services/ResidentEnrichmentService.php';

final class EnrichmentController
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

        $status = strtolower(trim((string) ($_GET['status'] ?? '')));
        $residentId = (int) ($_GET['resident_id'] ?? 0);
        $allowedStatuses = ['applied', 'pending', 'conflict', 'rejected', 'superseded'];

        try {
            $pdo = getDatabase();
            $where = [];
            $params = [];
            if ($status !== '') {
                if (!in_array($status, $allowedStatuses, true)) {
                    jsonResponse(false, 'Invalid status filter.', [], 422);
                }
                $where[] = 'h.status = :status';
                $params[':status'] = $status;
            }
            if ($residentId > 0) {
                $where[] = 'h.resident_id = :resident_id';
                $params[':resident_id'] = $residentId;
            }
            $stmt = $pdo->prepare(
                'SELECT h.id, h.resident_id, h.user_id, h.verification_log_id,
                        h.field_name, h.previous_value, h.proposed_value,
                        h.applied, h.status, h.source, h.approval_method,
                        h.admin_id, h.decided_by, h.decided_at, h.decision_reason,
                        h.created_at,
                        r.first_name, r.middle_name, r.last_name, r.suffix,
                        r.purok AS resident_purok,
                        u.email AS user_email
                  FROM resident_field_history h
                  LEFT JOIN residents r ON r.id = h.resident_id
                  LEFT JOIN users u ON u.id = h.user_id'
                . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
                . ' ORDER BY h.created_at DESC LIMIT 200'
            );
            $stmt->execute($params);
            jsonResponse(true, 'Enrichment proposals loaded.', [
                'proposals' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            ]);
        } catch (\Throwable $e) {
            error_log('[Enrichment index] ' . 'Operation failed.');
            jsonResponse(false, 'Could not load enrichment proposals.', [], 500);
        }
    }

    public static function approve(): void
    {
        self::decide(true);
    }

    public static function reject(): void
    {
        self::decide(false);
    }

    private static function decide(bool $approve): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $admin = oroconnect_require_admin();

        $body = self::readJsonBody();
        $historyId = (int) ($body['history_id'] ?? 0);
        $reason = trim((string) ($body['reason'] ?? ''));
        if ($historyId < 1) {
            jsonResponse(false, 'history_id is required.', [], 422);
        }
        if ($reason === '') {
            jsonResponse(false, 'A decision reason is required.', [], 422);
        }

        try {
            $pdo = getDatabase();
            $pdo->beginTransaction();
            try {
                $result = ResidentEnrichmentService::decideProposal($pdo, (int) $admin['id'], $historyId, $approve, $reason);
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            if (($result['outcome'] ?? '') === 'stale') {
                jsonResponse(false, 'The proposal or its claimant, link, or record state changed. It was marked superseded; review current evidence before proposing changes again.', $result, 409);
            }
            jsonResponse(true, $approve ? 'Proposal applied.' : 'Proposal rejected.', $result);
        } catch (PDOException $e) {
            error_log('[Enrichment decide] Database persistence failed; decision rolled back.');
            jsonResponse(false,'Could not decide the proposal. Please try again.',[],503);
        } catch (RuntimeException $e) {
            jsonResponse(false, $e->getMessage(), [], 409);
        } catch (\Throwable $e) {
            error_log('[Enrichment decide] ' . 'Operation failed.');
            jsonResponse(false, 'Could not decide the proposal.', [], 500);
        }
    }
}

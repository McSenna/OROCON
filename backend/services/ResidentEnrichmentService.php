<?php
/**
 * OROCONNECT - controlled masterlist enrichment from registration snapshots.
 *
 * DB-RECOVERY-13D.2: fills missing demographic/contact fields on an already
 * linked official resident row from the immutable registration snapshot. Only
 * the six-field allowlist is ever touched; identity fields, Purok, system
 * columns, evidence, and ID numbers are unreachable by construction. Manual
 * approvals apply eligible blank fields; automatic name-only approvals record
 * pending/conflict proposals without changing official data. Suspended
 * accounts never enrich. The caller owns the transaction; every failure
 * throws so the caller rolls back instead of committing partial history.
 */

declare(strict_types=1);

require_once __DIR__ . '/ResidentMatchingService.php';
require_once __DIR__ . '/VerificationService.php';
require_once __DIR__ . '/EnrichmentProposalContext.php';

final class ResidentEnrichmentService
{
    /**
     * field => max storable length (mirrors residents column limits; address
     * is TEXT with a generous operational cap).
     */
    public const ALLOWLIST = [
        'birthdate' => 10,
        'place_of_birth' => 150,
        'gender' => 20,
        'house_no' => 50,
        'address' => 2000,
        'contact_number' => 50,
    ];

    /**
     * Enrich one linked official row from a registration snapshot.
     *
     * @param array<string, mixed> $snapshot Registration snapshot fields.
     * @param array{user_id:int, verification_log_id:int, admin_id?:int|null, approval_method:'manual'|'automatic', mode:'apply'|'propose'} $context
     * @return array{applied:list<string>, proposed:list<string>, conflicts:list<string>, skipped:list<string>}
     * @throws RuntimeException On any precondition or persistence failure.
     */
    public static function enrichFromSnapshot(PDO $pdo, int $residentId, array $snapshot, array $context): array
    {
        EnrichmentProposalContext::requireTransaction($pdo);
        $userId = (int) ($context['user_id'] ?? 0);
        $logId = (int) ($context['verification_log_id'] ?? 0);
        $adminId = isset($context['admin_id']) ? (int) $context['admin_id'] : null;
        $method = (string) ($context['approval_method'] ?? '');
        $mode = (string) ($context['mode'] ?? '');
        if ($residentId < 1 || $userId < 1 || $logId < 1) {
            throw new RuntimeException('A valid resident, account, and verification record are required.');
        }
        if (!in_array($method, ['manual', 'automatic'], true) || !in_array($mode, ['apply', 'propose'], true)) {
            throw new RuntimeException('A valid approval method and mode are required.');
        }
        if ($method==='automatic' && $mode!=='propose') {
            throw new EnrichmentEligibilityException('Automatic enrichment may only propose changes for administrator review.');
        }
        if ($method==='manual') { EnrichmentProposalContext::authorizeAdministrator($pdo,(int)$adminId); }
        $creationContext = $method === 'automatic' ? [
            'user_id'=>$userId,'verification_log_id'=>$logId,'admin_id'=>$adminId,
            'approval_method'=>$method,'mode'=>$mode,
        ] : [];
        EnrichmentProposalContext::fingerprint($pdo,$userId,$residentId,$logId,$creationContext);

        // Suspended, disputed, or released-link accounts never enrich: the
        // claimant must hold the link in good standing right now.
        $standingStmt = $pdo->prepare(
            'SELECT u.verification_status AS ust, r.user_id AS ruid
              FROM users u LEFT JOIN residents r ON r.id = :rid
              WHERE u.id = :uid LIMIT 1 FOR UPDATE'
        );
        $standingStmt->execute([':rid' => $residentId, ':uid' => $userId]);
        $standing = $standingStmt->fetch(PDO::FETCH_ASSOC);
        if (!$standing) {
            throw new RuntimeException('The claimant account no longer exists.');
        }
        if (strtolower((string) ($standing['ust'] ?? '')) === 'suspended') {
            throw new RuntimeException('A suspended account cannot enrich official records.');
        }
        if ((int) ($standing['ruid'] ?? 0) !== $userId) {
            throw new RuntimeException('The resident is no longer linked to this account.');
        }

        $rowStmt = $pdo->prepare(
            'SELECT id, birthdate, place_of_birth, gender, house_no, address, contact_number
              FROM residents WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $rowStmt->execute([':id' => $residentId]);
        $resident = $rowStmt->fetch(PDO::FETCH_ASSOC);
        if (!$resident) {
            throw new RuntimeException('The official resident record no longer exists.');
        }

        $startingHistoryId=(int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM resident_field_history')->fetchColumn();
        $result = ['applied' => [], 'proposed' => [], 'conflicts' => [], 'skipped' => []];
        foreach (self::ALLOWLIST as $field => $maxLength) {
            // Idempotency: the same approval operation never records a field
            // twice (a rolled-back retry starts clean, so any existing row
            // here means this operation already handled the field).
            $existsStmt = $pdo->prepare(
                'SELECT id FROM resident_field_history
                  WHERE resident_id = :resident_id AND verification_log_id = :log_id AND field_name = :field_name
                  LIMIT 1'
            );
            $existsStmt->execute([':resident_id' => $residentId, ':log_id' => $logId, ':field_name' => $field]);
            if ($existsStmt->fetchColumn() !== false) {
                $result['skipped'][] = $field;
                continue;
            }
            // contact_number is stored on users.phone_number at registration;
            // the snapshot carries it as phone_number.
            $raw = $snapshot[$field] ?? ($field === 'contact_number' ? ($snapshot['phone_number'] ?? null) : null);
            $candidate = self::cleanValue($field, $raw, $maxLength);
            if ($candidate === null) {
                $result['skipped'][] = $field;
                continue;
            }
            $currentRaw = $resident[$field] ?? null;
            $current = $currentRaw === null ? null : trim((string) $currentRaw);
            if ($current === null || $current === '') {
                if ($mode === 'apply') {
                    self::updateField($pdo, $residentId, $field, $candidate);
                    self::recordHistory($pdo, $residentId, $userId, $logId, $field, null, $candidate, 1, 'applied', $adminId, $method);
                    $result['applied'][] = $field;
                } else {
                    self::recordProposal($pdo, $residentId, $userId, $logId, $field, null, $candidate, 'pending', $adminId, $method);
                    $result['proposed'][] = $field;
                }
                continue;
            }
            if ($current === $candidate) {
                $result['skipped'][] = $field;
                continue;
            }
            self::recordProposal($pdo, $residentId, $userId, $logId, $field, $current, $candidate, 'conflict', $adminId, $method);
            $result['conflicts'][] = $field;
        }

        $pending=$pdo->prepare("SELECT id FROM resident_field_history WHERE resident_id=:resident AND verification_log_id=:log AND status IN ('pending','conflict') AND id>:start_id");
        $pending->execute(['resident'=>$residentId,'log'=>$logId,'start_id'=>$startingHistoryId]);
        EnrichmentProposalContext::record($pdo,$pending->fetchAll(PDO::FETCH_COLUMN),$adminId,$creationContext);
        return $result;
    }

    /**
     * Decide one pending/conflict proposal. Re-reads the live official value
     * under lock: a value changed since the proposal was recorded marks the
     * proposal superseded instead of overwriting. Returns the outcome; throws
     * only on invalid input, missing rows, decided proposals, or persistence
     * failures (caller rolls back).
     *
     * @return array{outcome:'applied'|'rejected'|'stale', resident_id:int, field_name:string}
     * @throws RuntimeException
     */
    public static function decideProposal(PDO $pdo, int $adminId, int $historyId, bool $approve, string $reason): array
    {
        EnrichmentProposalContext::authorizeAdministrator($pdo,$adminId);
        $reason = trim($reason);
        if ($adminId < 1 || $historyId < 1) {
            throw new RuntimeException('A valid administrator and proposal are required.');
        }
        if ($reason === '') {
            throw new RuntimeException('A decision reason is required.');
        }

        $historyStmt = $pdo->prepare(
            'SELECT *
              FROM resident_field_history WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $historyStmt->execute([':id' => $historyId]);
        $proposal = $historyStmt->fetch(PDO::FETCH_ASSOC);
        if (!$proposal) {
            throw new RuntimeException('The proposal no longer exists.');
        }
        if (!in_array((string) ($proposal['status'] ?? ''), ['pending', 'conflict'], true)) {
            throw new RuntimeException('This proposal has already been decided.');
        }
        $field = (string) ($proposal['field_name'] ?? '');
        if (!array_key_exists($field, self::ALLOWLIST)) {
            throw new RuntimeException('This proposal targets a field outside the enrichment allowlist.');
        }
        $residentId = (int) $proposal['resident_id'];
        $userId = (int) ($proposal['user_id'] ?? 0);
        $logId = (int) ($proposal['verification_log_id'] ?? 0);

        if ($approve && !EnrichmentProposalContext::matches($pdo,$proposal)) {
            self::markProposal($pdo,$historyId,'superseded',0,$adminId,$reason);
            self::auditDecision($pdo,$adminId,$userId,$logId,$residentId,$field,'superseded',$reason);
            VerificationService::logReviewAuditStrict($pdo,$logId,$adminId,'enrichment_superseded',
                (string)$proposal['status'],'superseded','Proposal eligibility or creation state changed. ' . $reason);
            return ['outcome'=>'stale','resident_id'=>$residentId,'field_name'=>$field];
        }

        $rowStmt = $pdo->prepare(
            'SELECT id FROM residents WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $rowStmt->execute([':id' => $residentId]);
        $resident = $rowStmt->fetch(PDO::FETCH_ASSOC);
        if (!$resident) {
            throw new RuntimeException('The official resident record no longer exists.');
        }
        $liveStmt = $pdo->prepare('SELECT ' . $field . ' FROM residents WHERE id = :id LIMIT 1');
        $liveStmt->execute([':id' => $residentId]);
        $liveRaw = $liveStmt->fetchColumn();
        $live = $liveRaw === null || $liveRaw === false ? null : trim((string) $liveRaw);
        $recordedPrev = $proposal['previous_value'] === null ? null : trim((string) $proposal['previous_value']);
        if ($live==='') { $live=null; }
        if ($recordedPrev==='') { $recordedPrev=null; }
        if ($live !== $recordedPrev) {
            self::markProposal($pdo, $historyId, 'superseded', 0, $adminId, $reason);
            self::auditDecision($pdo, $adminId, $userId, $logId, $residentId, $field, 'superseded', $reason);
            VerificationService::logReviewAuditStrict($pdo,$logId,$adminId,'enrichment_superseded',
                (string)$proposal['status'],'superseded','Official field changed before resolution. ' . $reason);
            return ['outcome' => 'stale', 'resident_id' => $residentId, 'field_name' => $field];
        }

        if (!$approve) {
            self::markProposal($pdo, $historyId, 'rejected', 0, $adminId, $reason);
            self::auditDecision($pdo, $adminId, $userId, $logId, $residentId, $field, 'rejected', $reason);
            VerificationService::logReviewAuditStrict(
                $pdo, $logId, $adminId, 'enrichment_rejected', (string) ($proposal['status'] ?? ''), 'rejected',
                'Enrichment proposal for ' . $field . ' rejected: ' . $reason
            );
            return ['outcome' => 'rejected', 'resident_id' => $residentId, 'field_name' => $field];
        }

        if ($live !== null) {
            throw new RuntimeException('Enrichment only fills blank official fields. Review existing data through the resident correction workflow.');
        }
        $value = self::cleanValue($field, $proposal['proposed_value'] ?? null, self::ALLOWLIST[$field]);
        if ($value === null) {
            throw new RuntimeException('The proposed value is no longer valid.');
        }
        self::updateField($pdo, $residentId, $field, $value);
        self::markProposal($pdo, $historyId, 'applied', 1, $adminId, $reason);
        self::auditDecision($pdo, $adminId, $userId, $logId, $residentId, $field, 'applied', $reason);
        VerificationService::logReviewAuditStrict(
            $pdo, $logId, $adminId, 'enrichment_approved', (string) ($proposal['status'] ?? ''), 'applied',
            'Enrichment proposal for ' . $field . ' approved: ' . $reason
        );
        return ['outcome' => 'applied', 'resident_id' => $residentId, 'field_name' => $field];
    }

    /**
     * Normalize one snapshot value: null when blank, overlong, or malformed
     * (birthdate must be YYYY-MM-DD). Never throws for bad input.
     */
    private static function cleanValue(string $field, mixed $value, int $maxLength): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '' || mb_strlen($text) > $maxLength) {
            return null;
        }
        if ($field === 'birthdate') {
            $date = ResidentMatchingService::normalizeDate($text);
            return $date === '' ? null : $date;
        }
        return $text;
    }

    /** @throws RuntimeException */
    private static function updateField(PDO $pdo, int $residentId, string $field, string $value): void
    {
        if (!array_key_exists($field, self::ALLOWLIST)) {
            throw new RuntimeException('Field outside the enrichment allowlist.');
        }
        $stmt = $pdo->prepare('UPDATE residents SET ' . $field . ' = :value WHERE id = :id LIMIT 1');
        $stmt->execute([':value' => $value, ':id' => $residentId]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('The official resident record could not be updated.');
        }
    }

    /** @throws RuntimeException */
    private static function recordHistory(
        PDO $pdo, int $residentId, int $userId, int $logId, string $field,
        ?string $previous, string $proposed, int $applied, string $status,
        ?int $adminId, string $method
    ): void {
        $stmt = $pdo->prepare(
            'INSERT INTO resident_field_history
                (resident_id, user_id, verification_log_id, field_name,
                 previous_value, proposed_value, applied, status, source, approval_method, admin_id)
              VALUES
                (:resident_id, :user_id, :log_id, :field_name,
                 :previous_value, :proposed_value, :applied, :status, :source, :method, :admin_id)'
        );
        $stmt->execute([
            ':resident_id' => $residentId,
            ':user_id' => $userId,
            ':log_id' => $logId,
            ':field_name' => $field,
            ':previous_value' => $previous,
            ':proposed_value' => $proposed,
            ':applied' => $applied,
            ':status' => $status,
            ':source' => 'registration_snapshot',
            ':method' => $method,
            ':admin_id' => $adminId,
        ]);
    }

    /**
     * Insert a pending/conflict proposal row. The caller checks existence
     * first (see enrichFromSnapshot); the UNIQUE key is the backstop.
     */
    private static function recordProposal(
        PDO $pdo, int $residentId, int $userId, int $logId, string $field,
        ?string $previous, string $proposed, string $status,
        ?int $adminId, string $method
    ): void {
        $existsStmt = $pdo->prepare(
            'SELECT id FROM resident_field_history
              WHERE resident_id = :resident_id AND verification_log_id = :log_id AND field_name = :field_name
              LIMIT 1'
        );
        $existsStmt->execute([':resident_id' => $residentId, ':log_id' => $logId, ':field_name' => $field]);
        if ($existsStmt->fetchColumn() !== false) {
            return;
        }
        self::recordHistory($pdo, $residentId, $userId, $logId, $field, $previous, $proposed, 0, $status, $adminId, $method);
    }

    /** @throws RuntimeException */
    private static function markProposal(
        PDO $pdo, int $historyId, string $status, int $applied, int $adminId, string $reason
    ): void {
        $stmt = $pdo->prepare(
            'UPDATE resident_field_history
              SET status = :status, applied = :applied,
                  decided_by = :decided_by, decided_at = CURRENT_TIMESTAMP,
                  decision_reason = :reason
              WHERE id = :id LIMIT 1'
        );
        $stmt->execute([
            ':status' => $status,
            ':applied' => $applied,
            ':decided_by' => $adminId,
            ':reason' => $reason,
            ':id' => $historyId,
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('The proposal could not be updated.');
        }
    }

    private static function auditDecision(
        PDO $pdo, int $adminId, int $userId, int $logId, int $residentId,
        string $field, string $outcome, string $reason
    ): void {
        VerificationService::logTimelineEventStrict(
            $pdo, $userId, $logId, 'enrichment_' . $outcome,
            'Enrichment ' . $outcome,
            'Official field ' . $field . ' for resident #' . $residentId . ': ' . $outcome . '. ' . $reason
        );
        VerificationService::auditLogStrict($pdo, 'resident_enrichment_' . $outcome, $adminId, $userId, [
            'resident_id' => $residentId,
            'verification_log_id' => $logId,
            'field_name' => $field,
            'reason' => $reason,
        ]);
    }
}

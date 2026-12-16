<?php

declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeActivationGuard.php';

require_once __DIR__ . '/ResidentMatchingService.php';

/**
 * OROCONNECT — verification lifecycle, timelines, risk scoring, user sync.
 */

final class VerificationService
{
    public const RISK_LOW = 'low_risk';
    public const RISK_MEDIUM = 'medium_risk';
    public const RISK_HIGH = 'high_risk';

    /**
     * Map log outcome → users.verification_status.
     * Failed auto-checks do NOT mark the resident as pending review.
     */
    public static function userStatusForLogOutcome(string $logStatus): ?string
    {
        return match ($logStatus) {
            'verified', 'manually_approved' => 'verified',
            'manually_rejected' => 'rejected',
            'pending', 'under_review' => 'pending',
            'failed' => null,
            default => null,
        };
    }

    /**
     * Active queue rows that block a new resident submission.
     */
    public static function findActiveSubmission(PDO $pdo, int $userId): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT id, verification_status, created_at
             FROM face_verification_logs
             WHERE user_id = :uid
               AND verification_status IN ('pending', 'under_review')
             ORDER BY created_at DESC
             LIMIT 1"
        );
        $stmt->execute([':uid' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public static function computeRiskLevel(
        PDO $pdo,
        int $confidence,
        bool $livenessPassed,
        ?string $failureReason,
        ?int $userId
    ): string {
        $attempts = $userId !== null && $userId > 0
            ? self::countRecentAttempts($pdo, $userId, 24)
            : 0;
        $failures = $userId !== null && $userId > 0
            ? self::countRecentFailures($pdo, $userId, 24)
            : 0;

        if (
            ($confidence > 0 && $confidence < 80)
            || $failureReason === 'liveness_failed'
            || $failures >= 2
            || $attempts >= 4
        ) {
            return self::RISK_HIGH;
        }

        $hasWarning = $failureReason !== null && $failureReason !== ''
            || ($confidence > 0 && $confidence >= 80 && $confidence < 90);

        if ($hasWarning) {
            return self::RISK_MEDIUM;
        }

        if ($confidence >= 90 && $livenessPassed && ($failureReason === null || $failureReason === '')) {
            return self::RISK_LOW;
        }

        return self::RISK_MEDIUM;
    }

    public static function computePriorityScore(
        int $confidence,
        string $riskLevel,
        bool $livenessPassed,
        ?string $failureReason,
        string $createdAt
    ): int {
        $score = 0;

        $score += match ($riskLevel) {
            self::RISK_HIGH => 40,
            self::RISK_MEDIUM => 22,
            default => 8,
        };

        if ($confidence > 0 && $confidence < 80) {
            $score += 30;
        } elseif ($confidence > 0 && $confidence < 90) {
            $score += 15;
        }

        if (!$livenessPassed) {
            $score += 12;
        }
        if ($failureReason !== null && $failureReason !== '') {
            $score += 10;
        }

        $ts = strtotime($createdAt);
        if ($ts !== false) {
            $ageHours = max(0, (int) floor((time() - $ts) / 3600));
            $score += min(25, $ageHours * 2);
        }

        return min(100, $score);
    }

    public static function syncUserVerificationStatus(
        PDO $pdo,
        int $userId,
        string $userStatus,
        ?string $notes = null
    ): void {
        if (!in_array($userStatus, ['unverified', 'pending', 'verified', 'rejected', 'suspended'], true)) {
            return;
        }
        if ($userStatus==='verified') RegistrationIntakeActivationGuard::legacy($pdo,$userId);

        $stmt = $pdo->prepare(
            'UPDATE users
             SET verification_status = :st,
                 verification_updated_at = CURRENT_TIMESTAMP,
                 verification_notes = COALESCE(:notes, verification_notes)
             WHERE id = :id
             LIMIT 1'
        );
        if (!$stmt->execute([
            ':st' => $userStatus,
            ':notes' => $notes,
            ':id' => $userId,
        ])) { throw new RuntimeException('Account verification update failed.'); }

        $residentSt = match ($userStatus) {
            'verified' => 'verified',
            'rejected' => 'rejected',
            // Suspended accounts keep their link and names; only the claim
            // state returns to pending until an explicit reinstatement.
            'suspended' => 'pending',
            default => 'pending',
        };
        $residentUpdate = $pdo->prepare(
            'UPDATE residents SET verification_status = :st WHERE user_id = :uid'
        );
        if (!$residentUpdate->execute([':st' => $residentSt, ':uid' => $userId])) { throw new RuntimeException('Resident verification update failed.'); }
    }

    public static function hasNameOnlyApproval(PDO $pdo, int $userId): bool
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('A valid resident account is required.');
        }

        $stmt = $pdo->prepare(
            "SELECT
                MAX(CASE WHEN verification_status IN ('manually_approved', 'verified') THEN 1 ELSE 0 END) AS full_assurance,
                MAX(CASE WHEN verification_status = 'auto_approved' THEN 1 ELSE 0 END) AS name_only_approval
             FROM face_verification_logs
             WHERE user_id = :id"
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)
            || !array_key_exists('full_assurance', $row)
            || !array_key_exists('name_only_approval', $row)
        ) {
            throw new RuntimeException('Identity assurance could not be determined.');
        }

        if((int)$row['name_only_approval']===1&&(int)$row['full_assurance']===0
            &&defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true){
            $c=UnifiedDevelopment::configuration();
            if(($c['localhost_demo']??null)===true&&isset($c['local_hybrid_policy'])){
                // A local hybrid decision is distinct from historical name-only
                // approvals. Require its committed policy audit and owned link.
                $q=$pdo->prepare("SELECT a.metadata_json FROM admin_action_audit_logs a JOIN residents r ON r.user_id=a.target_user_id JOIN users u ON u.id=r.user_id WHERE a.action_type='registration_intake_auto_approved' AND a.target_user_id=? AND u.verification_status='verified' AND r.verification_status='verified' AND r.masterlist_status='active' ORDER BY a.id DESC LIMIT 1");$q->execute([$userId]);$metadata=$q->fetchColumn();
                $decision=is_string($metadata)?json_decode($metadata,true):null;
                if(is_array($decision)&&($decision['policy_reference']??null)===$c['local_hybrid_policy']['approval_reference']&&($decision['biometric_verification_performed']??null)===false)return false;
            }
        }
        return (int) $row['name_only_approval'] === 1
            && (int) $row['full_assurance'] === 0;
    }

    /**
     * Approve account access after a name-only match without asserting that
     * identity was verified or changing the linked masterlist resident status.
     */
    public static function syncNameOnlyAccountApproval(PDO $pdo, int $userId, string $notes): void
    {
        if (!$pdo->inTransaction()) throw new LogicException('Account approval requires a transaction.');
        if ($userId < 1) {
            throw new InvalidArgumentException('A valid resident account is required.');
        }
        RegistrationIntakeActivationGuard::legacy($pdo,$userId);

        $stmt = $pdo->prepare(
            "UPDATE users
             SET verification_status = 'verified',
                 verification_updated_at = CURRENT_TIMESTAMP,
                 verification_notes = :notes
             WHERE id = :id
               AND role = 'resident'
               AND verification_status IN ('unverified', 'pending')
             LIMIT 1"
        );
        $stmt->execute([':notes' => $notes, ':id' => $userId]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Name-only account approval could not be recorded.');
        }
    }

    /**
     * Link one stored possible-match resident during an approval transaction.
     * The caller must already own the surrounding transaction.
     *
     * @throws RuntimeException when the candidate is no longer safe to link.
     */
    public static function linkMasterlistResident(PDO $pdo, int $userId, int $residentId): void
    {
        if (!$pdo->inTransaction()) throw new LogicException('Masterlist linking requires a transaction.');
        if ($userId < 1 || $residentId < 1) {
            throw new RuntimeException('This possible match has no valid pending resident link.');
        }
        RegistrationIntakeActivationGuard::legacy($pdo,$userId);

        $candidateStmt = $pdo->prepare(
            'SELECT id, user_id, masterlist_status, record_source
             FROM residents WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $candidateStmt->execute([':id' => $residentId]);
        $candidate = $candidateStmt->fetch(PDO::FETCH_ASSOC);
        if (!$candidate) {
            throw new RuntimeException('The proposed masterlist resident no longer exists.');
        }
        if (!ResidentMatchingService::isEligibleOfficialRecord($candidate)) {
            throw new RuntimeException('The proposed resident is not active or is not an official masterlist record.');
        }
        if ($candidate['user_id'] !== null) {
            throw new RuntimeException('The proposed masterlist resident is already linked to another account.');
        }

        $existingResidentStmt = $pdo->prepare(
            'SELECT id FROM residents WHERE user_id = :user_id LIMIT 1 FOR UPDATE'
        );
        $existingResidentStmt->execute([':user_id' => $userId]);
        if ($existingResidentStmt->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException('This account already has a resident record and cannot claim another one.');
        }

        $linkStmt = $pdo->prepare(
            'UPDATE residents SET user_id = :user_id WHERE id = :id AND user_id IS NULL LIMIT 1'
        );
        $linkStmt->execute([':user_id' => $userId, ':id' => $residentId]);
        if ($linkStmt->rowCount() !== 1) {
            throw new RuntimeException('The proposed masterlist resident could not be linked safely.');
        }
    }

    /**
     * Suspend a masterlist-based automatic approval under dispute.
     * Freezes the account immediately (login refused, live sessions die on
     * next request) while preserving the resident link, names, Purok,
     * evidence, and audit history for review. Never unlinks. The caller must
     * already own the surrounding transaction.
     *
     * @throws RuntimeException when the account is not eligible for this action.
     */
    public static function suspendAutoApproved(PDO $pdo, int $adminId, int $userId, string $reason): array
    {
        $reason = trim($reason);
        if ($adminId < 1 || $userId < 1) {
            throw new RuntimeException('A valid administrator and account are required.');
        }
        if ($reason === '') {
            throw new RuntimeException('A suspension reason is required.');
        }

        $userStmt = $pdo->prepare(
            'SELECT id, role, verification_status FROM users WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $userStmt->execute([':id' => $userId]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || strtolower((string) ($user['role'] ?? '')) !== 'resident') {
            throw new RuntimeException('Only resident accounts can be suspended through this action.');
        }
        if ((string) ($user['verification_status'] ?? '') === 'suspended') {
            throw new RuntimeException('This account is already suspended.');
        }
        if ((string) ($user['verification_status'] ?? '') !== 'verified') {
            throw new RuntimeException('Only an approved account can be suspended through this action.');
        }

        // Eligibility: at least one automatic-approval record and no later
        // full-assurance (manual or biometric) approval. Staff-reviewed
        // accounts stay under the manual process, never this action.
        $assuranceStmt = $pdo->prepare(
            "SELECT
                MAX(CASE WHEN verification_status = 'auto_approved' THEN id ELSE NULL END) AS auto_log_id,
                MAX(CASE WHEN verification_status IN ('manually_approved', 'verified') THEN 1 ELSE 0 END) AS full_assurance
              FROM face_verification_logs WHERE user_id = :id"
        );
        $assuranceStmt->execute([':id' => $userId]);
        $assurance = $assuranceStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $autoLogId = (int) ($assurance['auto_log_id'] ?? 0);
        if ($autoLogId < 1) {
            throw new RuntimeException('This account has no automatic masterlist approval to suspend.');
        }
        if ((int) ($assurance['full_assurance'] ?? 0) === 1) {
            throw new RuntimeException('This account completed a full identity review and cannot be suspended through this action.');
        }

        $note = 'Suspended by administrator #' . $adminId . ': ' . $reason;
        self::syncUserVerificationStatus($pdo, $userId, 'suspended', $note);

        self::logReviewAuditStrict($pdo, $autoLogId, $adminId, 'suspended', 'auto_approved', 'suspended', $note);
        self::logTimelineEventStrict(
            $pdo,
            $userId,
            $autoLogId,
            'verification_suspended',
            'Account suspended pending review',
            'Your account was suspended pending an administrator review of the masterlist record. ' . $reason
        );
        self::auditLogStrict($pdo, 'resident_auto_approval_suspended', $adminId, $userId, [
            'verification_log_id' => $autoLogId,
            'reason' => $reason,
        ]);

        return ['user_id' => $userId, 'verification_log_id' => $autoLogId];
    }

    /**
     * Reinstate a suspended automatic approval after explicit review.
     * Re-validates the still-owned, still-active official link so a duplicate
     * link is impossible, then restores the approved state. Never bypasses
     * review silently: the administrator, reason, and timestamp are recorded.
     * The caller must already own the surrounding transaction.
     *
     * @throws RuntimeException when reinstatement preconditions fail.
     */
    public static function reinstateAutoApproved(PDO $pdo, int $adminId, int $userId, string $reason): array
    {
        RegistrationIntakeActivationGuard::legacy($pdo,$userId);
        $reason = trim($reason);
        if ($adminId < 1 || $userId < 1) {
            throw new RuntimeException('A valid administrator and account are required.');
        }
        if ($reason === '') {
            throw new RuntimeException('A reinstatement reason is required.');
        }

        $userStmt = $pdo->prepare(
            'SELECT id, role, verification_status FROM users WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $userStmt->execute([':id' => $userId]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || strtolower((string) ($user['role'] ?? '')) !== 'resident') {
            throw new RuntimeException('Only resident accounts can be reinstated through this action.');
        }
        if ((string) ($user['verification_status'] ?? '') !== 'suspended') {
            throw new RuntimeException('Only a suspended account can be reinstated through this action.');
        }

        $residentStmt = $pdo->prepare(
            'SELECT id, user_id, masterlist_status, record_source
              FROM residents WHERE user_id = :user_id LIMIT 1 FOR UPDATE'
        );
        $residentStmt->execute([':user_id' => $userId]);
        $resident = $residentStmt->fetch(PDO::FETCH_ASSOC);
        if (!$resident) {
            throw new RuntimeException('This account has no linked resident record to reinstate.');
        }
        if (!ResidentMatchingService::isEligibleOfficialRecord($resident)) {
            throw new RuntimeException('The linked resident is no longer an active official masterlist record.');
        }
        $residentId = (int) $resident['id'];

        $logStmt = $pdo->prepare(
            "SELECT id FROM face_verification_logs
              WHERE user_id = :id AND verification_status = 'auto_approved'
              ORDER BY created_at DESC, id DESC LIMIT 1 FOR UPDATE"
        );
        $logStmt->execute([':id' => $userId]);
        $autoLogId = (int) ($logStmt->fetchColumn() ?: 0);
        if ($autoLogId < 1) {
            throw new RuntimeException('No automatic approval record remains for this account.');
        }

        $note = 'Reinstated by administrator #' . $adminId . ' after dispute review: ' . $reason;
        self::syncUserVerificationStatus($pdo, $userId, 'verified', $note);

        self::logReviewAuditStrict($pdo, $autoLogId, $adminId, 'reinstated', 'suspended', 'auto_approved', $note);
        self::logTimelineEventStrict(
            $pdo,
            $userId,
            $autoLogId,
            'verification_reinstated',
            'Account reinstated',
            'Your account was reinstated after an administrator review. ' . $reason
        );
        self::auditLogStrict($pdo, 'resident_auto_approval_reinstated', $adminId, $userId, [
            'verification_log_id' => $autoLogId,
            'resident_id' => $residentId,
            'reason' => $reason,
        ]);

        return ['user_id' => $userId, 'resident_id' => $residentId, 'verification_log_id' => $autoLogId];
    }

    /**
     * Release a disputed masterlist link from a suspended account.
     *
     * The official resident row is preserved byte-for-byte except for the
     * link itself (user_id NULL) and the neutral pending claim state: names,
     * Purok, source, and masterlist status are never modified, and the record
     * becomes claimable again through the ordinary registration flow. The
     * suspended account, its evidence, and all history stay intact; nothing
     * is transferred, approved, or reinstated here. Service records that
     * reference the resident keep their stored ownership. The caller must
     * already own the surrounding transaction.
     *
     * @throws RuntimeException when any precondition fails.
     */
    public static function releaseDisputedLink(PDO $pdo, int $adminId, int $userId, int $residentId, string $reason): array
    {
        $reason = trim($reason);
        if ($adminId < 1 || $userId < 1 || $residentId < 1) {
            throw new RuntimeException('A valid administrator, account, and resident are required.');
        }
        if ($reason === '') {
            throw new RuntimeException('A release reason is required.');
        }

        $userStmt = $pdo->prepare(
            'SELECT id, role, verification_status FROM users WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $userStmt->execute([':id' => $userId]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || strtolower((string) ($user['role'] ?? '')) !== 'resident') {
            throw new RuntimeException('Only a resident account link can be released through this action.');
        }
        if ((string) ($user['verification_status'] ?? '') !== 'suspended') {
            throw new RuntimeException('Only a suspended account link can be released through this action.');
        }

        $residentStmt = $pdo->prepare(
            'SELECT id, user_id, first_name, middle_name, last_name, suffix, purok,
                    masterlist_status, record_source, verification_status
              FROM residents WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $residentStmt->execute([':id' => $residentId]);
        $resident = $residentStmt->fetch(PDO::FETCH_ASSOC);
        if (!$resident) {
            throw new RuntimeException('The official resident record no longer exists.');
        }
        if ((int) ($resident['user_id'] ?? 0) !== $userId) {
            throw new RuntimeException('This resident is not linked to the given account.');
        }
        if (!ResidentMatchingService::isEligibleOfficialRecord($resident)) {
            throw new RuntimeException('Only an active official masterlist record can be released through this action.');
        }

        $autoStmt = $pdo->prepare(
            "SELECT id FROM face_verification_logs
              WHERE user_id = :user_id AND matched_resident_id = :resident_id
                AND verification_status = 'auto_approved'
              ORDER BY created_at DESC, id DESC LIMIT 1 FOR UPDATE"
        );
        $autoStmt->execute([':user_id' => $userId, ':resident_id' => $residentId]);
        $autoLogId = (int) ($autoStmt->fetchColumn() ?: 0);
        if ($autoLogId < 1) {
            throw new RuntimeException('No automatic approval links this resident to the given account.');
        }

        $releaseStmt = $pdo->prepare(
            "UPDATE residents SET user_id = NULL, verification_status = 'pending'
              WHERE id = :id AND user_id = :user_id LIMIT 1"
        );
        $releaseStmt->execute([':id' => $residentId, ':user_id' => $userId]);
        if ($releaseStmt->rowCount() !== 1) {
            throw new RuntimeException('The resident link changed during review and was not released.');
        }

        $note = 'Link released by administrator #' . $adminId . ': ' . $reason
            . ' Resident names and Purok preserved; account remains suspended.';
        self::logReviewAuditStrict($pdo, $autoLogId, $adminId, 'link_released', 'linked', 'unlinked', $note);
        self::logTimelineEventStrict(
            $pdo,
            $userId,
            $autoLogId,
            'masterlist_link_released',
            'Masterlist link released',
            'The official resident record was released from your account after an administrator review. Your account remains suspended. ' . $reason
        );
        self::auditLogStrict($pdo, 'resident_masterlist_link_released', $adminId, $userId, [
            'resident_id' => $residentId,
            'verification_log_id' => $autoLogId,
            'reason' => $reason,
            'previous_link' => ['resident_id' => $residentId, 'user_id' => $userId],
            'resulting_link' => 'unlinked',
        ]);

        return ['user_id' => $userId, 'resident_id' => $residentId, 'verification_log_id' => $autoLogId];
    }

    /**
     * Fail-closed audit writers for system-initiated actions. Unlike the
     * best-effort helpers, these throw so the surrounding transaction rolls
     * back instead of committing without its mandatory audit trail.
     */
    public static function logReviewAuditStrict(
        PDO $pdo,
        int $verificationLogId,
        ?int $adminId,
        string $action,
        ?string $previousStatus,
        ?string $newStatus,
        ?string $notes = null
    ): void {
        $stmt = $pdo->prepare(
            'INSERT INTO verification_review_logs
                (verification_log_id, admin_id, action, previous_status, new_status, notes)
              VALUES
                (:log_id, :admin_id, :action, :prev, :new_st, :notes)'
        );
        $stmt->execute([
            ':log_id' => $verificationLogId,
            ':admin_id' => $adminId,
            ':action' => $action,
            ':prev' => $previousStatus,
            ':new_st' => $newStatus,
            ':notes' => $notes,
        ]);
    }

    public static function logTimelineEventStrict(
        PDO $pdo,
        ?int $userId,
        ?int $verificationLogId,
        string $eventType,
        string $eventTitle,
        ?string $eventDescription = null
    ): void {
        $stmt = $pdo->prepare(
            'INSERT INTO verification_timelines
                (user_id, verification_log_id, event_type, event_title, event_description)
              VALUES
                (:user_id, :log_id, :event_type, :title, :description)'
        );
        if (!$stmt->execute([
            ':user_id' => $userId,
            ':log_id' => $verificationLogId,
            ':event_type' => $eventType,
            ':title' => $eventTitle,
            ':description' => $eventDescription,
        ])) { throw new RuntimeException('Verification timeline insert failed.'); }
    }

    public static function auditLogStrict(
        PDO $pdo,
        string $actionType,
        int $actorId,
        ?int $targetUserId,
        ?array $metadata = null
    ): void {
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
    }

    public static function logTimelineEvent(
        PDO $pdo,
        ?int $userId,
        ?int $verificationLogId,
        string $eventType,
        string $eventTitle,
        ?string $eventDescription = null
    ): void {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO verification_timelines
                    (user_id, verification_log_id, event_type, event_title, event_description)
                 VALUES
                    (:user_id, :log_id, :event_type, :title, :description)'
            );
            $stmt->execute([
                ':user_id' => $userId,
                ':log_id' => $verificationLogId,
                ':event_type' => $eventType,
                ':title' => $eventTitle,
                ':description' => $eventDescription,
            ]);
        } catch (\Throwable $e) {
            error_log('[Verification timeline] Operation failed.');
        }
    }

    public static function logReviewAudit(
        PDO $pdo,
        int $verificationLogId,
        ?int $adminId,
        string $action,
        ?string $previousStatus,
        ?string $newStatus,
        ?string $notes = null
    ): void {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO verification_review_logs
                    (verification_log_id, admin_id, action, previous_status, new_status, notes)
                 VALUES
                    (:log_id, :admin_id, :action, :prev, :new_st, :notes)'
            );
            $stmt->execute([
                ':log_id' => $verificationLogId,
                ':admin_id' => $adminId,
                ':action' => $action,
                ':prev' => $previousStatus,
                ':new_st' => $newStatus,
                ':notes' => $notes,
            ]);
        } catch (\Throwable $e) {
            error_log('[Verification review audit] Operation failed.');
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function getTimelineForUser(PDO $pdo, int $userId, int $limit = 100): array
    {
        $stmt = $pdo->prepare(
            'SELECT id, user_id, verification_log_id, event_type, event_title, event_description, created_at
             FROM verification_timelines
             WHERE user_id = :uid
             ORDER BY created_at ASC, id ASC
             LIMIT :lim'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function countRecentAttempts(PDO $pdo, int $userId, int $hours): int
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM face_verification_logs
             WHERE user_id = :uid AND created_at >= DATE_SUB(NOW(), INTERVAL :hrs HOUR)'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':hrs', $hours, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    public static function countRecentFailures(PDO $pdo, int $userId, int $hours): int
    {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM face_verification_logs
             WHERE user_id = :uid
               AND verification_status = 'failed'
               AND created_at >= DATE_SUB(NOW(), INTERVAL :hrs HOUR)"
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':hrs', $hours, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    public static function notifyVerificationOutcome(PDO $pdo, int $userId, bool $approved): void
    {
        require_once __DIR__ . '/MailService.php';
        require_once __DIR__ . '/SMSService.php';

        $stmt = $pdo->prepare(
            'SELECT name, email, phone_number FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return;
        }

        $name = (string) ($user['name'] ?? 'Resident');
        $email = (string) ($user['email'] ?? '');
        $phone = (string) ($user['phone_number'] ?? '');

        try {
            require_once __DIR__ . '/ResidentNotificationService.php';
            ResidentNotificationService::notify(
                $userId,
                $approved ? 'Identity verification approved' : 'Identity verification update',
                $approved ? 'Your OroConnect resident account has been verified and approved. You may now sign in and access barangay services.' : 'Your OroConnect identity verification was not approved. Please review the verification information or contact the barangay office for assistance.',
                false,
                false,
                $approved ? 'verification_approved' : 'verification_rejected'
            );
            if ($approved) {
                if ($email !== '') {
                    MailService::sendVerificationApprovedEmail($email, $name, $userId);
                }
                if ($phone !== '') {
                    SMSService::sendVerificationApprovedSms($phone, $name, $userId);
                }
            } else {
                if ($email !== '') {
                    MailService::sendVerificationRejectedEmail($email, $name, $userId);
                }
                if ($phone !== '') {
                    SMSService::sendVerificationRejectedSms($phone, $name, $userId);
                }
            }
        } catch (\Throwable $e) {
            error_log('[Verification notify] Operation failed.');
        }
    }
}

<?php
/**
 * OROCONNECT — Manual admin review for AI-assisted identity verification (operational queue).
 *
 * POST /face/review/approve
 * POST /face/review/reject
 * POST /face/review/begin   (pending → under_review)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../helpers/audit.php';
require_once __DIR__ . '/../services/VerificationService.php';
require_once __DIR__ . '/../services/RegistrationSubmissionService.php';
require_once __DIR__ . '/../services/ResidentEnrichmentService.php';
require_once __DIR__ . '/../services/RegistrationResolutionService.php';

final class VerificationReviewController
{
    /** Read-only, administrator-only current candidate review. */
    public static function resolutionContext(): void
    {
        self::registrationResolution(false);
    }

    public static function resolveRegistration(): void
    {
        self::registrationResolution(true);
    }

    private static function registrationResolution(bool $write): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== ($write ? 'POST' : 'GET')) {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $admin = oroconnect_require_admin();
        $body = $write ? self::readJsonBody() : $_GET;
        $id = filter_var($body['verification_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($id === false) jsonResponse(false, 'A verification ID is required.', [], 422);
        unset($body['verification_id']);
        try {
            // Invalid actions/reasons are rejected before acquiring a database handle.
            if ($write) $body = RegistrationResolutionService::validate($body);
            $pdo = getDatabase();
            $result = $write
                ? RegistrationResolutionService::resolve($pdo, (int)$admin['id'], $id, $body)
                : RegistrationResolutionService::inspect($pdo, (int)$admin['id'], $id);
        } catch (RegistrationResolutionException $e) {
            jsonResponse(false, $e->getMessage(), [], $e->httpStatus);
        } catch (Throwable $e) {
            // No provider calls: status, review audit and timeline commit atomically.
            error_log('Registration identity resolution failed.');
            jsonResponse(false, 'Registration review could not be saved. Reload before trying again.', [], 500);
        }
        jsonResponse(true, $write ? 'Registration review recorded.' : 'Registration candidates loaded.', $result);
    }

    private static function lockReviewEligibility(PDO $pdo,array $row,int $adminId): void
    {
        EnrichmentProposalContext::authorizeAdministrator($pdo,$adminId);
        $userId=(int)($row['user_id']??0);
        $s=$pdo->prepare('SELECT role,verification_status FROM users WHERE id=:id FOR UPDATE');
        $s->execute(['id'=>$userId]); $claimant=$s->fetch(PDO::FETCH_ASSOC);
        if (!$claimant || $claimant['role']!=='resident' || !in_array($claimant['verification_status'],['pending','unverified'],true)) {
            throw new EnrichmentEligibilityException('This claimant is not eligible for the pending registration review.');
        }
        $s=$pdo->prepare('SELECT id FROM face_verification_logs WHERE user_id=:id ORDER BY id DESC LIMIT 1 FOR UPDATE');
        $s->execute(['id'=>$userId]);
        if ((int)$s->fetchColumn()!==(int)$row['id']) { throw new EnrichmentEligibilityException('A newer submission supersedes this review record.'); }
    }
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

    private static function turnaroundMinutes(PDO $pdo, int $verificationId): ?int
    {
        $stmt = $pdo->prepare('SELECT created_at FROM face_verification_logs WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $verificationId]);
        $created = $stmt->fetchColumn();
        if (!$created) {
            return null;
        }
        $t0 = strtotime((string) $created);
        if ($t0 === false) {
            return null;
        }

        return (int) max(0, (int) floor((time() - $t0) / 60));
    }

    public static function approve(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $admin = oroconnect_require_admin();

        $body = self::readJsonBody();
        $id = (int) ($body['verification_id'] ?? 0);
        $notes = trim((string) ($body['review_notes'] ?? ''));

        if ($id < 1) {
            jsonResponse(false, 'verification_id is required.', [], 400);
        }

        try {
            $pdo = getDatabase();
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT id, user_id, verification_status, created_at
                        , masterlist_match_status, matched_resident_id
                 FROM face_verification_logs
                 WHERE id = :id
                 FOR UPDATE"
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $pdo->rollBack();
                jsonResponse(false, 'Verification record not found.', [], 404);
            }

            $prevSt = (string) ($row['verification_status'] ?? '');
            if (!in_array($prevSt, ['pending', 'under_review', 'failed'], true)) {
                $pdo->rollBack();
                jsonResponse(false, 'This record is not eligible for manual approval.', [], 409);
            }

            $turnaround = self::turnaroundMinutes($pdo, $id);
            self::lockReviewEligibility($pdo,$row,(int)$admin['id']);
            $userId = isset($row['user_id']) ? (int) $row['user_id'] : 0;
            $matchStatus = strtolower(trim((string) ($row['masterlist_match_status'] ?? '')));
            $matchedResidentId = null;

            if ($matchStatus === 'possible_match') {
                $candidateId = (int) ($row['matched_resident_id'] ?? 0);
                if ($candidateId < 1 || $userId < 1) {
                    $pdo->rollBack();
                    jsonResponse(false, 'This possible match has no valid pending resident link.', [], 409);
                }

                try {
                    VerificationService::linkMasterlistResident($pdo, $userId, $candidateId);
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    jsonResponse(false,'Could not link the registration safely. Please try again.',[],503);
                } catch (RuntimeException $e) {
                    $pdo->rollBack();
                    jsonResponse(false, $e->getMessage(), [], 409);
                }
                $matchedResidentId = $candidateId;

                // DB-RECOVERY-13D.2: fill eligible blank official fields from
                // the immutable registration snapshot inside this transaction.
                // Older records without a snapshot simply skip enrichment.
                $approvalSnapshot = RegistrationSubmissionService::getForVerificationLog($pdo, $id);
            } elseif ($matchStatus === '' || $matchStatus === 'no_match') {
                if ($userId < 1) {
                    $pdo->rollBack();
                    jsonResponse(false, 'This verification has no valid account owner.', [], 409);
                }

                $ownedResidentStmt = $pdo->prepare(
                    'SELECT id, user_id FROM residents WHERE user_id = :user_id LIMIT 1 FOR UPDATE'
                );
                $ownedResidentStmt->execute([':user_id' => $userId]);
                $ownedResident = $ownedResidentStmt->fetch(PDO::FETCH_ASSOC);
                if (!$ownedResident || (int) $ownedResident['user_id'] !== $userId) {
                    $pdo->rollBack();
                    jsonResponse(false, 'This registration has no resident record to approve.', [], 409);
                }
                $matchedResidentId = (int) $ownedResident['id'];
            } elseif ($matchStatus === 'already_linked') {
                $pdo->rollBack();
                jsonResponse(false, 'This registration matches an existing account and cannot be transferred automatically.', [], 409);
            } elseif (in_array($matchStatus, ['ambiguous_match', 'conflicting_identity'], true)) {
                $pdo->rollBack();
                jsonResponse(false, 'This registration requires masterlist identity resolution before approval.', [], 409);
            } else {
                $pdo->rollBack();
                jsonResponse(false, 'This registration has an unresolved masterlist review state.', [], 409);
            }

            $upd = $pdo->prepare(
                "UPDATE face_verification_logs
                 SET verification_status = 'manually_approved',
                     review_notes = :notes,
                     reviewed_by = :admin_id,
                     reviewed_at = CURRENT_TIMESTAMP,
                     approval_turnaround_minutes = :mins,
                     failure_reason = NULL
                 WHERE id = :id
                 LIMIT 1"
            );
            $upd->execute([
                ':notes' => $notes !== '' ? $notes : null,
                ':admin_id' => $admin['id'],
                ':mins' => $turnaround,
                ':id' => $id,
            ]);

            VerificationService::logReviewAuditStrict(
                $pdo,
                $id,
                (int) $admin['id'],
                'approved',
                $prevSt,
                'manually_approved',
                $notes !== '' ? $notes : null
            );

            if ($matchStatus === 'possible_match') {
                VerificationService::logReviewAuditStrict(
                    $pdo,
                    $id,
                    (int) $admin['id'],
                    'resident_masterlist_linked',
                    'unlinked',
                    'linked',
                    'resident_id=' . (string) $matchedResidentId . '; user_id=' . (string) $userId
                );
            }

            if ($userId > 0) {
                VerificationService::syncUserVerificationStatus(
                    $pdo,
                    $userId,
                    'verified',
                    $notes !== '' ? $notes : 'Manually approved by barangay staff.'
                );
                if ($matchStatus==='possible_match' && is_array($approvalSnapshot??null)) {
                    ResidentEnrichmentService::enrichFromSnapshot($pdo,$matchedResidentId,$approvalSnapshot,[
                        'user_id'=>$userId,'verification_log_id'=>$id,'admin_id'=>(int)$admin['id'],
                        'approval_method'=>'manual','mode'=>'apply',
                    ]);
                }
                VerificationService::logTimelineEventStrict(
                    $pdo,
                    $userId,
                    $id,
                    'verification_approved',
                    'Verification approved',
                    $notes !== '' ? $notes : 'Your identity verification was approved by staff review.'
                );
                if ($matchStatus === 'possible_match') {
                    VerificationService::logTimelineEventStrict(
                        $pdo,
                        $userId,
                        $id,
                        'resident_masterlist_linked',
                        'Masterlist record linked',
                        'Your registration was associated with an existing barangay masterlist record after staff verification.'
                    );
                }
            }
            VerificationService::auditLogStrict($pdo,'verification_review_approved', (int) $admin['id'], $userId > 0 ? $userId : null, [
                'verification_id' => $id,
                'previous_status' => $prevSt,
                'next_status' => 'manually_approved',
                'turnaround_minutes' => $turnaround,
            ]);

            if ($matchStatus==='possible_match') {
                VerificationService::auditLogStrict($pdo,'resident_masterlist_linked',(int)$admin['id'],$userId,[
                    'verification_id'=>$id,'resident_id'=>$matchedResidentId,
                ]);
            }
            $pdo->commit();

            if ($userId > 0) {
                VerificationService::notifyVerificationOutcome($pdo, $userId, true);
            }

            jsonResponse(true, 'Verification manually approved.', [
                'verification_id' => $id,
                'verification_status' => 'manually_approved',
                'approval_turnaround_minutes' => $turnaround,
            ]);
        } catch (EnrichmentEligibilityException $e) {
            if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
            jsonResponse(false,$e->getMessage(),[],409);
        } catch (\Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[Face review approve] ' . 'Operation failed.');
            jsonResponse(false, 'Could not approve verification.', [], 500);
        }
    }

    public static function reject(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $admin = oroconnect_require_admin();

        $body = self::readJsonBody();
        $id = (int) ($body['verification_id'] ?? 0);
        $notes = trim((string) ($body['review_notes'] ?? ''));

        if ($id < 1) {
            jsonResponse(false, 'verification_id is required.', [], 400);
        }
        if ($notes === '') {
            jsonResponse(false, 'review_notes is required for rejection.', [], 400);
        }

        try {
            $pdo = getDatabase();
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT id, user_id, verification_status, masterlist_match_status
                 FROM face_verification_logs
                 WHERE id = :id
                 FOR UPDATE"
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $pdo->rollBack();
                jsonResponse(false, 'Verification record not found.', [], 404);
            }

            $prevSt = (string) ($row['verification_status'] ?? '');
            if (!in_array($prevSt, ['pending', 'under_review', 'failed'], true)) {
                $pdo->rollBack();
                jsonResponse(false, 'This record is not eligible for manual rejection.', [], 409);
            }

            if (in_array($row['masterlist_match_status'] ?? null, ['ambiguous_match', 'already_linked', 'conflicting_identity'], true)) {
                $pdo->rollBack();
                jsonResponse(false, 'Review current registration candidates and record an identity resolution before rejecting this registration.', [], 409);
            }

            $turnaround = self::turnaroundMinutes($pdo, $id);
            self::lockReviewEligibility($pdo,$row,(int)$admin['id']);
            $userId = isset($row['user_id']) ? (int) $row['user_id'] : 0;

            $upd = $pdo->prepare(
                "UPDATE face_verification_logs
                 SET verification_status = 'manually_rejected',
                     review_notes = :notes,
                     reviewed_by = :admin_id,
                     reviewed_at = CURRENT_TIMESTAMP,
                     approval_turnaround_minutes = :mins
                 WHERE id = :id
                 LIMIT 1"
            );
            $upd->execute([
                ':notes' => $notes,
                ':admin_id' => $admin['id'],
                ':mins' => $turnaround,
                ':id' => $id,
            ]);

            VerificationService::logReviewAuditStrict(
                $pdo,
                $id,
                (int) $admin['id'],
                'rejected',
                $prevSt,
                'manually_rejected',
                $notes
            );

            if ($userId > 0) {
                VerificationService::syncUserVerificationStatus($pdo, $userId, 'rejected', $notes);
                VerificationService::logTimelineEventStrict(
                    $pdo,
                    $userId,
                    $id,
                    'verification_rejected',
                    'Verification rejected',
                    $notes
                );
            }
            VerificationService::auditLogStrict($pdo,'verification_review_rejected', (int) $admin['id'], $userId > 0 ? $userId : null, [
                'verification_id' => $id,
                'previous_status' => $prevSt,
                'next_status' => 'manually_rejected',
                'turnaround_minutes' => $turnaround,
                'notes' => $notes,
            ]);

            $pdo->commit();

            if ($userId > 0) {
                VerificationService::notifyVerificationOutcome($pdo, $userId, false);
            }

            jsonResponse(true, 'Verification manually rejected.', [
                'verification_id' => $id,
                'verification_status' => 'manually_rejected',
                'approval_turnaround_minutes' => $turnaround,
            ]);
        } catch (\Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof EnrichmentEligibilityException) { jsonResponse(false,$e->getMessage(),[],409); }
            error_log('[Face review reject] ' . 'Operation failed.');
            jsonResponse(false, 'Could not reject verification.', [], 500);
        }
    }

    /**
     * Operational step: move a queued item into active review.
     */
    public static function begin(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $admin = oroconnect_require_admin();

        $body = self::readJsonBody();
        $id = (int) ($body['verification_id'] ?? 0);
        if ($id < 1) {
            jsonResponse(false, 'verification_id is required.', [], 400);
        }

        try {
            $pdo = getDatabase();
            $pdo->beginTransaction();

            $sel = $pdo->prepare(
                "SELECT id, user_id, verification_status FROM face_verification_logs WHERE id = :id FOR UPDATE"
            );
            $sel->execute([':id' => $id]);
            $row = $sel->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $pdo->rollBack();
                jsonResponse(false, 'Verification record not found.', [], 404);
            }

            $prevSt = (string) ($row['verification_status'] ?? '');
            if ($prevSt !== 'pending') {
                $pdo->rollBack();
                jsonResponse(false, 'Only pending records can be moved to under review.', [], 409);
            }
            self::lockReviewEligibility($pdo,$row,(int)$admin['id']);

            $stmt = $pdo->prepare(
                "UPDATE face_verification_logs
                 SET verification_status = 'under_review'
                 WHERE id = :id AND verification_status = 'pending'
                 LIMIT 1"
            );
            $stmt->execute([':id' => $id]);

            $userId = isset($row['user_id']) ? (int) $row['user_id'] : 0;

            VerificationService::logReviewAuditStrict(
                $pdo,
                $id,
                (int) $admin['id'],
                'review_started',
                $prevSt,
                'under_review',
                null
            );

            if ($userId > 0) {
                VerificationService::logTimelineEventStrict(
                    $pdo,
                    $userId,
                    $id,
                    'manual_review_started',
                    'Manual review started',
                    'A barangay staff member is reviewing your verification submission.'
                );
            }
            VerificationService::auditLogStrict($pdo,'verification_review_started', (int) $admin['id'], $userId > 0 ? $userId : null, [
                'verification_id' => $id,
                'previous_status' => $prevSt,
                'next_status' => 'under_review',
            ]);

            $pdo->commit();

            jsonResponse(true, 'Verification marked as under review.', [
                'verification_id' => $id,
                'verification_status' => 'under_review',
            ]);
        } catch (\Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof EnrichmentEligibilityException) { jsonResponse(false,$e->getMessage(),[],409); }
            error_log('[Face review begin] ' . 'Operation failed.');
            jsonResponse(false, 'Could not update verification status.', [], 500);
        }
    }
}

<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationTransaction.php';

require_once __DIR__.'/ResidentMatchingService.php';

final class RegistrationResolutionException extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus = 409) { parent::__construct($message); }
}

/**
 * Conservative disposition of unresolved registration identities. Identical
 * names and applicant-supplied evidence cannot authorize choosing a namesake.
 * This service never links, reclassifies, enriches or approves an identity.
 * No configuration, notification providers or external resources are loaded.
 */
final class RegistrationResolutionService
{
    private const ACTIONS = ['retain_under_review', 'reject_registration'];
    private const UNRESOLVED = ['ambiguous_match', 'already_linked', 'conflicting_identity'];

    public static function validate(array $input): array
    {
        if (!in_array($input['action'] ?? null, self::ACTIONS, true)
            || array_diff(array_keys($input), ['action', 'reason', 'revision']) !== []) {
            throw new RegistrationResolutionException('Choose keep under review or reject registration. Candidate linking is not permitted.', 422);
        }
        $reason = $input['reason'] ?? null;
        if (!is_string($reason) || preg_match('//u', $reason) !== 1
            || preg_match('/[^\p{Z}\p{C}\s]/u', $reason) !== 1 || mb_strlen($reason, 'UTF-8') > 2000) {
            throw new RegistrationResolutionException('A resolution reason of 1 to 2000 characters is required.', 422);
        }
        if (!is_string($input['revision'] ?? null) || preg_match('/\A[a-f0-9]{64}\z/D', $input['revision']) !== 1) {
            throw new RegistrationResolutionException('Reload the current candidate review before resolving this registration.', 422);
        }
        return ['action'=>$input['action'], 'reason'=>trim($reason), 'revision'=>$input['revision']];
    }

    public static function inspect(PDO $pdo, int $adminId, int $logId): array
    {
        return self::review($pdo, $adminId, $logId, null);
    }

    public static function resolve(PDO $pdo, int $adminId, int $logId, array $input): array
    {
        return self::review($pdo, $adminId, $logId, self::validate($input));
    }

    private static function query(PDO $pdo, string $sql, array $params = []): PDOStatement
    {
        $stmt = $pdo->prepare($sql);
        if (!$stmt || !$stmt->execute($params)) throw new RuntimeException('Registration review persistence failed.');
        return $stmt;
    }

    private static function review(PDO $pdo, int $adminId, int $logId, ?array $decision): array
    {return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?RegistrationTransaction::guard($pdo,fn()=>self::reviewBody($pdo,$adminId,$logId,$decision)):self::reviewBody($pdo,$adminId,$logId,$decision);}
    private static function reviewBody(PDO $pdo,int $adminId,int $logId,?array $decision):array
    {
        if ($adminId < 1) throw new RegistrationResolutionException('Administrator authorization is required.', 403);
        if ($logId < 1) throw new RegistrationResolutionException('A verification ID is required.', 422);
        if ($pdo->inTransaction()) throw new LogicException('Registration resolution owns its transaction.');
        try {
            if (!$pdo->beginTransaction()) throw new RuntimeException('Could not start registration review.');
            $actor = self::query($pdo, 'SELECT role,verification_status FROM users WHERE id=:id FOR UPDATE', ['id'=>$adminId])->fetch(PDO::FETCH_ASSOC);
            if (!$actor || $actor['role'] !== 'admin' || $actor['verification_status'] === 'suspended') {
                throw new RegistrationResolutionException('Active administrator authorization is required.', 403);
            }
            $log = self::query($pdo,
                'SELECT id,user_id,verification_status,masterlist_match_status,matched_resident_id
                 FROM face_verification_logs WHERE id=:id FOR UPDATE', ['id'=>$logId])->fetch(PDO::FETCH_ASSOC);
            if (!$log) throw new RegistrationResolutionException('Verification record not found.', 404);
            if (!in_array($log['verification_status'], ['pending','under_review','failed'], true)
                || !in_array($log['masterlist_match_status'], self::UNRESOLVED, true)) {
                throw new RegistrationResolutionException('This record is no longer an unresolved registration review.');
            }
            $userId = (int)$log['user_id'];
            $claimant = self::query($pdo, 'SELECT role,verification_status FROM users WHERE id=:id FOR UPDATE', ['id'=>$userId])->fetch(PDO::FETCH_ASSOC);
            if (!$claimant || $claimant['role'] !== 'resident' || !in_array($claimant['verification_status'], ['pending','unverified'], true)) {
                throw new RegistrationResolutionException('The claimant is no longer eligible for pending registration review.');
            }
            $latest = self::query($pdo, 'SELECT id FROM face_verification_logs WHERE user_id=:id ORDER BY id DESC LIMIT 1 FOR UPDATE', ['id'=>$userId])->fetchColumn();
            if ((int)$latest !== $logId) throw new RegistrationResolutionException('A newer submission supersedes this review.');
            $snapshot = self::query($pdo,
                'SELECT id,user_id,verification_log_id,first_name,middle_name,last_name,suffix
                 FROM registration_submissions WHERE verification_log_id=:id FOR UPDATE', ['id'=>$logId])->fetch(PDO::FETCH_ASSOC);
            if (!$snapshot || (int)$snapshot['user_id'] !== $userId || (int)$snapshot['verification_log_id'] !== $logId
                || ResidentMatchingService::comparisonNames($snapshot) === null) {
                throw new RegistrationResolutionException('A valid account-bound registration snapshot is required for this review.');
            }
            // Fail closed rather than changing verification on any existing resident identity.
            $owned = self::query($pdo, 'SELECT id FROM residents WHERE user_id=:id FOR UPDATE', ['id'=>$userId])->fetchColumn();
            if ($owned !== false) throw new RegistrationResolutionException('This account already owns a resident identity. Separate identity review is required.');
            // Same current official-row locking scope as registration classification.
            // No matching/import lock authority is used to grant an account link.
            $rows = self::query($pdo,
                "SELECT id,user_id,first_name,middle_name,last_name,suffix,record_source,masterlist_status
                 FROM residents WHERE first_name IS NOT NULL AND last_name IS NOT NULL
                   AND record_source IN ('admin_entry','existing_system') ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);
            $candidates = [];
            $submittedNames = ResidentMatchingService::comparisonNames($snapshot);
            foreach ($rows as $row) {
                $candidateNames = ResidentMatchingService::comparisonNames($row);
                if ($candidateNames === null || array_slice($candidateNames, 0, 2) !== array_slice($submittedNames, 0, 2)) continue;
                $candidates[] = [
                    'id'=>(int)$row['id'], 'first_name'=>$row['first_name'], 'middle_name'=>$row['middle_name'],
                    'last_name'=>$row['last_name'], 'suffix'=>$row['suffix'],
                    'record_source'=>$row['record_source'], 'masterlist_status'=>$row['masterlist_status'],
                    'linked'=>$row['user_id'] !== null,
                    'eligible'=>ResidentMatchingService::sameComparisonIdentity($snapshot, $row) && ResidentMatchingService::isEligibleOfficialRecord($row) && $row['user_id'] === null,
                ];
            }
            $classification = ResidentMatchingService::classifyCandidates($snapshot, $rows)['classification'];
            $auditRevision = self::query($pdo, 'SELECT COALESCE(MAX(id),0) FROM verification_review_logs WHERE verification_log_id=:id', ['id'=>$logId])->fetchColumn();
            // Include raw current rows (including owners) internally, never expose owner IDs.
            // The monotonic audit revision also rejects repeated retain-under-review submissions.
            $revision = hash('sha256', json_encode([$log,$claimant,$snapshot,$rows,(string)$auditRevision], JSON_THROW_ON_ERROR));
            $context = ['verification_id'=>$logId, 'stored_classification'=>$log['masterlist_match_status'],
                'current_classification'=>$classification, 'candidates'=>$candidates, 'revision'=>$revision];
            if ($decision !== null) {
                if (!hash_equals($revision, $decision['revision'])) throw new RegistrationResolutionException('This review changed. Reload the candidates and review again.');
                $reject = $decision['action'] === 'reject_registration';
                $status = $reject ? 'manually_rejected' : 'under_review';
                $turnaround = $reject ? ',approval_turnaround_minutes=GREATEST(0,TIMESTAMPDIFF(MINUTE,created_at,NOW()))' : '';
                self::query($pdo,
                    'UPDATE face_verification_logs SET verification_status=:status,review_notes=:reason,
                     reviewed_by=:admin,reviewed_at=NOW()'.$turnaround.' WHERE id=:id',
                    ['status'=>$status,'reason'=>$decision['reason'],'admin'=>$adminId,'id'=>$logId]);
                if ($reject) self::query($pdo,
                    "UPDATE users SET verification_status='rejected',verification_updated_at=NOW(),verification_notes=:reason WHERE id=:id",
                    ['reason'=>$decision['reason'],'id'=>$userId]);
                self::query($pdo,
                    'INSERT INTO verification_review_logs (verification_log_id,admin_id,action,previous_status,new_status,notes)
                     VALUES (:id,:admin,:action,:previous,:status,:reason)',
                    ['id'=>$logId,'admin'=>$adminId,'action'=>$decision['action'],'previous'=>$log['verification_status'],'status'=>$status,'reason'=>$decision['reason']]);
                self::query($pdo,
                    'INSERT INTO verification_timelines (user_id,verification_log_id,event_type,event_title,event_description)
                     VALUES (:user,:id,:action,:title,:reason)',
                    ['user'=>$userId,'id'=>$logId,'action'=>$decision['action'],
                        'title'=>$reject ? 'Registration rejected after identity review' : 'Registration remains under identity review','reason'=>$decision['reason']]);
                self::query($pdo,
                    'INSERT INTO admin_action_audit_logs (action_type,actor_user_id,target_user_id,metadata_json)
                     VALUES (:action,:admin,:user,:metadata)',
                    ['action'=>'registration_identity_resolution','admin'=>$adminId,'user'=>$userId,
                        'metadata'=>json_encode($context + ['action'=>$decision['action'],'reason'=>$decision['reason'],'new_status'=>$status], JSON_THROW_ON_ERROR)]);
                $context = ['verification_id'=>$logId, 'verification_status'=>$status];
            }
            if (!$pdo->commit()) throw new RuntimeException('Could not commit registration review.');
            return $context;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}

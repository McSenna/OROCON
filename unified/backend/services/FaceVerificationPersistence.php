<?php
declare(strict_types=1);
require_once __DIR__ . '/VerificationService.php';
require_once __DIR__ . '/IdentityUploadException.php';
final class FaceVerificationPersistence
{
    public static function revision(PDO $pdo,int $user): array {
        $s=$pdo->prepare('SELECT id,verification_status FROM face_verification_logs WHERE user_id=? ORDER BY id DESC LIMIT 1');
        if (!$s->execute([$user])) { throw new RuntimeException('Submission state unavailable.'); }
        return $s->fetch(PDO::FETCH_ASSOC)?:['id'=>0,'verification_status'=>''];
    }
    public static function save(PDO $pdo,int $user,array $expected,string $expectedUserStatus,?string $path,bool $liveness,bool $detected,int $confidence,string $status,string $notes,?string $reason): int {
        if ($pdo->inTransaction()) { throw new IdentityUploadException('Submission transaction unavailable.',503,false); }
        try {
            if (!$pdo->beginTransaction()) { throw new RuntimeException('Submission transaction unavailable.'); }
        } catch (Throwable $e) { throw new IdentityUploadException('Submission transaction unavailable.',503); }
        $commitAttempted=false;
        try {
            $s=$pdo->prepare('SELECT role,verification_status FROM users WHERE id=? FOR UPDATE');
            if (!$s->execute([$user])) { throw new RuntimeException('Account state unavailable.'); }
            $actor=$s->fetch(PDO::FETCH_ASSOC);
            if (!$actor || $actor['role']!=='resident' || $actor['verification_status']!==$expectedUserStatus || $actor['verification_status']==='suspended') { throw new IdentityUploadException('Account state changed. Refresh and retry.',409); }
            $s=$pdo->prepare('SELECT id,verification_status FROM face_verification_logs WHERE user_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE');
            if (!$s->execute([$user])) { throw new RuntimeException('Submission state unavailable.'); }
            $latest=$s->fetch(PDO::FETCH_ASSOC)?:['id'=>0,'verification_status'=>''];
            if ((int)$latest['id']!==(int)$expected['id'] || $latest['verification_status']!==$expected['verification_status']
                || VerificationService::findActiveSubmission($pdo,$user)!==null) { throw new IdentityUploadException('Verification state changed or is already under review. Refresh before retrying.',409); }
            $risk=VerificationService::computeRiskLevel($pdo,$confidence,$liveness,$reason,$user);
            $s=$pdo->prepare('INSERT INTO face_verification_logs (user_id,selfie_path,liveness_passed,face_detected,match_confidence,verification_status,verification_notes,failure_reason,risk_level) VALUES (?,?,?,?,?,?,?,?,?)');
            if (!$s->execute([$user,$path,$liveness?1:0,$detected?1:0,max(0,min(100,$confidence)),$status,$notes,$reason,$risk])) { throw new RuntimeException('Submission insert failed.'); }
            $id=(int)$pdo->lastInsertId(); if ($id<1) { throw new RuntimeException('Submission insert failed.'); }
            $userStatus=VerificationService::userStatusForLogOutcome($status);
            if ($userStatus!==null) { VerificationService::syncUserVerificationStatus($pdo,$user,$userStatus,$notes); }
            if ($path!==null) { VerificationService::logTimelineEventStrict($pdo,$user,$id,'selfie_uploaded','Selfie uploaded','Identity selfie submitted for manual review.'); }
            if ($liveness) { VerificationService::logTimelineEventStrict($pdo,$user,$id,'liveness_completed','Capture steps completed','User-completed capture steps; no biometric liveness validation.'); }
            VerificationService::logTimelineEventStrict($pdo,$user,$id,'verification_submitted','Verification submitted',$notes);
            if ($status==='pending') { VerificationService::logTimelineEventStrict($pdo,$user,$id,'queued_for_review','Queued for staff review','Awaiting barangay staff review.'); }
            elseif ($status==='failed') { VerificationService::logTimelineEventStrict($pdo,$user,$id,'verification_failed','Verification attempt failed',$notes); }
            $commitAttempted=true;
            if (!$pdo->commit()) { throw new RuntimeException('Submission commit not confirmed.'); }
            return $id;
        } catch (Throwable $e) {
            $safe=!$commitAttempted && !$pdo->inTransaction();
            if ($pdo->inTransaction()) { try { $safe=$pdo->rollBack()===true; } catch (Throwable $ignored) { error_log('[face] Rollback confirmation unavailable.'); } }
            throw new IdentityUploadException($e instanceof IdentityUploadException?$e->getMessage():'Could not save verification. Please retry later.',
                $e instanceof IdentityUploadException?$e->httpStatus:503,$safe);
        }
    }
}

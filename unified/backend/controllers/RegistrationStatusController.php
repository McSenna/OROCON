<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/session.php';
require_once __DIR__ . '/../services/VerificationService.php';

final class RegistrationStatusController
{
    public static function status(): void
    {
        if (($_SERVER['REQUEST_METHOD']??'')!=='GET') { jsonResponse(false,'Method not allowed.',[],405); }
        header('Cache-Control: no-store');
        oroconnect_session_start();
        $id=(int)($_SESSION['registration_status_user_id']??0);
        $issued=(int)($_SESSION['registration_status_issued_at']??0);
        if ($id<1 || $issued<1 || $issued>time() || time()-$issued>=1800) {
            unset($_SESSION['registration_status_user_id'],$_SESSION['registration_status_issued_at']);
            jsonResponse(false,'Sign in again to view your registration status.',[],401);
        }
        // This route has no client-selected account scope, even for the owner.
        if (array_intersect(['user_id','id','email'],array_keys($_GET))!==[]) {
            jsonResponse(false,'Registration status is available only for the signed-in applicant.',[],403);
        }
        try {
            $pdo=getDatabase();
            if (!CredentialVersion::current($pdo,$id,$_SESSION['auth_version']??null)) {
                oroconnect_session_destroy();jsonResponse(false,'Sign in again to view registration status.',[],401);
            }
            $s=$pdo->prepare('SELECT role,verification_status,verification_updated_at FROM users WHERE id=:id');
            $s->execute(['id'=>$id]); $user=$s->fetch(PDO::FETCH_ASSOC);
            if (!$user || $user['role']!=='resident') { oroconnect_session_destroy(); jsonResponse(false,'Sign in again to view registration status.',[],401); }
            $status=(string)$user['verification_status'];
            $nameOnlyApproval = $status === 'verified'
                && VerificationService::hasNameOnlyApproval($pdo, $id);
            $message=match($status) {
                'pending'=>'Your registration is waiting for administrator review. No further action is required right now.',
                'rejected'=>'Your registration was not approved. Contact the barangay office to learn what needs correction before trying again.',
                'suspended'=>'Your account is suspended. Contact the barangay office for review.',
                'verified'=>$nameOnlyApproval
                    ? 'Your account was approved through an exact official masterlist name match. This does not verify your identity; documents and appointments require additional identity verification.'
                    : 'Your registration is approved. Sign in again to continue to resident services.',
                default=>'Your registration needs administrator assistance. Contact the barangay office for the next step.',
            };
            $next=$status==='verified'?'fresh_login':'none';
            $q=$pdo->prepare('SELECT i.workflow_state,a.state AS kyc_state FROM registration_intakes i LEFT JOIN registration_kyc_attempts a ON a.intake_id=i.id AND a.revision=i.current_revision WHERE i.user_id=?');$q->execute([$id]);$intake=$q->fetch(PDO::FETCH_ASSOC);
            if($status==='pending'&&$intake){
                $review=in_array($intake['kyc_state'],['manual_review_required','manual_review_pending','expired','cancelled','assessment_complete'],true)
                    ||$intake['workflow_state']==='admin_review';
                $next=in_array($intake['workflow_state'],['correction_requested','draft','needs_input'],true)?'resume_corrections':($review?'manual_review':'continue_kyc');
                $message=$review?'Verification is pending authorized review. Do not start another attempt.':'Complete or reconcile your pending facial verification. A fresh applicant login is required; no resident access is granted yet.';
            }
            jsonResponse(true,'Registration status loaded.',[
                'registration_status'=>$status,'message'=>$message,'updated_at'=>$user['verification_updated_at'],
                'identity_assurance'=>$nameOnlyApproval ? 'name_only' : null,
                'can_resubmit'=>$next==='resume_corrections','requires_fresh_login'=>$status==='verified',
                'next_action'=>$next,
            ]);
        } catch (Throwable $e) {
            error_log('[Registration status] Could not read applicant state.');
            jsonResponse(false,'Could not refresh registration status. Please try again.',[],503);
        }
    }
}

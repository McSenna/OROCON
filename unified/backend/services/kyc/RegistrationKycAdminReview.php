<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycPdoStore.php';
require_once __DIR__.'/RegistrationKycPdoBoundary.php';
require_once __DIR__.'/../VerificationService.php';

/** Scoped staff fallback over the SAME attempt/audit store. No approve method,
 * provider-session credential, score, face image or raw evidence download.
 */
final class RegistrationKycAdminReview
{
    public function __construct(private readonly PDO $db,private readonly RegistrationKycPdoStore $store,
        private readonly RegistrationKycReviewBoundary $boundary,private readonly RegistrationKycService $service,
        private readonly int $actor){}
    public function detail(string $intake):array
    {
        RegistrationIntakePersistenceData::hex($intake,32);
        return $this->store->transaction(function()use($intake):array{
            $this->boundary->requireReviewer($this->actor);
            $q=$this->db->prepare('SELECT user_id FROM registration_intakes WHERE public_id=? AND user_id IS NOT NULL');$q->execute([$intake]);$owner=$q->fetchColumn();
            if($owner===false)throw new RegistrationKycException('KYC_INTAKE_NOT_FOUND',404);
            $context=$this->boundary->reviewPendingIntake((int)$owner,$intake);
            if(($context['registration_status']??null)!=='pending'||!in_array($context['workflow_state']??null,['awaiting_biometrics','admin_review'],true))throw new RegistrationKycException('KYC_PENDING_INTAKE_REQUIRED',409);
            $r=$this->store->findForIntake($intake);
            if(!$r)return ['state'=>'not_started','manual_review'=>null,'approval_available'=>false,'biometric_images_disclosed'=>false,'scores_disclosed'=>false];
            $this->boundary->reviewPendingIntake($r['user_id'],$intake);
            $reason=$r['manual_reason']??null;
            if(!is_string($reason)||!preg_match('/^KYC_[A-Z0-9_]{1,96}$/D',$reason))$reason=null;
            VerificationService::auditLogStrict($this->db,'registration_kyc_review_viewed',$this->actor,$r['user_id'],['intake_id'=>$intake,'attempt_id'=>$r['attempt_id']]);
            return ['attempt_id'=>$r['attempt_id'],'attempt_version'=>$r['version'],'state'=>$r['state'],
                'expires_at'=>$r['expires_at'],'reason_code'=>$reason,'manual_review'=>$r['review'],
                'history'=>array_map(static fn($e)=>['event_code'=>$e['type'],'recorded_at'=>$e['recorded_at']],$r['events']),
                'approval_available'=>false,'biometric_images_disclosed'=>false,'scores_disclosed'=>false];
        });
    }
    public function record(array $request):array
    {return $this->service->recordManualReview($this->actor,$request);}
}

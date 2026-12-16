<?php
declare(strict_types=1);
require_once __DIR__.'/AutomaticApproval.php';

/** Trusted factory adapter for the EXISTING RegistrationKycHttp dispatcher.
 * No new route or bypass. The factory supplies this as c['assessment']; principal,
 * CSRF, ownership and provider guards remain in the existing dispatcher/service.
 * The approval's auth_version bump retires the pending-only capability. Return
 * the committed result in this response; do not broaden that capability afterward.
 */
final class ApprovalAssessmentAdapter
{
    public function __construct(private readonly Closure $startWork,private readonly Closure $assessWork,
        private readonly Closure $cancelWork,private readonly Closure $approvalWork,
        private readonly string $intakeId){}
    public static function compose(RegistrationKycAssessment $assessment,IntakeAutomaticApproval $approval,string $intake):self
    {
        return new self(fn($u,$a)=>$assessment->start($u,$a),fn($u,$a)=>$assessment->assess($u,$a),
            fn($u,$a)=>$assessment->cancel($u,$a),fn($u,$a)=>$approval->reconcile($u,$intake,$a),$intake);
    }
    public function start(int $user,string $attempt):array{return ($this->startWork)($user,$attempt);}
    public function cancel(int $user,string $attempt):array{return ($this->cancelWork)($user,$attempt);}
    public function assess(int $user,string $attempt):array
    {
        $view=($this->assessWork)($user,$attempt);
        if(($view['attempt_id']??null)!==$attempt||($view['intake_id']??null)!==$this->intakeId
            ||($view['registration_status']??null)!=='pending'||($view['automatic_activation']??null)!==false)
            throw new RegistrationKycException('KYC_APPROVAL_BINDING_INVALID',503);
        $r=($this->approvalWork)($user,$attempt);
        if(($r['automatic_activation']??null)!==true)return $view;
        $synthetic=($view['synthetic_only']??null)===true;
        if(($r['registration_status']??null)!=='verified'||($r['intake_id']??null)!==$this->intakeId
            ||($r['attempt_id']??null)!==$attempt||($r['revision']??null)!==($view['revision']??null)
            ||($r['requires_fresh_login']??null)!==true||($r['mode']??null)!==($synthetic?'synthetic':'genuine')
            ||($r['genuine_identity_verified']??null)!==!$synthetic
            ||($view['biometric_verified']??null)!==!$synthetic
            ||(!$synthetic&&($view['state']??null)!=='assessment_complete'))
            throw new RegistrationKycException('KYC_APPROVAL_BINDING_INVALID',503);
        unset($r['replayed']); // Hash the canonical immutable stored receipt, not replay metadata.
        $view['registration_status']='verified';$view['automatic_activation']=true;
        $view['approval_mode']=$synthetic?'synthetic':'genuine';$view['requires_fresh_login']=true;
        $view['approval_receipt_sha256']=hash('sha256',RegistrationIntakePersistenceData::json($r));
        return $view;
    }
}

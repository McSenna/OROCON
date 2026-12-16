<?php
declare(strict_types=1);
require_once __DIR__.'/../kyc/RegistrationKycService.php';

/** Concrete owner resolver shared by the private capture writer and reader.
 * Reuses the current KYC store transaction (PDO in deployed composition); no
 * second database, caller-supplied owner, or unscoped evidence lookup.
 * Only the reserved inference capture is accessible here. This is not an admin
 * evidence viewer or retention/deletion authorization.
 */
final class LocalCaptureOwnership
{
    public function __construct(private readonly RegistrationKycStore $store,
        private readonly RegistrationKycBoundary $boundary,private readonly int $principal,
        private readonly bool $syntheticOnly=true){}
    private function admit():void
    {
        if($this->principal<1)throw new RegistrationKycException('LOCAL_CAPTURE_OWNERSHIP',403);
        if($this->syntheticOnly){$this->boundary->assertSyntheticDevelopment();return;}
        if(!$this->boundary instanceof RegistrationKycLocalAdvisoryBoundary)
            throw new RegistrationKycException('LOCAL_PROCESSING_AUTHORITY_REQUIRED',503);
        $this->boundary->assertLocalProcessingAuthorized();
    }
    public function __invoke(int $user,string $attempt,string $evidence):array
    {
        $this->admit();
        if($user!==$this->principal)throw new RegistrationKycException('LOCAL_CAPTURE_OWNERSHIP',403);
        foreach([$attempt,$evidence]as $id)RegistrationIntakePersistenceData::hex($id,32);
        return $this->store->transaction(function()use($user,$attempt,$evidence):array{
            $this->admit();$r=$this->store->find($attempt);
            if(!$r||$r['user_id']!==$user||$r['state']!=='provider_creating'
                ||$this->boundary->now()>=$r['expires_at'])throw new RegistrationKycException('LOCAL_CAPTURE_UNAVAILABLE',403);
            $c=$r['context'];$current=$this->boundary->ownedPendingIntake($user,$c['intake_id']);
            if($current!==$c||($c['synthetic_only']??null)!==$this->syntheticOnly
                ||($c['registration_status']??null)!=='pending'||($c['workflow_state']??null)!=='awaiting_biometrics')
                throw new RegistrationKycException('LOCAL_CAPTURE_CONTEXT_CHANGED',403);
            foreach(RegistrationKycService::PURPOSES as $purpose){
                $notice=$this->boundary->notice($purpose);$ack=$r['consents'][$purpose]??[];
                if(($ack['affirmative_action']??null)!==true||($ack['notice_version']??null)!==($notice['version']??null)
                    ||($ack['notice_sha256']??null)!==($notice['sha256']??null))
                    throw new RegistrationKycException('LOCAL_CONSENT_CHANGED',403);
            }
            if(!$this->syntheticOnly&&!$this->boundary->localProfileApproved($c['id_type'],$c['profile_id']))
                throw new RegistrationKycException('LOCAL_PROFILE_UNAPPROVED',503);
            $capture=$r['capture']??[];
            if(($capture['evidence_id']??null)!==$evidence||($capture['attempt_id']??null)!==$attempt
                ||($capture['user_id']??null)!==$user||($capture['synthetic_only']??null)!==$this->syntheticOnly)
                throw new RegistrationKycException('LOCAL_CAPTURE_OWNERSHIP',403);
            return ['binding'=>['user_id'=>$user,'intake_id'=>$c['intake_id'],'revision'=>$c['revision'],
                'attempt_id'=>$attempt,'evidence_id'=>$evidence,'purpose'=>'liveness_reference'],'capture'=>$capture];
        });
    }
}

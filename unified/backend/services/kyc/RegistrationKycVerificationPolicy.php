<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycService.php';

/** Server configuration only. No production thresholds, retention durations or
 * legal approvals are supplied by this development implementation. */
final class RegistrationKycVerificationPolicy
{
    public function __construct(private readonly array $configuration=[]){}
    public function assertGenuineProcessingApproved():void
    {
        foreach(['provider_processing_approved','privacy_policy_approved','retention_policy_approved'] as $flag)
            if(($this->configuration[$flag]??null)!==true)throw new RegistrationKycException('KYC_GENUINE_PROCESSING_NOT_APPROVED',503);
        foreach(['policy_version','privacy_version','retention_version','provider_region'] as $key)
            if(!is_string($this->configuration[$key]??null)||!preg_match('/^[a-zA-Z0-9._-]{1,64}$/D',$this->configuration[$key]))
                throw new RegistrationKycException('KYC_GENUINE_PROCESSING_NOT_APPROVED',503);
    }
    public function comparisonPasses(float $liveness,float $similarity):bool
    {
        if(($this->configuration['calibration_approved']??null)!==true
            ||!is_string($this->configuration['calibration_sha256']??null)
            ||!preg_match('/^[a-f0-9]{64}$/D',$this->configuration['calibration_sha256']))return false;
        foreach(['liveness_threshold','face_threshold'] as $key){$v=$this->configuration[$key]??null;
            if((!is_float($v)&&!is_int($v))||!is_finite((float)$v)||$v<=0||$v>100)return false;}
        return is_finite($liveness)&&is_finite($similarity)&&$liveness>=0&&$liveness<=100&&$similarity>=0&&$similarity<=100&&$liveness>=$this->configuration['liveness_threshold']
            &&$similarity>=$this->configuration['face_threshold'];
    }
    public function approvedRegion():?string{return $this->configuration['provider_region']??null;}
    public function version():?string{return $this->configuration['policy_version']??null;}
    /** Trusted server facts, not request fields. This prepares eligibility; there
     * is deliberately NO account activation method or production enable switch. */
    public function eligibility(array $facts,int $now):array
    {
        $required=['identity_evidence_valid','otp_verified','consent_current','genuine_liveness_passed',
            'genuine_face_comparison_passed','ownership_valid','evidence_integrity_valid','document_profile_approved',
            'registration_fields_valid','resident_review_confirmed','eligibility_policy_passed','fraud_review_clear'];
        $reasons=[];
        try{$this->assertGenuineProcessingApproved();}catch(RegistrationKycException){$reasons[]='POLICY_NOT_APPROVED';}
        if(($facts['execution_source']??null)!=='aws_server_api'||($facts['synthetic_only']??null)!==false
            ||($facts['test_transport']??null)!==false)$reasons[]='GENUINE_EVIDENCE_REQUIRED';
        if(($facts['policy_version']??null)!==$this->version()||$this->version()===null)$reasons[]='POLICY_VERSION_MISMATCH';
        if(!is_int($facts['verified_at']??null)||!is_int($facts['expires_at']??null)
            ||$facts['verified_at']>$now||$facts['expires_at']<=$now||$now<1)$reasons[]='EVIDENCE_EXPIRED_OR_UNCERTAIN';
        if(!is_int($facts['user_id']??null)||$facts['user_id']<1||!is_int($facts['revision']??null)||$facts['revision']<1)$reasons[]='CONTEXT_INVALID';
        foreach(['attempt_id','intake_id'] as $id)if(!is_string($facts[$id]??null)||!preg_match('/^[a-f0-9]{32}$/D',$facts[$id]))$reasons[]='CONTEXT_INVALID';
        foreach($required as $flag)if(($facts[$flag]??null)!==true)$reasons[]=strtoupper($flag).'_REQUIRED';
        $live=$facts['liveness_confidence']??null;$face=$facts['face_similarity']??null;
        if((!is_int($live)&&!is_float($live))||(!is_int($face)&&!is_float($face))||!$this->comparisonPasses((float)$live,(float)$face))$reasons[]='CALIBRATED_THRESHOLDS_NOT_PASSED';
        return ['eligible_for_separate_activation_review'=>$reasons===[],'activation_authorized'=>false,
            'registration_status'=>'pending','reasons'=>array_values(array_unique($reasons))];
    }
}

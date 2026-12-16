<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycVerificationPolicy.php';

/** Trusted server composition only. Never construct from request JSON or mobile config. */
final class IntakeAutomaticApprovalPolicy
{
    public const REQUIREMENTS = ['identity_evidence_valid','ownership_valid','evidence_integrity_valid',
        'document_profile_approved','registration_fields_valid','resident_review_confirmed',
        'otp_verified','consent_current','eligibility_policy_passed','fraud_review_clear',
        'calibration_artifact_verified','document_authenticity_passed'];

    public function __construct(private readonly array $configuration=[]){ }
    /** Optional server-bootstrap loader. The pin and public-root path must come
     * from trusted deployment configuration, never HTTP/mobile input. Template
     * files in a public tree cannot be loaded as activation configuration. */
    public static function fromReviewedFile(string $path,string $sha256,string $publicRoot):self
    {
        $real=realpath($path);$public=realpath($publicRoot);
        if(!$real||!$public||$real!==$path||is_link($path)||!is_file($real)||!is_dir($public)
            ||!preg_match('/^[a-f0-9]{64}$/D',$sha256))throw new RegistrationKycException('APPROVAL_CONFIGURATION_REFUSED',503);
        $normalized=strtolower(str_replace('\\','/',$real));$root=rtrim(strtolower(str_replace('\\','/',$public)),'/');
        if($normalized===$root||str_starts_with($normalized,$root.'/'))throw new RegistrationKycException('APPROVAL_CONFIGURATION_REFUSED',503);
        $f=@fopen($real,'rb');if($f===false)throw new RegistrationKycException('APPROVAL_CONFIGURATION_REFUSED',503);
        try{$body=fread($f,16385);}finally{fclose($f);}
        if(!is_string($body)||strlen($body)>16384||!hash_equals($sha256,hash('sha256',$body)))throw new RegistrationKycException('APPROVAL_CONFIGURATION_REFUSED',503);
        try{$c=json_decode($body,false,16,JSON_THROW_ON_ERROR);}catch(Throwable){throw new RegistrationKycException('APPROVAL_CONFIGURATION_REFUSED',503);}
        if(!$c instanceof stdClass)throw new RegistrationKycException('APPROVAL_CONFIGURATION_REFUSED',503);
        return new self(get_object_vars($c));
    }
    public function mode():string
    {
        $c=$this->configuration;
        if(($c['synthetic_approval_enabled']??false)===true && ($c['genuine_approval_enabled']??false)===true)return 'disabled';
        if(($c['environment']??null)==='disposable-synthetic' && ($c['synthetic_approval_enabled']??null)===true
            && ($c['genuine_approval_enabled']??false)===false && ($c['production_activation_enabled']??false)===false)return 'synthetic';
        if(in_array($c['environment']??null,['genuine-development','production'],true)
            && ($c['genuine_approval_enabled']??null)===true && ($c['synthetic_approval_enabled']??false)===false
            && (($c['environment']==='production' && ($c['production_activation_enabled']??null)===true)
                || ($c['environment']==='genuine-development' && ($c['production_activation_enabled']??false)===false)))return 'genuine';
        return 'disabled';
    }
    public function evaluate(array $facts,array $attempt,int $now):array
    {
        $c=$this->configuration;$mode=$this->mode();$reasons=[];$a=$attempt['assessment']??[];
        if($mode==='disabled')$reasons[]='APPROVAL_DISABLED';
        foreach(self::REQUIREMENTS as $flag)if(($facts[$flag]??null)!==true)$reasons[]=strtoupper($flag).'_REQUIRED';
        foreach(['policy_version','eligibility_version'] as $key){
            if(!is_string($c[$key]??null)||!preg_match('/^[a-zA-Z0-9._-]{1,64}$/D',$c[$key])||($facts[$key]??null)!==$c[$key])$reasons[]='POLICY_BINDING_REQUIRED';
        }
        foreach(['calibration_sha256','eligibility_sha256'] as $key){
            if(!is_string($c[$key]??null)||!preg_match('/^[a-f0-9]{64}$/D',$c[$key])||($facts[$key]??null)!==$c[$key])$reasons[]='POLICY_ARTIFACT_BINDING_REQUIRED';
        }
        foreach(['liveness_threshold','face_threshold'] as $key){$v=$c[$key]??null;
            if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<=0||$v>100)$reasons[]='CALIBRATION_REQUIRED';}
        foreach(['liveness_confidence'=>'liveness_threshold','face_similarity'=>'face_threshold'] as $score=>$threshold){$v=$a[$score]??null;
            if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0||$v>100||$v<($c[$threshold]??INF))$reasons[]='BIOMETRIC_THRESHOLD_NOT_PASSED';}
        if($now<1||!is_int($a['verified_at']??null)||!is_int($a['expires_at']??null)
            ||$a['verified_at']>$now||$a['verified_at']<($attempt['created_at']??PHP_INT_MAX)
            ||$a['expires_at']<=$now||$a['expires_at']!==($attempt['expires_at']??null))$reasons[]='ASSESSMENT_EXPIRED_OR_UNCERTAIN';
        if(($facts['attempt_id']??null)!==($attempt['attempt_id']??null)
            ||($facts['context']??null)!==($attempt['context']??null))$reasons[]='ASSESSMENT_CONTEXT_MISMATCH';
        if(!is_string($attempt['provider_session_id']??null)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$attempt['provider_session_id'])
            ||($a['session_sha256']??null)!==hash('sha256',$attempt['provider_session_id']??''))$reasons[]='PROVIDER_SESSION_BINDING_REQUIRED';
        if($mode==='synthetic'){
            if(($facts['fixture_authorized']??null)!==true||($facts['fictional_account']??null)!==true
                ||($attempt['context']['synthetic_only']??null)!==true||($a['synthetic_only']??null)!==true
                ||($a['source']??null)!=='mocked_test_transport'||($a['biometric_verified']??null)!==false
                ||($attempt['state']??null)!=='manual_review_required'
                ||($attempt['manual_reason']??null)!=='KYC_POLICY_UNVALIDATED_OR_COMPARISON_UNCERTAIN')$reasons[]='SYNTHETIC_FIXTURE_BOUNDARY_REQUIRED';
        }elseif($mode==='genuine'){
            if(!is_int($facts['authority_verified_at']??null)||!is_int($facts['authority_expires_at']??null)
                ||$facts['authority_verified_at']<1||$facts['authority_verified_at']>$now||$facts['authority_expires_at']<=$now
                ||$facts['authority_expires_at']-$facts['authority_verified_at']>3600)$reasons[]='TRUSTED_AUTHORITY_EVIDENCE_EXPIRED';
            foreach(['authority_receipt_sha256'=>64,'request_sha256'=>64,'request_nonce'=>32]as $k=>$n)
                if(!is_string($facts[$k]??null)||!preg_match('/^[a-f0-9]{'.$n.'}$/D',$facts[$k]))$reasons[]='TRUSTED_AUTHORITY_BINDING_REQUIRED';
            if(($facts['duplicate_account_clear']??null)!==true)$reasons[]='TRUSTED_DUPLICATE_ACCOUNT_CLEARANCE_REQUIRED';
            $p=new RegistrationKycVerificationPolicy($c);
            $f=$facts+['execution_source'=>$a['source']??null,'synthetic_only'=>$a['synthetic_only']??null,
                'test_transport'=>false,'verified_at'=>$a['verified_at']??null,'expires_at'=>$a['expires_at']??null,
                'user_id'=>$attempt['user_id']??null,'revision'=>$attempt['context']['revision']??null,
                'intake_id'=>$attempt['context']['intake_id']??null,'liveness_confidence'=>$a['liveness_confidence']??null,
                'face_similarity'=>$a['face_similarity']??null,'genuine_liveness_passed'=>($a['biometric_verified']??false)===true,
                'genuine_face_comparison_passed'=>($a['biometric_verified']??false)===true];
            if(($attempt['state']??null)!=='assessment_complete'||($a['source']??null)!=='aws_server_api'
                ||($a['synthetic_only']??null)!==false||($attempt['context']['synthetic_only']??null)!==false
                ||($a['biometric_verified']??null)!==true||($a['thresholds_validated']??null)!==true
                ||($a['policy_version']??null)!==($c['policy_version']??null)
                ||!$p->eligibility($f,$now)['eligible_for_separate_activation_review'])$reasons[]='GENUINE_ASSESSMENT_REQUIRED';
            if(($c['environment']??null)==='production' && (!is_string($c['deployment_acceptance_sha256']??null)
                ||!preg_match('/^[a-f0-9]{64}$/D',$c['deployment_acceptance_sha256'])
                ||($facts['deployment_acceptance_sha256']??null)!==$c['deployment_acceptance_sha256']))$reasons[]='PRODUCTION_ACCEPTANCE_REQUIRED';
        }
        return ['eligible'=>$reasons===[],'mode'=>$mode,'reasons'=>array_values(array_unique($reasons))];
    }
}

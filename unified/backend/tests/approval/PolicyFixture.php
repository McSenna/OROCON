<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../../services/kyc/ApprovalPolicy.php';
final class ApprovalPolicyFixture
{
    public static function configuration():array
    {return ['environment'=>'disposable-synthetic','synthetic_approval_enabled'=>true,'genuine_approval_enabled'=>false,
        'production_activation_enabled'=>false,'policy_version'=>'fictional-approval-v1','eligibility_version'=>'fictional-eligibility-v1',
        'calibration_sha256'=>hash('sha256','SYNTHETIC POLICY TEST ONLY NOT GENUINE CALIBRATION'),
        'eligibility_sha256'=>hash('sha256','FICTIONAL ELIGIBILITY TEST ONLY'),
        'liveness_threshold'=>95,'face_threshold'=>96];}
    public static function attempt():array
    {return ['attempt_id'=>str_repeat('a',32),'user_id'=>4,'context'=>['intake_id'=>str_repeat('b',32),'revision'=>1,'synthetic_only'=>true],
        'created_at'=>1000,'expires_at'=>1180,'state'=>'manual_review_required','manual_reason'=>'KYC_POLICY_UNVALIDATED_OR_COMPARISON_UNCERTAIN',
        'provider_session_id'=>'11111111-1111-1111-1111-111111111111',
        'assessment'=>['source'=>'mocked_test_transport','synthetic_only'=>true,'biometric_verified'=>false,'thresholds_validated'=>false,
            'session_sha256'=>hash('sha256','11111111-1111-1111-1111-111111111111'),
            'verified_at'=>1001,'expires_at'=>1180,'liveness_confidence'=>99.0,'face_similarity'=>99.0]];}
    public static function facts(?array $attempt=null):array
    {$a=$attempt??self::attempt();$c=self::configuration();return array_fill_keys(IntakeAutomaticApprovalPolicy::REQUIREMENTS,true)
        +['duplicate_account_clear'=>true,'fixture_authorized'=>true,'fictional_account'=>true,'context'=>$a['context'],'attempt_id'=>$a['attempt_id'],
            'policy_version'=>$c['policy_version'],'eligibility_version'=>$c['eligibility_version'],
            'calibration_sha256'=>$c['calibration_sha256'],'eligibility_sha256'=>$c['eligibility_sha256']];}
}

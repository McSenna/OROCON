<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/kyc/RegistrationKycProfilePortrait.php';
require_once __DIR__.'/../services/kyc/RegistrationKycVerificationPolicy.php';
require_once __DIR__.'/../services/kyc/RegistrationKycAssessment.php';
require_once __DIR__.'/support/KycSyntheticFixture.php';
$n=0;$failed=[];
function ok(bool $v,string $name):void{global $n,$failed;$n++;if(!$v)$failed[]=$name;}
function refuses(callable $f,string $name):void{try{$f();ok(false,$name);}catch(RegistrationKycException){ok(true,$name);}}
final class ProfileDocumentFixture implements RegistrationKycDocumentSource{
    public array $e;
    public function __construct(){
        $i=imagecreatetruecolor(800,500);$white=imagecolorallocate($i,255,255,255);$blue=imagecolorallocate($i,0,80,200);
        imagefill($i,0,0,$white);imagefilledrectangle($i,40,100,199,299,$blue);imagefilledellipse($i,120,165,60,70,$white);
        imagestring($i,5,220,25,'SYNTHETIC CANVAS / NOT AN ID',$blue);ob_start();imagepng($i);$bytes=ob_get_clean();imagedestroy($i);
        $this->e=['user_id'=>4,'intake_id'=>str_repeat('a',32),'revision'=>1,'evidence_id'=>str_repeat('b',32),
            'bytes'=>$bytes,'sha256'=>hash('sha256',$bytes),'normalization'=>'server_upright_v1','side'=>'front',
            'profile_id'=>'synthetic-canvas-v2','id_type'=>'national_id','synthetic_only'=>true];
    }
    public function ownedDocument(int $u,string $id,int $r):array{return $this->e;}
}
final class ProfileDetectorFixture implements RegistrationKycProvider{
    public int $calls=0;public array $faces=['FaceDetails'=>[['BoundingBox'=>['Left'=>.05,'Top'=>.2,'Width'=>.2,'Height'=>.4],'Confidence'=>99]]];
    public function create(string $t):array{throw new RuntimeException('UNEXPECTED');}
    public function results(string $t):array{throw new RuntimeException('UNEXPECTED');}
    public function faces(string $i):array{$this->calls++;return $this->faces;}
    public function compare(string $a,string $b):array{throw new RuntimeException('UNEXPECTED');}
}
function profileConfig():array{return ['synthetic-canvas-v2'=>['id_type'=>'national_id','side'=>'front','layout_approved'=>true,'quality_calibrated'=>true,
    'validation_sha256'=>str_repeat('f',64),'synthetic_only'=>true,'min_width'=>800,'min_height'=>500,'min_portrait_width'=>80,'min_portrait_height'=>80,
    'ratio_min'=>1.5,'ratio_max'=>1.7,'brightness_min'=>1,'brightness_max'=>254,'edge_energy_min'=>.01,
    'portrait_region'=>['Left'=>.01,'Top'=>.01,'Width'=>.98,'Height'=>.98]]];}
$source=new ProfileDocumentFixture();$detector=new ProfileDetectorFixture();$profiles=profileConfig();
$crop=(new RegistrationKycProfilePortrait($profiles,$source,$detector))->extract(4,str_repeat('a',32),1);
ok($crop['width']===160&&$crop['height']===200,'actual provider-box crop geometry on synthetic pixels');
ok($crop['quality']['edge_energy']>.01&&$crop['quality']['brightness']>1,'actual measured pixel quality metrics');
ok($crop['source_sha256']===$source->e['sha256']&&$crop['profile_validation_sha256']===str_repeat('f',64),'parent/profile provenance');
ok($crop['document_authenticity_verified']===false,'crop never implies document authenticity');
refuses(fn()=>(new RegistrationKycProfilePortrait())->extract(4,str_repeat('a',32),1),'empty integration denies');
refuses(fn()=>(new RegistrationKycProfilePortrait([],$source,$detector))->extract(4,str_repeat('a',32),1),'empty genuine layout registry denies');
foreach(['user_id'=>5,'revision'=>2,'side'=>'back','normalization'=>'client_upright','id_type'=>'passport','synthetic_only'=>false] as $key=>$value){
    $s=new ProfileDocumentFixture();$s->e[$key]=$value;$d=new ProfileDetectorFixture();
    refuses(fn()=>(new RegistrationKycProfilePortrait($profiles,$s,$d))->extract(4,str_repeat('a',32),1),'document guard '.$key);
    ok($d->calls===0,'no provider disclosure '.$key);
}
foreach(['layout_approved'=>false,'quality_calibrated'=>false,'validation_sha256'=>'unapproved','min_width'=>900,'ratio_min'=>2,
    'brightness_max'=>1,'edge_energy_min'=>100,'portrait_region'=>['Left'=>.8,'Top'=>.1,'Width'=>.2,'Height'=>.8]] as $key=>$value){
    $p=profileConfig();$p['synthetic-canvas-v2'][$key]=$value;
    refuses(fn()=>(new RegistrationKycProfilePortrait($p,$source,$detector))->extract(4,str_repeat('a',32),1),'profile/quality guard '.$key);
}
foreach([[],[['BoundingBox'=>['Left'=>NAN,'Top'=>0,'Width'=>.2,'Height'=>.2]]],[[],[]]] as $faces){
    $d=new ProfileDetectorFixture();$d->faces=['FaceDetails'=>$faces];refuses(fn()=>(new RegistrationKycProfilePortrait($profiles,$source,$d))->extract(4,str_repeat('a',32),1),'uncertain face count/box');
}
$empty=new RegistrationKycVerificationPolicy();refuses(fn()=>$empty->assertGenuineProcessingApproved(),'D04 and provider authorization default deny');
ok(!$empty->comparisonPasses(100,100),'no invented approval thresholds');
$configuration=['provider_processing_approved'=>true,'privacy_policy_approved'=>true,'retention_policy_approved'=>true,
    'policy_version'=>'synthetic-policy-unit-test','privacy_version'=>'synthetic-privacy','retention_version'=>'synthetic-retention',
    'provider_region'=>'us-east-1','calibration_approved'=>true,'calibration_sha256'=>str_repeat('e',64),'liveness_threshold'=>90,'face_threshold'=>90];
// These numeric values are UNIT TEST thresholds only, never a shipped policy.
$p=new RegistrationKycVerificationPolicy($configuration);ok($p->comparisonPasses(90,90),'explicit unit-test inclusive thresholds');ok(!$p->comparisonPasses(89.9,100),'below liveness fixture threshold');ok(!$p->comparisonPasses(100,89.9),'below match fixture threshold');
ok(!$p->comparisonPasses(101,100)&&!$p->comparisonPasses(100,101),'scores above the provider range cannot satisfy eligibility');
require_once __DIR__.'/../services/kyc/RegistrationKycNativeSessionBroker.php';
refuses(fn()=>(new RegistrationKycNativeSessionBroker())->create(4,str_repeat('a',32)),'unconfigured native credential broker denies without provider calls');
foreach(['calibration_approved'=>false,'calibration_sha256'=>'wrong','liveness_threshold'=>0,'face_threshold'=>'90'] as $key=>$value){$c=$configuration;$c[$key]=$value;ok(!(new RegistrationKycVerificationPolicy($c))->comparisonPasses(100,100),'uncalibrated/invalid configuration '.$key);}
$required=['identity_evidence_valid','otp_verified','consent_current','genuine_liveness_passed','genuine_face_comparison_passed',
    'ownership_valid','evidence_integrity_valid','document_profile_approved','registration_fields_valid','resident_review_confirmed','eligibility_policy_passed','fraud_review_clear'];
$facts=array_fill_keys($required,true)+['execution_source'=>'aws_server_api','synthetic_only'=>false,'test_transport'=>false,
    'policy_version'=>'synthetic-policy-unit-test','verified_at'=>1000,'expires_at'=>1200,'user_id'=>4,'revision'=>1,
    'attempt_id'=>str_repeat('a',32),'intake_id'=>str_repeat('b',32),'liveness_confidence'=>99.0,'face_similarity'=>99.0];
$v=$p->eligibility($facts,1100);ok($v['eligible_for_separate_activation_review']&&$v['activation_authorized']===false,'hypothetical eligibility NEVER authorizes account activation');
foreach($required as $flag){$f=$facts;$f[$flag]=false;$v=$p->eligibility($f,1100);ok(!$v['eligible_for_separate_activation_review']&&$v['registration_status']==='pending','missing eligibility gate '.$flag);}
foreach(['execution_source'=>'mocked_test_transport','synthetic_only'=>true,'test_transport'=>true,'expires_at'=>1100,'verified_at'=>1200,'policy_version'=>'stale','face_similarity'=>NAN,'liveness_confidence'=>'99'] as $key=>$value){$f=$facts;$f[$key]=$value;ok(!$p->eligibility($f,1100)['eligible_for_separate_activation_review'],'untrusted/expired evidence '.$key);}
$memory=new KycMemoryStore();$b=new class implements RegistrationKycAssessmentBoundary{
    public function assertSyntheticDevelopment():void{}
    public function ownedPendingIntake(int $u,string $i):array{throw new RuntimeException('NOT_EXPECTED');}
    public function notice(string $p):array{throw new RuntimeException('NOT_EXPECTED');}
    public function now():int{return 1000;}
    public function ownedCapture(int $u,string $a,string $e):array{throw new RuntimeException('NOT_EXPECTED');}
    public function requireReviewer(int $u):void{throw new RuntimeException('NOT_EXPECTED');}
    public function ownedPortrait(int $u,array $c):array{throw new RuntimeException('NOT_EXPECTED');}
    public function authorizeProviderProcessing(int $u,array $c):void{throw new RuntimeException('NOT_EXPECTED');}
};$provider=new ProfileDetectorFixture();
refuses(fn()=>(new RegistrationKycAssessment($b,$memory,$provider,true,$p))->start(4,str_repeat('a',32)),'mock adapter cannot run genuine pipeline');
echo json_encode(['suite'=>'KYC profile and policy synthetic unit tests','checks'=>$n,'failures'=>$failed,'genuine_provider_calls'=>0,'real_layouts_approved'=>0,'accounts_activated'=>0],JSON_PRETTY_PRINT).PHP_EOL;exit($failed?1:0);

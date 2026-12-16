<?php
declare(strict_types=1);
require_once __DIR__.'/../../services/kyc/DevelopmentOtpAuthorization.php';
require_once __DIR__.'/../../services/kyc/DevelopmentBindings.php';
$checks=0;
function check(bool $v):void {global $checks;$checks++;if(!$v)throw new RuntimeException('SYNTHETIC_CONTRACT_ASSERTION_FAILED');}
$base=new class implements RegistrationIntakeSubmissionAuthorization {
 public array $calls=[];
 public function assertBoundary(PDO $db):void{$this->calls[]='boundary';}
 public function authorize(PDO $db,array $scope,array $case,array $revision,string $op):void{$this->calls[]=$op;throw new RuntimeException('OWNERSHIP_DENIED');}
 public function authorizeContent(string $hash):void{$this->calls[]='content';throw new RuntimeException('CONTENT_DENIED');}
 public function notices():array{return ['TEST'=>'SYNTHETIC'];}
 public function operationKey():string{return str_repeat('a',32);}
 public function rateKey():string{return 'TEST-limiter';}
 public function deliverSyntheticOtp(string $email,string $code):bool{throw new RuntimeException('MUST_NOT_FALL_BACK_TO_FAKE');}
};
$email='fictional@fixture.invalid';$code='123456';$calls=0;
$send=function(string $to,string $otp)use(&$calls,$email,$code):bool{$calls++;check($to===$email&&$otp===$code);return true;};
$grant=['enabled'=>true,'mode'=>'genuine-development','expires_at'=>time()+60,'authorization_sha256'=>str_repeat('c',64),'participant_email_sha256'=>[hash('sha256',$email)]];
$denied=new DevelopmentOtpAuthorization($base,$send);check(!$denied->deliverSyntheticOtp($email,$code));check($calls===0);
foreach(['enabled'=>false,'mode'=>'synthetic','expires_at'=>time()-1,'authorization_sha256'=>'bad','participant_email_sha256'=>[]] as $k=>$v){$g=$grant;$g[$k]=$v;check(!(new DevelopmentOtpAuthorization($base,$send,$g))->deliverSyntheticOtp($email,$code));check($calls===0);}
$adapter=new DevelopmentOtpAuthorization($base,$send,$grant);
check(!$adapter->deliverSyntheticOtp('other@fixture.invalid',$code));check(!$adapter->deliverSyntheticOtp($email,'bad'));check($calls===0);
check($adapter->deliverSyntheticOtp($email,$code));check($calls===1);
$broken=new DevelopmentOtpAuthorization($base,static function():bool{throw new RuntimeException('SENSITIVE TRANSPORT DETAIL');},$grant);check(!$broken->deliverSyntheticOtp($email,$code));
check($adapter->notices()===$base->notices());check($adapter->rateKey()===$base->rateKey());check($adapter->operationKey()===$base->operationKey());
// No PDO connection is opened: a dummy is used only to test unmodified delegation.
$db=new class extends PDO{public function __construct(){}};
$adapter->assertBoundary($db);check($base->calls===['boundary']);
try{$adapter->authorize($db,[],[],[],'upload');check(false);}catch(RuntimeException $e){check($e->getMessage()==='OWNERSHIP_DENIED');}
try{$adapter->authorizeContent(str_repeat('a',64));check(false);}catch(RuntimeException $e){check($e->getMessage()==='CONTENT_DENIED');}
$config=['environment'=>'isolated-development','production_activation_enabled'=>false,'api_base'=>'https://kyc-dev.owned-demo.org/api/index.php/','automatic_approval_mode'=>'disabled','references'=>[]];
foreach(['d02_profiles','d04_notices','d04_retention','institutional_trial','database_isolation','evidence_encryption','provider_iam','dispatch_quota','document_authenticity','eligibility_fraud','otp_transport'] as $key)$config['references'][$key]=['version'=>'TEST-only','sha256'=>str_repeat('d',64)];
check(RegistrationDevelopmentBindings::blockers($config)===[]); // Metadata shape only, not live admission.
foreach(['https://oroconnect.tech/api/index.php/','http://kyc-dev.owned-demo.org/api/index.php/','https://76.13.183.204/api/index.php/','https://u:p@kyc-dev.owned-demo.org/api/index.php/','https://kyc-dev.owned-demo.org/api/index.php/?key=bad','https://example.com/api/index.php/'] as $url){$c=$config;$c['api_base']=$url;check(in_array('APPROVED_HTTPS_DEVELOPMENT_API_REQUIRED',RegistrationDevelopmentBindings::blockers($c),true));}
foreach(array_keys($config['references']) as $key){$c=$config;unset($c['references'][$key]);check(in_array('MISSING_TRUSTED_REFERENCE_'.strtoupper($key),RegistrationDevelopmentBindings::blockers($c),true));}
$c=$config;$c['production_activation_enabled']=true;check(in_array('PRODUCTION_MUST_REMAIN_DISABLED',RegistrationDevelopmentBindings::blockers($c),true));
$c=$config;$c['automatic_approval_mode']='genuine-development';check(in_array('CALIBRATION_REQUIRED_BEFORE_AUTOMATIC_APPROVAL',RegistrationDevelopmentBindings::blockers($c),true));
$c=$config;$c['automatic_approval_mode']='synthetic';check(in_array('APPROVAL_MODE_REFUSED',RegistrationDevelopmentBindings::blockers($c),true));
echo json_encode(['status'=>'PASS','checks'=>$checks,'database_connections'=>0,'actual_mail'=>0,'provider_calls'=>0],JSON_THROW_ON_ERROR).PHP_EOL;

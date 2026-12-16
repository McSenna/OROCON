<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeEScope.php';
require_once __DIR__.'/RegistrationIntakeDFixture.php';
require_once __DIR__.'/RegistrationIntakeA2Fixture.php';
require_once __DIR__.'/../services/RegistrationIntakeSubmissionService.php';
require_once __DIR__.'/../services/RegistrationIntakeAdminQueue.php';
final class EGate implements RegistrationIntakeSubmissionAuthorization
{
 public bool $allowed=true;public bool $delivery=true;public array $sent=[];public string $client='synthetic-owner';public ?Closure $onPrepare=null;
 public function assertBoundary(PDO $db):void{RegistrationIntakeEScope::verify($db);if(getenv('OROCONNECT_ENV')!=='e-synthetic-test' || realpath(oroconnect_uploads_root())!==RegistrationIntakeEScope::root().DIRECTORY_SEPARATOR.'private-images')throw new RuntimeException('E_BOUNDARY');}
 public function authorize(PDO $db,array $scope,array $case,array $revision,string $operation):void{
  if(!$this->allowed)throw new RegistrationIntakePersistenceException('INTAKE_SERVER_CONSENT_REQUIRED',403);
  if($operation==='submit_prepare' && $this->onPrepare!==null){$f=$this->onPrepare;$this->onPrepare=null;$f();}
  if($operation==='submitted_replay')return;
  $r=json_decode($revision['upload_consent_json'],true,16,JSON_THROW_ON_ERROR);$n=$this->notices()['upload_ocr'];
  if(!in_array($operation,['review','submit_prepare'],true) || ($r['purpose']??null)!=='upload_ocr' || ($r['notice_version']??null)!==$n['version'] || ($r['notice_sha256']??null)!==$n['sha256'] || ($r['affirmative_action']??null)!==true || ($r['revision']??null)!==(int)$revision['revision'])throw new RegistrationIntakePersistenceException('INTAKE_SERVER_CONSENT_REQUIRED',403);
 }
 public function authorizeContent(string $hash):void{if($hash!==file_get_contents(RegistrationIntakeEScope::root().'/synthetic-hash.txt'))throw new RegistrationIntakePersistenceException('INTAKE_SYNTHETIC_ONLY',403);}
 public function notices():array{return RegistrationIntakeDFixture::notices();}
 public function operationKey():string{return RegistrationIntakeEScope::config()['review_key'];}
 public function rateKey():string{return hash('sha256',$this->client);}
 public function deliverSyntheticOtp(string $email,#[SensitiveParameter] string $code):bool{
  if(!str_ends_with($email,'@fixture.invalid') || !preg_match('/^[0-9]{6}$/D',$code))throw new RuntimeException('E_FAKE_TRANSPORT_ONLY');$this->sent[$email]=$code;return $this->delivery;
 }
}
final class EQueue extends RegistrationIntakeAdminQueue
{public array $actor=['id'=>2,'role'=>'admin'];protected function authenticatedAdmin():array{return $this->actor;}}
final class EUncertainPDO extends PDO{public int $failOn=0;private int $commits=0;public function commit():bool{$r=parent::commit();return ++$this->commits===$this->failOn?false:$r;}}
final class EFixture
{
 public static function scope(int $n):array{return ['session_hash'=>hash('sha256','E-SYNTHETIC-'.$n)];}
 public static function draft(PDO $db,EGate $gate,int $n):array{
  $codec=RegistrationIntakeDFixture::codec();$repo=new RegistrationIntakeRepository($db,$codec);$scope=self::scope($n);$dto=RegistrationIntakeA2Fixture::draft();$dto->upload_consent=RegistrationIntakeDFixture::ack('upload_ocr');
  $draft=$repo->transaction(fn()=>$repo->createDraft($scope['session_hash'],$dto));$id=$draft['intake_id'];
  $image=json_decode(file_get_contents(RegistrationIntakeEScope::root().'/image.json'),true,16,JSON_THROW_ON_ERROR);
  $eid=$repo->transaction(fn()=>$repo->attachEvidence($scope,$id,1,$image));$lease=$repo->transaction(fn()=>$repo->reserveExtraction($scope,$id,1,$eid,bin2hex(random_bytes(16))));
  $p=RegistrationIntakeOcrParser::parse(RegistrationIntakeDFixture::text(),'synthetic-national-front','national_id',$eid,'front');$p['processing_ms']=1;
  $repo->transaction(fn()=>$repo->recordExtraction($scope,$id,1,$eid,$lease['operation_id'],$lease['reservation_token'],$p));
  $review=new RegistrationIntakeReviewService($db,$codec,$gate);$view=$review->view($scope,$id,1);$a=$view['autofill'];$details=(object)((array)$a['suggested_values']+['email'=>'synthetic-'.$n.'@fixture.invalid','phone_number'=>'09000000000']);
  $review->save($scope,(object)['intake_id'=>$id,'revision'=>1,'request_id'=>bin2hex(random_bytes(16)),'evidence_id'=>$eid,'extraction_id'=>$a['extraction_id'],'result_sha256'=>$a['result_sha256'],'previous_review_id'=>null,'details'=>$details,'corrections'=>new stdClass(),'information_confirmed'=>true,'submission_consent'=>RegistrationIntakeDFixture::ack('registration_submission')]);
  return ['intake_id'=>$id,'scope'=>$scope,'details'=>$details,'display_digest'=>$a['result_sha256']];
 }
 public static function issue(RegistrationIntakeSubmissionService $service,array $d,EGate $gate):array{
  $gate->client=$d['intake_id'];$r=$service->requestOtp($d['scope'],$d['intake_id'],1,bin2hex(random_bytes(16)));
  if(!$r['ok'])throw new RuntimeException('E_REQUIRED_ISSUE_FAILED');return ['registration_challenge_id'=>$r['registration_challenge_id'],'registration_attempt_id'=>$r['registration_attempt_id']];
 }
 public static function request(RegistrationIntakeSubmissionService $service,array $d,array $binding):stdClass{
  $prepared=$service->prepare($d['scope'],$d['intake_id'],1);
  return (object)['schema_version'=>'registration-intake.v1','intake_id'=>$d['intake_id'],'revision'=>1,'request_id'=>bin2hex(random_bytes(16)),
   'extraction_result_sha256'=>$prepared['extraction_result_sha256'],'details'=>$d['details'],'password'=>'synthetic-password-only',
   ...$binding,'information_confirmed'=>true,'submission_consent'=>RegistrationIntakeDFixture::ack('registration_submission'),'corrections'=>new stdClass()];
 }
}

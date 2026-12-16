<?php
declare(strict_types=1);
require_once __DIR__.'/Profile.php';
require_once __DIR__.'/../services/RegistrationIntakeSubmissionAuthorization.php';
require_once __DIR__.'/../services/RegistrationIntakeOcrAuthorization.php';
final class Module01AAuthorization implements RegistrationIntakeSubmissionAuthorization,RegistrationIntakeOcrAuthorization,RegistrationIntakeManualMode,RegistrationIntakeAutomaticApproval
{
 public static function forRuntime():RegistrationIntakeSubmissionAuthorization {
  $c=Module01AProfile::config();if(BasicRegistrationProductionPolicy::active($c)){
   require_once __DIR__.'/../services/BasicRegistrationProductionRuntime.php';return BasicRegistrationProductionRuntime::fromServer();
  }if($c['environment']==='genuine-development'){
   require_once __DIR__.'/../services/RegistrationGenuineIntakeAuthorization.php';return RegistrationGenuineIntakeAuthorization::fromHttp($c);
  }return new self();
 }
 public static function basicRuntime():BasicRegistrationReviewAuthority {
  $c=Module01AProfile::config();
  if(BasicRegistrationProductionPolicy::active($c)){require_once __DIR__.'/../services/BasicRegistrationProductionRuntime.php';return BasicRegistrationProductionRuntime::fromServer();}
  if(($c['environment']??null)!=='isolated-development')throw new RuntimeException('BASIC_RUNTIME_NOT_ADMITTED');
  require_once __DIR__.'/../services/BasicRegistrationLocalRuntime.php';return new BasicRegistrationLocalRuntime($c);
 }
 public function assertBoundary(PDO $db):void{Module01AProfile::verify($db);if(realpath(oroconnect_uploads_root())!==Module01AProfile::root().DIRECTORY_SEPARATOR.'private-images')throw new RuntimeException('INTEGRATION_STORAGE_REFUSED');}
 public function basicManualReviewEnabled(PDO $db):bool{
  $c=Module01AProfile::config();if(!isset($c['basic_registration']))return false;
  require_once __DIR__.'/../services/BasicRegistrationLocalRuntime.php';$runtime=new BasicRegistrationLocalRuntime($c);$runtime->assertBoundary($db);
  return $runtime->capabilities()->enabled('registration')&&$runtime->capabilities()->enabled('manual_review');
 }
 private static function syntheticFixture():void{
  $c=Module01AProfile::config();
  if(($c['environment']??null)!=='isolated-development'||isset($c['_official_release']))throw new RuntimeException('INTAKE_SYNTHETIC_FIXTURE_NOT_ADMITTED');
  require_once __DIR__.'/../tests/RegistrationIntakeDFixture.php';
 }
 public function notices():array{self::syntheticFixture();return RegistrationIntakeDFixture::notices();}
 public function codec():RegistrationIntakePersistenceData{self::syntheticFixture();return RegistrationIntakeDFixture::codec((Module01AProfile::config()['localhost_demo']??null)===true);}
 public function automaticApprovalEnabled(PDO $db):bool{
  $c=Module01AProfile::config();if(($c['localhost_demo']??null)!==true)return false;
  $this->assertBoundary($db);require_once __DIR__.'/../config/LocalhostDemo.php';LocalhostDemo::validate($c);
  return isset($c['local_hybrid_policy']);
 }
 public function evaluateAutomaticApproval(PDO $db,array $match,array $details,array $evidence):array{
  if(!$this->automaticApprovalEnabled($db))return ['eligible'=>false,'reasons'=>['local_demo_disabled']];
  require_once __DIR__.'/../services/HybridRegistrationAutoApproval.php';
  return HybridRegistrationAutoApproval::evaluate($db,Module01AProfile::config()['local_hybrid_policy'],$match,$details,$evidence,null,true);
 }
 public function operationKey():string{return Module01AProfile::config()['review_key'];}
 // The fixed loopback origin shares an IP bucket across rotated sessions and CLI race workers.
 public function rateKey():string{return 'ip:'.hash('sha256','127.0.0.1');}
 public function deliverSyntheticOtp(#[SensitiveParameter] string $email,#[SensitiveParameter] string $code):bool{
  $c=Module01AProfile::config();
  if(!str_ends_with(strtolower($email),'@fixture.invalid')&&isset($c['registration_mail_acceptance'])){
   require_once __DIR__.'/../services/RegistrationMailAcceptance.php';return RegistrationMailAcceptance::deliver($c,$email,$code);
  }
  return Module01AProfile::deliver($email,$code);
 }
 public function authorize(PDO $db,array $scope,array $case,array $rev,string $operation):void{
  if($operation==='submitted_replay')return;
  if(!in_array($operation,['upload','read','ocr','review','submit_prepare'],true))throw new RegistrationIntakePersistenceException('INTAKE_OPERATION_FORBIDDEN',403);
  $r=json_decode($rev['upload_consent_json'],true,16,JSON_THROW_ON_ERROR);$n=$this->notices()['upload_ocr'];
  if($r['purpose']!=='upload_ocr' || $r['notice_version']!==$n['version'] || $r['notice_sha256']!==$n['sha256'] || $r['affirmative_action']!==true || $r['revision']!==(int)$rev['revision'] || $r['recorded_at']!==str_replace(' ','T',$rev['created_at']).'Z')throw new RegistrationIntakePersistenceException('INTAKE_SERVER_CONSENT_REQUIRED',403);
 }
 public function authorizeContent(string $hash):void{
  $m=json_decode(file_get_contents(Module01AProfile::root().'/fixtures/manifest.json'),true,16,JSON_THROW_ON_ERROR);
  if(!in_array($hash,array_column($m,'sha256'),true))throw new RegistrationIntakePersistenceException('INTAKE_SYNTHETIC_ONLY',403);
 }
 public function scratchDirectory():string{return Module01AProfile::root().DIRECTORY_SEPARATOR.'scratch';}
 public function preserveSyntheticText(string $operationId,string $hash,#[SensitiveParameter] string $text):void{
  $this->authorizeContent($hash);if(!preg_match('/^[1-9][0-9]*$/D',$operationId))throw new RuntimeException('INTEGRATION_ARCHIVE_REFUSED');$f=fopen(Module01AProfile::root().'/raw/'.$operationId.'.json','xb');if(!$f)throw new RuntimeException('INTEGRATION_ARCHIVE_EXISTS');try{$b=json_encode(['synthetic_only'=>true,'sha256'=>$hash,'text'=>$text],JSON_THROW_ON_ERROR);if(fwrite($f,$b)!==strlen($b)||!fflush($f))throw new RuntimeException('INTEGRATION_ARCHIVE_FAILED');}finally{fclose($f);}
 }
}

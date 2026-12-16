<?php
declare(strict_types=1);
require_once __DIR__.'/Profile.php';
require_once __DIR__.'/../services/RegistrationIntakeSubmissionAuthorization.php';
require_once __DIR__.'/../services/RegistrationIntakeOcrAuthorization.php';
require_once __DIR__.'/../tests/RegistrationIntakeDFixture.php';
final class Module01AAuthorization implements RegistrationIntakeSubmissionAuthorization,RegistrationIntakeOcrAuthorization
{
 public function assertBoundary(PDO $db):void{Module01AProfile::verify($db);if(realpath(oroconnect_uploads_root())!==Module01AProfile::root().DIRECTORY_SEPARATOR.'private-images')throw new RuntimeException('INTEGRATION_STORAGE_REFUSED');}
 public function notices():array{return RegistrationIntakeDFixture::notices();}
 public function codec():RegistrationIntakePersistenceData{return RegistrationIntakeDFixture::codec();}
 public function operationKey():string{return Module01AProfile::config()['review_key'];}
 // The fixed loopback origin shares an IP bucket across rotated sessions and CLI race workers.
 public function rateKey():string{return 'ip:'.hash('sha256','127.0.0.1');}
 public function deliverSyntheticOtp(#[SensitiveParameter] string $email,#[SensitiveParameter] string $code):bool{return Module01AProfile::deliver($email,$code);}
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

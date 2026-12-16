<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeDScope.php';
require_once __DIR__.'/RegistrationIntakeA2Fixture.php';
require_once __DIR__.'/RegistrationIntakeDFixture.php';
require_once __DIR__.'/../services/RegistrationIntakeReviewService.php';
final class DGate implements RegistrationIntakeReviewAuthorization
{
 public bool $allowed=true; public ?array $configured=null;
 public function assertBoundary(PDO $db):void{RegistrationIntakeDScope::verify($db);if(getenv('OROCONNECT_ENV')!=='d-synthetic-test' || realpath(oroconnect_uploads_root())!==RegistrationIntakeDScope::root().DIRECTORY_SEPARATOR.'private-images')throw new RuntimeException('D_BOUNDARY');}
 public function authorize(PDO $db,array $scope,array $case,array $revision,string $operation):void{
  $r=json_decode($revision['upload_consent_json'],true,16,JSON_THROW_ON_ERROR);$n=$this->notices()['upload_ocr'];
  if(!$this->allowed || $operation!=='review' || ($r['purpose']??null)!=='upload_ocr' || ($r['notice_version']??null)!==$n['version'] || ($r['notice_sha256']??null)!==$n['sha256'] || ($r['affirmative_action']??null)!==true || ($r['revision']??null)!==(int)$revision['revision'])throw new RegistrationIntakePersistenceException('INTAKE_SERVER_CONSENT_REQUIRED',403);
 }
 public function authorizeContent(string $hash):void{if($hash!==file_get_contents(RegistrationIntakeDScope::root().'/synthetic-hash.txt'))throw new RegistrationIntakePersistenceException('INTAKE_SYNTHETIC_ONLY',403);}
 public function notices():array{return $this->configured??RegistrationIntakeDFixture::notices();}
 public function operationKey():string{return RegistrationIntakeDScope::config()['review_key'];}
}
final class DUncertainPDO extends PDO{public function commit():bool{parent::commit();return false;}}
$root=RegistrationIntakeDScope::root();$_SERVER['DOCUMENT_ROOT']=$root.'/http';$db=RegistrationIntakeDScope::connect();
$checks=0;$failures=[];
function check(bool $ok,string $name):void{global $checks,$failures;$checks++;if(!$ok)$failures[]=$name;}
function refused(callable $f,string $code,string $name):void{try{$f();check(false,$name);}catch(RegistrationIntakePersistenceException $e){check($e->reason===$code,$name.' ['.$e->reason.']');}}
if((int)$db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()!==0)throw new RuntimeException('D_FRESH_DATABASE_REQUIRED');
preg_match_all('/CREATE TABLE IF NOT EXISTS `\w+` \([\s\S]*?\) ENGINE=InnoDB[^;]*;/',file_get_contents(__DIR__.'/../schema.sql'),$tables);
if(count($tables[0])<20)throw new RuntimeException('D_SCHEMA_REQUIRED');foreach($tables[0] as $ddl)$db->exec($ddl);
$db->exec("INSERT INTO users(name,email,phone_number,password,role,verification_status) VALUES('Synthetic prior','prior@fixture.invalid','09000000000','not-a-live-hash','resident','verified'),('Synthetic pending','pending@fixture.invalid','09000000000','not-a-live-hash','resident','pending')");
$db->exec("INSERT INTO residents(user_id,first_name,last_name,verification_status) VALUES(1,'Synthetic','Prior','verified')");
$db->exec("INSERT INTO document_requests(user_id,resident_id,document_type,purpose,status) VALUES(1,1,'Synthetic document','Synthetic compatibility','released')");
$db->exec("INSERT INTO appointments(user_id,resident_id,reason,appointment_date,start_time,end_time,status) VALUES(1,1,'Synthetic history','2026-11-20','09:00:00','09:30:00','completed')");
$db->exec("INSERT INTO complaints(user_id,resident_id,complaint_text,status) VALUES(1,1,'Synthetic history','resolved')");
$before=RegistrationIntakeA2Fixture::legacySnapshot($db);
foreach(RegistrationIntakeA2Migration::statements() as $ddl)$db->exec($ddl);
$codec=RegistrationIntakeDFixture::codec();$repo=new RegistrationIntakeRepository($db,$codec);$scope=['session_hash'=>hash('sha256','D-OWNED-SYNTHETIC')];
$dto=RegistrationIntakeA2Fixture::draft();$dto->upload_consent=RegistrationIntakeDFixture::ack('upload_ocr');
$draft=$repo->transaction(fn()=>$repo->createDraft($scope['session_hash'],$dto));$id=$draft['intake_id'];
$im=imagecreatetruecolor(800,500);$white=imagecolorallocate($im,255,255,255);imagefill($im,0,0,$white);imagestring($im,5,50,50,'SYNTHETIC TEST DATA - NOT AN ID',imagecolorallocate($im,0,0,0));ob_start();imagepng($im);$bytes=ob_get_clean();imagedestroy($im);
$hash=hash('sha256',$bytes);file_put_contents($root.'/synthetic-hash.txt',$hash);
$owned=IdentityUploadService::store(['bytes'=>$bytes,'mime'=>'image/png','extension'=>'png','hash'=>$hash],'id_verify');
$eid=$repo->transaction(fn()=>$repo->attachEvidence($scope,$id,1,['side'=>'front','storage_reference'=>$owned->reference,'mime'=>'image/png','byte_count'=>strlen($bytes),'content_sha256'=>$hash,'declared_capture_source'=>'gallery']));$owned->retain();
$lease=$repo->transaction(fn()=>$repo->reserveExtraction($scope,$id,1,$eid,bin2hex(random_bytes(16))));
$parsed=RegistrationIntakeOcrParser::parse(RegistrationIntakeDFixture::text(),'synthetic-national-front','national_id',$eid,'front');$parsed['processing_ms']=1;
$repo->transaction(fn()=>$repo->recordExtraction($scope,$id,1,$eid,$lease['operation_id'],$lease['reservation_token'],$parsed));
$gate=new DGate();$service=new RegistrationIntakeReviewService($db,$codec,$gate);$view=$service->view($scope,$id,1);$a=$view['autofill'];
check($view['previous_review_id']===null && !$view['submission_enabled'],'owned fresh view no submission');
check($a['suggested_values']->first_name==='ANA' && !$a['authenticity_verified'],'actual C parser/autofill reused (mocked OCR text)');
$d=(object)((array)$a['suggested_values']+['email'=>'synthetic@fixture.invalid','phone_number'=>'09000000000']);
$request=(object)['intake_id'=>$id,'revision'=>1,'request_id'=>bin2hex(random_bytes(16)),'evidence_id'=>$eid,'extraction_id'=>$a['extraction_id'],'result_sha256'=>$a['result_sha256'],'previous_review_id'=>null,'details'=>$d,'corrections'=>new stdClass(),'information_confirmed'=>true,'submission_consent'=>RegistrationIntakeDFixture::ack('registration_submission')];
$clone=fn()=>unserialize(serialize($request));
$foreign=['session_hash'=>hash('sha256','D-FOREIGN-SYNTHETIC')];
refused(fn()=>$service->view($foreign,$id,1),'INTAKE_NOT_FOUND','cross-owner view');
refused(fn()=>$service->save($foreign,$request),'INTAKE_NOT_FOUND','cross-owner correction');
refused(fn()=>$service->view($scope,$id,2),'INTAKE_STALE_REVISION','stale revision view');
$gate->allowed=false;refused(fn()=>$service->save($scope,$request),'INTAKE_SERVER_CONSENT_REQUIRED','server consent revoked');$gate->allowed=true;
foreach(['evidence_id','extraction_id','result_sha256'] as $field){$r=$clone();$r->$field=str_repeat('f',$field==='result_sha256'?64:32);refused(fn()=>$service->save($scope,$r),'INTAKE_REVIEW_SOURCE_STALE','stale '.$field);}
foreach(['approval_status','verified','provenance','password','otp','recorded_at'] as $field){$r=$clone();$r->$field='SENSITIVE_SENTINEL';refused(fn()=>$service->save($scope,$r),'INTAKE_REVIEW_REQUEST_INVALID','privileged request '.$field);}
foreach(['notice_version','notice_sha256','accepted'] as $field){$r=$clone();$r->submission_consent->$field=$field==='accepted'?false:($field==='notice_sha256'?str_repeat('a',64):'wrong');refused(fn()=>$service->save($scope,$r),'INTAKE_NOTICE_MISMATCH','wrong ack '.$field);}
$r=$clone();$r->submission_consent=RegistrationIntakeDFixture::ack('upload_ocr');refused(fn()=>$service->save($scope,$r),'INTAKE_NOTICE_MISMATCH','separate consent purposes');
$r=$clone();$r->submission_consent->recorded_at='2020-01-01';refused(fn()=>$service->save($scope,$r),'INTAKE_NOTICE_MISMATCH','client timestamp forbidden');
foreach([[],['upload_ocr'=>[]],['upload_ocr'=>['version'=>'x','sha256'=>[],'body'=>'x'],'registration_submission'=>[]]] as $bad){$gate->configured=$bad;refused(fn()=>$service->view($scope,$id,1),'INTAKE_REVIEW_POLICY_UNAVAILABLE','missing or malformed notice');}$gate->configured=null;
$r=$clone();$r->details->first_name='SENSITIVE_SENTINEL';try{$service->save($scope,$r);check(false,'missing correction');}catch(RegistrationIntakeReviewValidationException $e){check(isset($e->errors['corrections.first_name']) && !str_contains(json_encode($e->errors),'SENSITIVE_SENTINEL'),'safe field-level correction failure');}
$r=$clone();$r->information_confirmed=false;refused(fn()=>$service->save($scope,$r),'INTAKE_REVIEW_CONFIRMATION_REQUIRED','explicit confirmation');
// A second connection cannot race an owner-locked review transaction.
$other=RegistrationIntakeDScope::connect();$other->exec('SET SESSION innodb_lock_wait_timeout=1');
$repo->transaction(function()use($repo,$scope,$id,$other,$codec,$gate,$request):void{
 $repo->owned($scope,$id);refused(fn()=>(new RegistrationIntakeReviewService($other,$codec,$gate))->save($scope,$request),'INTAKE_WRITE_CONFLICT','concurrent owner lock serializes corrections');
});
$first=$service->save($scope,$request);check($first['review_recorded'] && !$first['submission_recorded'] && !$first['automatic_activation'],'first immutable review only');
refused(fn()=>$service->save($scope,$request),'INTAKE_REVIEW_ALREADY_RECORDED','same request rejected');
$r=$clone();$r->request_id=bin2hex(random_bytes(16));refused(fn()=>$service->save($scope,$r),'INTAKE_REVIEW_HISTORY_STALE','stale review parent');
$r->previous_review_id=$first['review_id'];refused(fn()=>$service->save($scope,$r),'INTAKE_REVIEW_ACK_DUPLICATE','fresh key identical acknowledgment');
$one=$db->query("SELECT response_schema_json FROM registration_intake_operations WHERE action='review'")->fetchColumn();$body=json_decode($one,true,16,JSON_THROW_ON_ERROR);
check($body['submission_acknowledgment']['purpose']==='registration_submission' && $body['upload_consent_reference']['purpose']==='upload_ocr','separate server receipts');
check($body['submission_acknowledgment']['recorded_at']===$body['information_confirmed_at'] && str_ends_with($body['information_confirmed_at'],'Z'),'server-controlled UTC timestamps');
$r->details->first_name='李';$r->corrections=(object)['first_name'=>(object)['reason'=>'ocr_reading_error','note'=>'Synthetic correction']];
$second=$service->save($scope,$r);check($second['review_id']!==$first['review_id'],'new correction history id');
$latest=$service->view($scope,$id,1);check($latest['reviewed_details']['first_name']==='李' && $latest['previous_review_id']===$second['review_id'],'resume reviewed details explicitly, no source overwrite');
$rows=$db->query("SELECT * FROM registration_intake_operations WHERE action='review' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);$b=json_decode($rows[1]['response_schema_json'],true,16,JSON_THROW_ON_ERROR);
check($rows[0]['response_schema_json']===$one,'original snapshot unchanged');
check($b['previous_review_id']===$first['review_id'] && $b['original_observations']['first_name']['value']==='ANA' && $b['details']['first_name']==='李','parent and original provenance retained');
check($b['changes']===[['field'=>'first_name','previous'=>'ANA','value'=>'李','source_quality'=>'observed']],'exact scoped correction diff');
try{$db->exec("UPDATE registration_intake_operations SET result_code='tampered' WHERE action='review'");check(false,'immutable guard');}catch(PDOException){check(true,'immutable review trigger');}
try{$db->exec("DELETE FROM registration_intake_operations WHERE action='review'");check(false,'delete guard');}catch(PDOException){check(true,'review deletion prohibited');}
// A real database insert failure must roll back, then an ambiguous successful commit must be preserved.
$db->exec("CREATE TRIGGER d_test_fail_insert BEFORE INSERT ON registration_intake_operations FOR EACH ROW BEGIN IF NEW.action='review' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC FAULT'; END IF; END");
$r->request_id=bin2hex(random_bytes(16));$r->previous_review_id=$second['review_id'];$r->details->first_name='Ñ';
refused(fn()=>$service->save($scope,$r),'INTAKE_WRITE_CONFLICT','transaction rollback on SQL failure');
check((int)$db->query("SELECT COUNT(*) FROM registration_intake_operations WHERE action='review'")->fetchColumn()===2,'failed transaction no review residue');$db->exec('DROP TRIGGER d_test_fail_insert');
$uncertain=RegistrationIntakeDScope::connect(DUncertainPDO::class);$s2=new RegistrationIntakeReviewService($uncertain,$codec,$gate);
refused(fn()=>$s2->save($scope,$r),'RECONCILIATION_REQUIRED','commit uncertainty no automatic retry');
check((int)$db->query("SELECT COUNT(*) FROM registration_intake_operations WHERE action='review'")->fetchColumn()===3,'uncertain actual commit preserved');
check(RegistrationIntakeA2Fixture::legacySnapshot($db)===$before,'all prior account and business rows/DDL unchanged');
check((int)$db->query('SELECT COUNT(*) FROM registration_intake_revisions WHERE sealed_at IS NOT NULL OR submitted_at IS NOT NULL')->fetchColumn()===0,'no sealed or submitted revisions');
check((int)$db->query("SELECT COUNT(*) FROM registration_intakes WHERE workflow_state<>'draft'")->fetchColumn()===0,'draft remains pending future verification');
check((int)$db->query("SELECT COUNT(*) FROM registration_intake_operations WHERE response_schema_json LIKE '%password%' OR response_schema_json LIKE '%otp%'")->fetchColumn()===0,'no password or OTP in review ledger');
check(hash_file('sha256',IdentityUploadService::resolve($owned->reference,'id_verify')['path'])===$hash,'original synthetic evidence unchanged');
// Distinct candidate Driver profile uses the same trusted review contract.
$driverScope=['session_hash'=>hash('sha256','D-DRIVER-SYNTHETIC')];$dto=RegistrationIntakeA2Fixture::draft();$dto->upload_consent=RegistrationIntakeDFixture::ack('upload_ocr');$dto->id_type='drivers_license';$dto->profile_id='synthetic-driver-front';
$driver=$repo->transaction(fn()=>$repo->createDraft($driverScope['session_hash'],$dto));
$de=$repo->transaction(fn()=>$repo->attachEvidence($driverScope,$driver['intake_id'],1,['side'=>'front','storage_reference'=>$owned->reference,'mime'=>'image/png','byte_count'=>strlen($bytes),'content_sha256'=>$hash,'declared_capture_source'=>'gallery']));
$lease=$repo->transaction(fn()=>$repo->reserveExtraction($driverScope,$driver['intake_id'],1,$de,bin2hex(random_bytes(16))));
$text="SYNTHETIC DRIVER'S LICENSE - NOT AN ID\nFirst Name: ANA\nLast Name: SAMPLE\nDate of Birth: 1990-01-23\nLicense Number: A01-23-456789\n";
$dp=RegistrationIntakeOcrParser::parse($text,'synthetic-driver-front','drivers_license',$de,'front');$dp['processing_ms']=1;
$repo->transaction(fn()=>$repo->recordExtraction($driverScope,$driver['intake_id'],1,$de,$lease['operation_id'],$lease['reservation_token'],$dp));
$dv=$service->view($driverScope,$driver['intake_id'],1);check(($dv['autofill']['suggested_values']->id_number??null)==='A01-23-456789','candidate driver fields remain distinct from National PCN');
foreach(RegistrationIntakeA2Migration::statements() as $ddl)RegistrationIntakeA2Migration::verifyObject($db,$ddl);check(true,'unchanged A2 tables and triggers');
echo json_encode(['suite'=>'D native DB','checks'=>$checks,'failures'=>$failures,'real_tesseract_executed'=>false,'new_tables'=>0],JSON_THROW_ON_ERROR).PHP_EOL;exit($failures?1:0);

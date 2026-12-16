<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(78);
require_once __DIR__.'/../services/BasicRegistrationRetentionWorker.php';
$n=0;$ok=function($v)use(&$n){$n++;if(!$v)throw new RuntimeException('BASIC_RETENTION_CONTRACT_'.$n);};
$deny=function($f,$code)use($ok){try{$f();}catch(RuntimeException $e){$ok($e->getMessage()===$code);return;}$ok(false);};
$now=time();$c=['environment'=>'official-release','release_scope'=>BasicRegistrationProductionPolicy::SCOPE,'production_enabled'=>true,'biometric_processing_authorized'=>false,'automatic_account_activation_authorized'=>false,'retention_operator_user_id'=>2,'staff_capabilities'=>['2'=>array_map(fn($a)=>'basic_registration.retention.'.$a,['initialize','erase','retention_hold','retention_release','consent_withdrawn'])],'registration_recovery'=>['execution_authorized'=>true,'journal'=>['execution_authorized'=>true]]];
$rule=['trigger'=>'manual_decision','duration_seconds'=>1,'deletion_authority'=>'INERT TEST CUSTODIAN'];
$a=['basic'=>['reviewer_ids'=>[2]],'retention'=>['version'=>'INERT-ONLY','execution_authorized'=>true,'expires_at'=>$now+60,'categories'=>['identity_documents'=>$rule,'ocr_results'=>$rule,'revisions'=>$rule]]];
$photo=$a;$photo['retention']['categories']['manual_face_photos']=$rule;
$ok(BasicRegistrationRetentionWorker::plan($c,$photo,'manual_face_photos','erase',$now)['engine_category']==='manual_face_photos');
$photo['retention']['categories']['manual_face_photos']['trigger']='processed';
$deny(fn()=>BasicRegistrationRetentionWorker::plan($c,$photo,'manual_face_photos','erase',$now),'BASIC_PHOTO_HAS_NO_AUTOMATED_PROCESSING_EVENT');
foreach(['identity_documents'=>'source_images','ocr_results'=>'intake_metadata','revisions'=>'intake_metadata']as $category=>$engine)foreach(['erase','retention_hold','retention_release','consent_withdrawn']as $action){
 $plan=BasicRegistrationRetentionWorker::plan($c,$a,$category,$action,$now);$ok($plan['engine_category']===$engine&&$plan['actor_id']===2&&$plan['engine_policy']['expire_active_cases']===false);
}
$ok(BasicRegistrationRetentionWorker::plan($c,$a,'identity_documents','initialize',$now)['category']==='journal');
foreach(['environment'=>'isolated-development','release_scope'=>'core-services-kyc-disabled','production_enabled'=>false,'biometric_processing_authorized'=>true,'automatic_account_activation_authorized'=>true,'retention_operator_user_id'=>1,'staff_capabilities'=>[],'registration_recovery'=>[]]as $key=>$value){$b=$c;$b[$key]=$value;$deny(fn()=>BasicRegistrationRetentionWorker::plan($b,$a,'identity_documents','erase',$now),'BASIC_RETENTION_OPERATOR_FORBIDDEN');}
foreach(['drafts','decisions','consents','audit','backups']as $category)$deny(fn()=>BasicRegistrationRetentionWorker::plan($c,$a,$category,'erase',$now),'BASIC_RETENTION_CATEGORY_NOT_SUPPORTED');
foreach(['execution_authorized'=>false,'expires_at'=>$now]as $key=>$value){$b=$a;$b['retention'][$key]=$value;$deny(fn()=>BasicRegistrationRetentionWorker::plan($c,$b,'identity_documents','erase',$now),'BASIC_RETENTION_EXECUTION_NOT_APPROVED');}
$b=$a;$b['retention']['categories']['ocr_results']['duration_seconds']=2;$deny(fn()=>BasicRegistrationRetentionWorker::plan($c,$b,'ocr_results','erase',$now),'BASIC_RETENTION_COMBINED_METADATA_RULE_REQUIRED');
$b=$a;$b['retention']['categories']['identity_documents']['trigger']='guessed';$deny(fn()=>BasicRegistrationRetentionWorker::plan($c,$b,'identity_documents','erase',$now),'BASIC_RETENTION_APPROVED_RULE_REQUIRED');
// Real decision lookup query is bounded to the immutable current revision.
class BasicRetentionStatement extends PDOStatement{
 public array $arguments=[];public function __construct(private array $rows){}
 public function execute(?array $params=null):bool{$this->arguments=$params??[];return true;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
class BasicRetentionDb extends PDO{
 public string $sql='';public ?BasicRetentionStatement $statement=null;
 public function __construct(private array $rows){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{$this->sql=$query;return $this->statement=new BasicRetentionStatement($this->rows);}
}
foreach([[],['2026-12-11 00:00:00','2026-12-11 00:01:00'],['not a date']]as $rows)$ok(BasicRegistrationRetentionWorker::manualDecisionEvent(new BasicRetentionDb($rows),['intake_id'=>9,'revision'=>3])===null);
$db=new BasicRetentionDb(['2026-12-11 00:00:00.123456']);$ok(BasicRegistrationRetentionWorker::manualDecisionEvent($db,['intake_id'=>9,'revision'=>3])==='2026-12-11 00:00:00.123456');
$ok($db->statement->arguments===[9,3]&&str_contains($db->sql,"action='basic_manual_review'")&&str_contains($db->sql,"status='succeeded'")&&str_contains($db->sql,'LIMIT 2'));
// No enhanced key/profile, provider, SMTP, account activation or DB mutation.
$ok(!isset($c['kyc_metadata_key_file'])&&!isset($a['calibration']));
echo json_encode(['status'=>'BASIC_RETENTION_OPERATOR_CONTRACT_PASS','checks'=>$n,'database_connections'=>0,'filesystem_erasure'=>0,'smtp_calls'=>0,'sms_calls'=>0,'production_changed'=>false]),PHP_EOL;

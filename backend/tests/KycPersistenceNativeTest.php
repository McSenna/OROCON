<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||count($argv)!==2)exit(2);
require_once __DIR__.'/support/KycSyntheticFixture.php';
require_once __DIR__.'/RegistrationIntakeA2Migration.php';
require_once __DIR__.'/../services/kyc/RegistrationKycPdoStore.php';
require_once __DIR__.'/../services/kyc/RegistrationKycDeletion.php';
require_once __DIR__.'/../services/kyc/RegistrationKycPdoBoundary.php';

final class KycPrivateDatabase implements RegistrationKycDatabaseBoundary{
    public function __construct(private readonly array $c){}
    public function verify(PDO $db):void{
        $r=$db->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir,CURRENT_USER() AS account,@@foreign_key_checks AS fk,@@check_constraint_checks AS ck,@@sql_mode AS mode,@@bind_address AS bind_address')->fetch(PDO::FETCH_ASSOC);
        if($r['db']!=='oroconnect_kyc_development_test'||(int)$r['port']!==$this->c['port']||$r['account']!=='oro_kyc_test@127.0.0.1'
            ||strtolower(str_replace('\\','/',$r['datadir']))!==strtolower($this->c['datadir'])||$r['bind_address']!=='127.0.0.1'
            ||(int)$r['fk']!==1||(int)$r['ck']!==1||!str_contains($r['mode'],'STRICT_ALL_TABLES'))throw new RuntimeException('KYC_TEST_DB_IDENTITY_REFUSED');
    }
}
$path=realpath($argv[1]);$base=realpath(__DIR__.'/../../.test-infrastructure');
if(!$path||!$base||!str_starts_with($path,$base.DIRECTORY_SEPARATOR)||is_link($argv[1]))throw new RuntimeException('KYC_TEST_CONFIG_REFUSED');
$c=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
if(($c['host']??null)!=='127.0.0.1'||!is_int($c['port']??null)||$c['port']<1024||$c['port']===3306||!str_starts_with($c['datadir']??'',str_replace('\\','/',$base).'/'))throw new RuntimeException('KYC_TEST_CONFIG_REFUSED');
$db=new PDO('mysql:host=127.0.0.1;port='.$c['port'].';dbname=oroconnect_kyc_development_test;charset=utf8mb4','oro_kyc_test',$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
$scope=new KycPrivateDatabase($c);$scope->verify($db);$checks=0;$fail=[];
$check=function(bool $ok,string $name)use(&$checks,&$fail){$checks++;if(!$ok)$fail[]=$name;};
$deny=function(callable $work,string $name)use($check){try{$work();$check(false,$name);}catch(Throwable){$check(true,$name);}};
// Exact legacy/A2 CREATE definitions, NO source data, USE or external connection.
if((int)$db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()!==0)throw new RuntimeException('KYC_FRESH_DATABASE_REQUIRED');
$schema=file_get_contents(__DIR__.'/../schema.sql');preg_match_all('/CREATE TABLE IF NOT EXISTS `\w+` \([\s\S]*?\) ENGINE=InnoDB[^;]*;/',$schema,$tables);
if(count($tables[0])<20)throw new RuntimeException('KYC_SCHEMA_EXTRACTION_FAILED');foreach($tables[0] as $sql)$db->exec($sql);
foreach(array_slice(explode('-- @statement',file_get_contents(__DIR__.'/../migrations/20261129_registration_intake_a2.sql')),1) as $sql)$db->exec(trim($sql));
$migration=__DIR__.'/../migrations/20261130_registration_kyc_development.sql';$ddl=array_map('trim',array_slice(explode('-- @statement',file_get_contents($migration)),1));
foreach($ddl as $sql){$db->exec($sql);RegistrationIntakeA2Migration::verifyObject($db,$sql);}$check(count($ddl)===6,'three additive tables/three preservation triggers');
foreach($ddl as $sql)RegistrationIntakeA2Migration::verifyObject($db,$sql);$check(true,'repeat migration verifies exact existing definitions');
$db->exec("INSERT INTO users(id,name,email,phone_number,password,role,verification_status) VALUES(1,'Synthetic prior','prior@fixture.invalid','09000000000','not-real','resident','verified'),(2,'Synthetic staff','staff@fixture.invalid','09000000000','not-real','admin','verified'),(4,'Synthetic pending','pending@fixture.invalid','09000000000','not-real','resident','pending')");
$db->exec("INSERT INTO face_verification_logs(id,user_id,verification_status) VALUES(1,4,'pending')");
$id=str_repeat('a',32);$ev=str_repeat('b',32);$now='2026-11-30 00:00:00.000000';
$q=$db->prepare("INSERT INTO registration_intakes(public_id,user_id,verification_log_id,workflow_state,current_revision,created_at,updated_at,initial_draft_expires_at,field_policy_version,profile_policy_version,create_request_key_hash,create_payload_hash) VALUES(?,4,1,'awaiting_biometrics',1,?,?,?,'synthetic-field','synthetic-profile',UNHEX(?),UNHEX(?))");$q->execute([$id,$now,$now,$now,str_repeat('c',64),str_repeat('d',64)]);
$case=(int)$db->lastInsertId();$q=$db->prepare("INSERT INTO registration_intake_revisions(intake_id,revision,profile_id,id_type,draft_expires_at,created_at,upload_consent_json,parser_version,field_policy_version) VALUES(?,1,'synthetic-national-front','national_id',?,?,'{}','synthetic-parser','synthetic-field')");$q->execute([$case,$now,$now]);$rev=(int)$db->lastInsertId();
$boundary=new KycSyntheticBoundary();$hash=$boundary->context['id_evidence_sha256'];
$q=$db->prepare("INSERT INTO registration_intake_evidence(public_id,revision_id,side,storage_reference,mime,byte_count,content_sha256,declared_capture_source,created_at) VALUES(?,?,'front',?,'image/png',68,UNHEX(?),'camera',?)");$q->execute([$ev,$rev,'uploads/id_verify/'.str_repeat('f',64).'.png',$hash,$now]);
$before=$db->query('SELECT id,name,email,password,verification_status FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$notices=[];foreach(RegistrationKycService::PURPOSES as $p)$notices[$p]=$boundary->notice($p);
$memory=$boundary;$boundary=new RegistrationKycPdoBoundary($db,$scope,4,['mode'=>'synthetic','synthetic_authorized'=>true,'notices'=>$notices],
    null,fn($user,$attempt,$evidence)=>$memory->ownedCapture($user,$attempt,$evidence));
$codec=new RegistrationKycEvidenceEnvelope(hex2bin($c['test_key']),'private-test-key');$store=new RegistrationKycPdoStore($db,$codec,$scope);$service=new RegistrationKycService($boundary,$store);$acks=[];
foreach(RegistrationKycService::PURPOSES as $p){$n=$boundary->notice($p);$acks[$p]=['notice_version'=>$n['version'],'notice_sha256'=>$n['sha256'],'accepted'=>true];}
$request=['intake_id'=>$id,'request_id'=>str_repeat('e',32),'consents'=>$acks];$start=$service->begin(4,$request);$attempt=$start['attempt_id'];
$check((int)$db->query('SELECT COUNT(*) FROM registration_kyc_attempts')->fetchColumn()===1,'attempt committed');
$check((int)$db->query('SELECT COUNT(*) FROM registration_kyc_audit')->fetchColumn()===1,'audit atomic with commit');
$payload=$db->query('SELECT payload_envelope FROM registration_kyc_attempts')->fetchColumn();$check(!str_contains($payload,'facial_capture')&&!str_contains($payload,$start['challenge_nonce']),'consent and nonce hashes encrypted at rest');
$other=new RegistrationKycPdoStore($db,$codec,$scope);$persisted=$other->transaction(fn()=>$other->find($attempt));$check($persisted['attempt_id']===$attempt&&abs($persisted['consents']['facial_capture']['recorded_at']-time())<5,'durable new store reload and server consent time');
$deny(fn()=>$service->begin(4,$request),'duplicate attempt rejected');$deny(fn()=>$service->status(5,$attempt),'wrong owner rejected');
$count=(int)$db->query('SELECT COUNT(*) FROM registration_kyc_audit')->fetchColumn();
$deny(fn()=>$store->transaction(function()use($store,$attempt){$r=$store->find($attempt);$r['state']='cancelled';$r['version']++;$r['events'][]=['type'=>'cancelled','actor_id'=>4,'recorded_at'=>1796000001];$store->replace($r,1);throw new RuntimeException('SYNTHETIC_ROLLBACK');}),'transaction rollback exercised');
$after=$store->transaction(fn()=>$store->find($attempt));$check($after['version']===1&&$after['state']==='capture_pending'&&(int)$db->query('SELECT COUNT(*) FROM registration_kyc_audit')->fetchColumn()===$count,'rollback preserves both attempt and audit');
$request2=['attempt_id'=>$attempt,'request_id'=>str_repeat('f',32),'challenge_nonce'=>$start['challenge_nonce'],'capture_evidence_id'=>str_repeat('c',32)];$service->submitCapture(4,$request2);
$check($service->status(4,$attempt)['state']==='manual_review_required','durable capture remains manual');
$deny(fn()=>$store->transaction(fn()=>$store->replace($persisted,1)),'stale worker version rejected');
$second=new PDO('mysql:host=127.0.0.1;port='.$c['port'].';dbname=oroconnect_kyc_development_test;charset=utf8mb4','oro_kyc_test',$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$scope->verify($second);$second->exec('SET SESSION innodb_lock_wait_timeout=1');
$store->transaction(function()use($store,$attempt,$second,$check){$store->find($attempt);$second->beginTransaction();
    try{$q=$second->prepare('SELECT attempt_id FROM registration_kyc_attempts WHERE attempt_id=? FOR UPDATE');$q->execute([$attempt]);$check(false,'concurrent worker blocked by row lock');}
    catch(PDOException $e){$check(($e->errorInfo[1]??null)===1205,'concurrent worker blocked by row lock');}
    finally{$second->rollBack();}});
$staffBoundary=new RegistrationKycPdoBoundary($db,$scope,2,['mode'=>'synthetic','synthetic_authorized'=>true,'notices'=>$notices,'manual_review_authorized'=>true]);
$reviewer=new RegistrationKycService($staffBoundary,$store);
$deny(fn()=>$staffBoundary->ownedPendingIntake(4,$id),'staff review permission does not impersonate applicant');
$deny(fn()=>$reviewer->recordManualReview(2,['attempt_id'=>$attempt,'expected_version'=>2,'outcome'=>'approved','reason'=>'uncertain_evidence']),'manual approval is not a KYC outcome');
$reviewed=$reviewer->recordManualReview(2,['attempt_id'=>$attempt,'expected_version'=>2,'outcome'=>'in_person_review_pending','reason'=>'uncertain_evidence']);
$check($reviewed['state']==='manual_review_pending'&&$reviewed['automatic_activation']===false,'authorized durable staff task remains pending');
$deny(fn()=>$db->exec("UPDATE registration_kyc_audit SET event_code='tampered'"),'audit update denied');
$deny(fn()=>$db->exec('DELETE FROM registration_kyc_audit'),'audit delete denied');$deny(fn()=>$db->exec('DELETE FROM registration_kyc_attempts'),'attempt deletion denied');
$check($before===$db->query('SELECT id,name,email,password,verification_status FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'all seeded existing/pending users unchanged');
$check((int)$db->query("SELECT COUNT(*) FROM users WHERE verification_status='pending'")->fetchColumn()===1,'no account activation');
$check((int)$db->query('SELECT COUNT(*) FROM registration_intakes')->fetchColumn()===1,'same A2 intake, no duplicate workflow');
$deny(fn()=>(new RegistrationKycDeletion($db,$scope))->request(2,$attempt,str_repeat('d',32),'unapproved'),'deletion denies without authorization');
final class SyntheticDeletion implements RegistrationKycDeletionAuthorization{
    public bool $absent=false;public bool $authorized=true;
    public function authorize(int $actor,string $attempt,string $evidence,string $policy):void{if($actor!==2||!$this->authorized||$policy!=='synthetic-deletion-only')throw new RuntimeException('DELETION_DENIED');}
    public function eraseOwnedDerivative(string $a,string $e):void{$this->absent=true;}
    public function derivativeAbsent(string $a,string $e):bool{return $this->absent;}
    public function now():int{return 1796000002;}
}
$auth=new SyntheticDeletion();$delete=new RegistrationKycDeletion($db,$scope,$auth);$deletion=$delete->request(2,$attempt,str_repeat('d',32),'synthetic-deletion-only');
$deny(fn()=>$delete->execute(4,$deletion),'unauthorized delete worker rejected');$done=$delete->execute(2,$deletion);$check($done['state']==='deleted','authorized synthetic derivative deletion committed');
$deny(fn()=>$delete->execute(2,$deletion),'deletion replay denied');$check((int)$db->query('SELECT COUNT(*) FROM registration_intake_evidence')->fetchColumn()===1,'original ID evidence preserved');
echo json_encode(['suite'=>'KYC native disposable MariaDB','checks'=>$checks,'failures'=>$fail,'users'=>3,'intakes'=>1,'attempts'=>1,'real_biometric_data'=>false,'provider_calls'=>0],JSON_PRETTY_PRINT).PHP_EOL;exit($fail?1:0);

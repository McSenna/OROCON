<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/support/KycSyntheticFixture.php';
require_once __DIR__.'/../services/local/LocalKycAssessment.php';
require_once __DIR__.'/../services/local/LocalOroBot.php';
require_once __DIR__.'/../services/local/LocalStaffApproval.php';
$checks=0;
function ok(bool $v,string $label):void{global $checks;$checks++;if(!$v)throw new RuntimeException('FAIL '.$label);}
function denied(callable $f,string $label):void{try{$f();}catch(Throwable){ok(true,$label);return;}ok(false,$label);}
function fx():array{
    $b=new KycSyntheticBoundary();$s=new KycMemoryStore();$k=new RegistrationKycService($b,$s);$consents=[];
    foreach(RegistrationKycService::PURPOSES as $p){$n=$b->notice($p);$consents[$p]=['notice_version'=>$n['version'],'notice_sha256'=>$n['sha256'],'accepted'=>true];}
    $start=$k->begin(4,['intake_id'=>$b->context['intake_id'],'request_id'=>str_repeat('d',32),'consents'=>$consents]);
    return [$b,$s,['attempt_id'=>$start['attempt_id'],'request_id'=>str_repeat('e',32),'challenge_nonce'=>$start['challenge_nonce'],'capture_evidence_id'=>str_repeat('c',32),'expected_version'=>1]];
}
function inputs():array{return ['synthetic_only'=>true,'original_document_sha256'=>hash('sha256','FICTIONAL ID PLACEHOLDER, NO FACE'),'document_bytes'=>'FICTIONAL ID PLACEHOLDER, NO FACE','selfie_bytes'=>'SYNTHETIC NON-BIOMETRIC CAPTURE PLACEHOLDER','portrait_box'=>[0,0,1,1]];}
function worker(array $j):array{return ['schema'=>'oroconnect.local-assessment.v1','job_id'=>$j['job_id'],'context_sha256'=>$j['context_sha256'],'document_sha256'=>$j['document_sha256'],'selfie_sha256'=>$j['selfie_sha256'],'engine'=>'opencv-yunet-sface','model_hashes'=>['yunet'=>str_repeat('1',64),'sface'=>str_repeat('2',64)],'comparison'=>['metric'=>'cosine_similarity','value'=>0.1,'calibrated'=>false],'pad'=>['status'=>'not_performed','reason'=>'validated_pad_model_not_configured'],'biometric_verified'=>false,'automatic_activation'=>false,'registration_status'=>'pending','synthetic_only'=>true];}
// Test-only SQLite store: shares exactly the same transaction with account writes.
// It is NOT a replacement for the preserved native MariaDB adapter.
final class SqliteLocalStore implements RegistrationKycStore{
    public array $rows=[];public bool $fault=false;
    public function __construct(private PDO $db){}
    public function transaction(callable $work):mixed{$old=$this->rows;$this->db->beginTransaction();try{$v=$work();$this->db->commit();return $v;}catch(Throwable $e){$this->db->rollBack();$this->rows=$old;throw $e;}}
    public function findForIntake(string $id):?array{foreach($this->rows as $r)if($r['context']['intake_id']===$id)return $r;return null;}
    public function find(string $id):?array{return $this->rows[$id]??null;}
    public function insert(array $r):void{$this->rows[$r['attempt_id']]=$r;}
    public function replace(array $r,int $v):void{if($this->fault||$this->rows[$r['attempt_id']]['version']!==$v)throw new RuntimeException('SYNTHETIC_CAS');$this->rows[$r['attempt_id']]=$r;}
}
final class FictionalStaffAuthority implements LocalStaffApprovalAuthority{
    public array $patch=[];public bool $allow=true;
    public function now():int{return 1796000000;}
    public function verify(PDO $db):void{$this->assertSyntheticDatabase($db);}
    public function assertSyntheticDatabase(PDO $db):void{if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite'||$db->query('PRAGMA database_list')->fetch(PDO::FETCH_ASSOC)['file']!=='')throw new RuntimeException('NOT_DISPOSABLE_MEMORY');}
    public function authorizeReviewer(PDO $db,int $actor):void{if(!$this->allow||$actor!==2)throw new RuntimeException('NO_STAFF_CAPABILITY');}
    public function facts(PDO $db,array $i,array $a):array{return array_replace(array_fill_keys(['fictional_account','fields_valid','otp_verified','consent_current','evidence_integrity_valid','profile_approved','document_checked','eligibility_checked','duplicate_clear','current_snapshot_matches'],true),$this->patch);}
}
function staffFx():array{
    $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT,auth_version INTEGER);
      CREATE TABLE residents(id INTEGER PRIMARY KEY,user_id INTEGER UNIQUE,verification_status TEXT);
      CREATE TABLE registration_intakes(id INTEGER PRIMARY KEY,public_id TEXT UNIQUE,user_id INTEGER,current_revision INTEGER,owner_session_hash TEXT,workflow_state TEXT);
      CREATE TABLE registration_intake_revisions(intake_id INTEGER,revision INTEGER,sealed_at TEXT,submitted_at TEXT,information_confirmed_at TEXT,PRIMARY KEY(intake_id,revision));
      CREATE TABLE registration_intake_operations(id INTEGER PRIMARY KEY,intake_id INTEGER,revision INTEGER,action TEXT,request_key_hash BLOB,payload_hash BLOB,status TEXT,started_at TEXT,completed_at TEXT,result_code TEXT,response_schema_json TEXT,UNIQUE(intake_id,action,request_key_hash));
      INSERT INTO users VALUES(2,'admin','verified',1),(4,'resident','pending',1);
      INSERT INTO residents VALUES(4,4,'pending');
      INSERT INTO registration_intakes VALUES(1,'".str_repeat('a',32)."',4,1,NULL,'awaiting_biometrics');
      INSERT INTO registration_intake_revisions VALUES(1,1,'synthetic','synthetic','synthetic');
      INSERT INTO registration_intake_operations(intake_id,revision,action,status) VALUES(1,1,'submit','succeeded');");
    [$b,$memory,$r]=fx();$row=$memory->rows[$r['attempt_id']];$row['state']='manual_review_required';$row['version']=3;
    $s=new SqliteLocalStore($db);$s->rows[$row['attempt_id']]=$row;$auth=new FictionalStaffAuthority();
    $request=['intake_id'=>str_repeat('a',32),'attempt_id'=>$row['attempt_id'],'request_id'=>str_repeat('f',32),'expected_version'=>3,'decision'=>'approve','reason_code'=>'documents_and_residency_checked'];
    $policy=['enabled'=>true,'synthetic_only'=>true,'production_enabled'=>false,'version'=>'SYNTHETIC-ONLY-v1','expires_at'=>$auth->now()+60];
    return [$db,$s,$auth,$request,$policy];
}
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-local-unit-'.bin2hex(random_bytes(8));
if(!mkdir($dir,0700))throw new RuntimeException('TEST_PRIVATE_DIRECTORY');
// Synthetic custody and memory probes ONLY; never used for a running service.
$guard=new LocalAiJobGuard($dir,fn()=>2048,fn()=>true);
try{
    ok($guard->run(512,fn()=>42)===42,'guard executes admitted work');
    denied(fn()=>$guard->run(511,fn()=>null),'cannot lower policy');
    denied(fn()=>(new LocalAiJobGuard($dir,fn()=>511,fn()=>true))->run(512,fn()=>null),'low memory');
    $lock=fopen($dir.DIRECTORY_SEPARATOR.'local-ai.job.lock','r+b');flock($lock,LOCK_EX);
    denied(fn()=>$guard->run(512,fn()=>null),'one inference at a time');flock($lock,LOCK_UN);fclose($lock);
    $envelope=['request'=>['topics'=>['appointments'],'intent'=>'workflow','language'=>'english'],'facts'=>[['topic'=>'appointments','text'=>'SYNTHETIC public appointment guide','reference'=>'SYNTHETIC']]];
    $calls=0;$languages=[];
    $transport=function($url,$body)use(&$calls,&$languages){
        if($url===LocalQwenProvider::TAGS_URL){ok($body===null,'model admission is GET-only');return json_encode(['models'=>[['name'=>LocalQwenProvider::MODEL,'digest'=>str_repeat('a',64)]]]);}
        $calls++;$v=json_decode($body,true);ok($url===LocalQwenProvider::URL&&$v['model']==='qwen3:0.6b','fixed loopback and model');ok($v['think']===false&&$v['keep_alive']===0&&$v['options']['num_ctx']===2048,'bounded non-thinking context unload');$pub=json_decode($v['messages'][1]['content'],true);$languages[]=$pub['request']['language'];ok(!str_contains($body,'SECRET-MARKER'),'raw user input excluded');$sentences=['english'=>'Use the appointment screen.','filipino'=>'Buksan ang appointment screen.','mixed_english_filipino'=>'Buksan ang appointment screen.','bicolano'=>'Gamiton an appointment screen.'];return json_encode(['model'=>LocalQwenProvider::MODEL,'done'=>true,'done_reason'=>'stop','message'=>['role'=>'assistant','content'=>json_encode(['explanation'=>$sentences[$pub['request']['language']],'source_indexes'=>[0]],JSON_UNESCAPED_SLASHES)]]);};
    $provider=new LocalQwenProvider($guard,true,$transport,str_repeat('a',64));
    foreach(['english','filipino','bicolano']as $lang){$e=$envelope;$e['request']['language']=$lang;ok($provider($e)['source_indexes']===[0],'language contract '.$lang);}
    denied(fn()=>(new LocalQwenProvider($guard))($envelope),'provider disabled by default');
    denied(fn()=>(new LocalQwenProvider($guard,true,$transport))($envelope),'mutable model tag without digest denied');
    $before=$calls;denied(fn()=>(new LocalQwenProvider($guard,true,$transport,str_repeat('b',64)))($envelope),'wrong local model digest');ok($calls===$before,'pin failure never starts inference');
    denied(fn()=>$provider($envelope+['raw_question'=>'secret']),'unknown envelope');
    $fee=fn()=>['amount_centavos'=>0,'currency'=>'PHP','id'=>'SYNTHETIC'];
    foreach(['appointment SECRET-MARKER','paano appointment','Marhay na aldaw, iskedyul nin appointment']as $q){$r=(new LocalOroBot(Closure::fromCallable($provider)))->chat($q,$fee);ok($r['provider_used'],'synthetic response accepted, not real model fluency');}
    ok(in_array('bicolano',$languages,true),'Bicol descriptor reaches port');
    $r=(new LocalOroBot())->chat('appointment',$fee);ok(!$r['provider_used']&&$r['mode']==='approved_guide','no-runtime honest guide fallback');
    $n=$calls;$r=(new LocalOroBot(Closure::fromCallable($provider)))->chat('appointment name@example.invalid',$fee);ok($r['mode']==='privacy_blocked'&&$calls===$n,'PII blocked before inference');
    foreach(['not json','{"model":"wrong"}',str_repeat('x',16385)]as $raw){$bad=new LocalQwenProvider($guard,true,fn($url)=>$url===LocalQwenProvider::TAGS_URL?json_encode(['models'=>[['name'=>LocalQwenProvider::MODEL,'digest'=>str_repeat('a',64)]]]):$raw,str_repeat('a',64));$r=(new LocalOroBot(Closure::fromCallable($bad)))->chat('appointment',$fee);ok(!$r['provider_used'],'bad response guide fallback');}
    $text='SYNTHETIC PUBLIC CORPUS';$entry=['approved'=>true,'workflow_contract'=>'oroconnect-public-workflows.20261205','service'=>'barangay_services','text'=>$text,'version'=>'synthetic-v1','source_ref'=>'SYNTHETIC','sha256'=>hash('sha256',$text),'keywords'=>['office']];
    $r=(new LocalOroBot(null,null,null,[$entry]))->chat('office',$fee);ok(str_contains($r['answer'],$text),'existing corpus validator reused');
    [$b,$s,$r]=fx();$calls=0;$service=new LocalKycAssessment($b,$s,fn()=>inputs(),function($j)use(&$calls){$calls++;return worker($j);},$guard);
    $out=$service->assess(4,$r);ok($out['comparison_recorded']&&$out['state']==='manual_review_required'&&!$out['biometric_verified']&&!$out['automatic_activation'],'advisory score cannot approve');
    ok(!isset($out['comparison'])&&!str_contains(json_encode($out),'0.1'),'private score not exposed');
    denied(fn()=>$service->assess(4,$r),'consumed attempt replay');ok($calls===1,'worker called once');
    [$b,$s,$r]=fx();$normalized='SERVER NORMALIZED FICTIONAL IMAGE';$receivedHash=null;
    $service=new LocalKycAssessment($b,$s,fn()=>array_replace(inputs(),['document_bytes'=>$normalized,'normalized_document_sha256'=>hash('sha256',$normalized)]),function($j)use(&$receivedHash){$receivedHash=$j['document_sha256'];return worker($j);},$guard);
    $out=$service->assess(4,$r);ok($out['comparison_recorded']&&$receivedHash===hash('sha256',$normalized),'owned normalized inference digest differs from sealed original');
    foreach(['normalized_document_sha256','original_document_sha256']as $badDigest){
        [$b,$s,$r]=fx();$invoked=false;
        $service=new LocalKycAssessment($b,$s,fn()=>array_replace(inputs(),['document_bytes'=>$normalized,'normalized_document_sha256'=>hash('sha256',$normalized),$badDigest=>str_repeat('0',64)]),function($j)use(&$invoked){$invoked=true;return worker($j);},$guard);
        $out=$service->assess(4,$r);ok(!$out['comparison_recorded']&&!$invoked,'each independent document binding remains enforced '.$badDigest);
    }
    foreach(['cross_owner','nonce','stale','consent','privileged']as $kind){[$b,$s,$r]=fx();if($kind==='cross_owner')$b->captureOverrides=['user_id'=>5];if($kind==='nonce')$r['challenge_nonce']=str_repeat('0',64);if($kind==='stale')$r['expected_version']=9;if($kind==='consent')$b->noticeOverrides['facial_capture']=['version'=>'changed','sha256'=>str_repeat('0',64)];if($kind==='privileged')$r['verified']=true;$service=new LocalKycAssessment($b,$s,fn()=>inputs(),fn()=>throw new RuntimeException('MUST_NOT_RUN'),$guard);denied(fn()=>$service->assess(4,$r),'pre-worker denied '.$kind);ok($s->rows[$r['attempt_id']]['state']==='capture_pending','no reserve on rejection');}
    foreach(['bad_document','bad_selfie','worker_error','nan','fake_pad','activation','binding','extra']as $kind){[$b,$s,$r]=fx();$service=new LocalKycAssessment($b,$s,function()use($kind){$v=inputs();if($kind==='bad_document')$v['document_bytes']='OTHER';if($kind==='bad_selfie')$v['selfie_bytes']='OTHER';return $v;},function($j)use($kind){if($kind==='worker_error')throw new RuntimeException('PRIVATE PATH');$v=worker($j);if($kind==='nan')$v['comparison']['value']=NAN;if($kind==='fake_pad')$v['pad']['status']='passed';if($kind==='activation')$v['automatic_activation']=true;if($kind==='binding')$v['job_id']=str_repeat('0',32);if($kind==='extra')$v['approved']=true;return $v;},$guard);$out=$service->assess(4,$r);ok(!$out['comparison_recorded']&&$out['registration_status']==='pending','unsafe/failed worker stays pending '.$kind);ok($s->rows[$r['attempt_id']]['assessment']===null,'no invented score '.$kind);}
    [$b,$s,$r]=fx();$s->fault='audit';denied(fn()=>(new LocalKycAssessment($b,$s,fn()=>inputs(),fn($j)=>worker($j),$guard))->assess(4,$r),'reserve transaction fault');ok($s->rows[$r['attempt_id']]['state']==='capture_pending','reservation rollback');
    [$db,$s,$a,$r,$p]=staffFx();$staff=new LocalStaffApproval($db,$s,$a,$p);$receipt=$staff->decide(2,$r);
    ok($receipt['registration_status']==='verified'&&!$receipt['automatic_activation']&&!$receipt['biometric_verified'],'explicit synthetic staff decision only');
    ok($db->query('SELECT auth_version FROM users WHERE id=4')->fetchColumn()===2,'fresh-login session version increment');
    ok($db->query("SELECT verification_status FROM residents WHERE id=4")->fetchColumn()==='verified','resident and account consistent');
    ok($staff->decide(2,$r)['replayed']===true&&$db->query('SELECT auth_version FROM users WHERE id=4')->fetchColumn()===2,'idempotent decision no duplicate activation');
    $bad=$r;$bad['request_id']=str_repeat('0',32);denied(fn()=>$staff->decide(2,$bad),'replay conflict');
    foreach(['default_off','staff','version','otp','consent','evidence','profile','document','eligibility','duplicate','unsealed','submission','rollback','privileged']as $kind){[$db,$s,$a,$r,$p]=staffFx();if($kind==='default_off')$p=[];if($kind==='staff')$a->allow=false;if($kind==='version')$r['expected_version']=2;foreach(['otp'=>'otp_verified','consent'=>'consent_current','evidence'=>'evidence_integrity_valid','profile'=>'profile_approved','document'=>'document_checked','eligibility'=>'eligibility_checked','duplicate'=>'duplicate_clear']as $label=>$key)if($kind===$label)$a->patch[$key]=false;if($kind==='unsealed')$db->exec('UPDATE registration_intake_revisions SET sealed_at=NULL');if($kind==='submission')$db->exec('DELETE FROM registration_intake_operations');if($kind==='rollback')$s->fault=true;if($kind==='privileged')$r['biometric_verified']=true;$staff=new LocalStaffApproval($db,$s,$a,$p);denied(fn()=>$staff->decide(2,$r),'staff guard '.$kind);ok($db->query('SELECT verification_status FROM users WHERE id=4')->fetchColumn()==='pending','failed decision preserves account '.$kind);ok($db->query('SELECT auth_version FROM users WHERE id=4')->fetchColumn()===1,'failed decision preserves sessions '.$kind);}
    [$db,$s,$a,$r,$p]=staffFx();$a->patch=['document_checked'=>false,'eligibility_checked'=>false];$r['decision']='keep_pending';$r['reason_code']='unable_to_assess';$out=(new LocalStaffApproval($db,$s,$a,$p))->decide(2,$r);ok($out['registration_status']==='pending','uncertain review can remain pending without fabricated successful checks');
    foreach(['approve','reject']as $decision){
        [$db,$s,$a,$r,$p]=staffFx();$db->exec('UPDATE users SET auth_version=0 WHERE id=4');
        $r['decision']=$decision;$r['reason_code']=$decision==='approve'?'documents_and_residency_checked':'identity_mismatch';
        $staff=new LocalStaffApproval($db,$s,$a,$p);$out=$staff->decide(2,$r);$expected=$decision==='approve'?'verified':'rejected';
        ok($out['registration_status']===$expected&&!$out['automatic_activation']&&!$out['biometric_verified'],'manual '.$decision.' is not an automated facial verdict');
        ok($db->query('SELECT auth_version FROM users WHERE id=4')->fetchColumn()===1,'legitimate per-account review revokes epoch zero once');
        ok($db->query('SELECT verification_status FROM residents WHERE id=4')->fetchColumn()===$expected,'linked resident '.$decision.' is atomic');
        ok($staff->decide(2,$r)['replayed']&&$db->query('SELECT auth_version FROM users WHERE id=4')->fetchColumn()===1,'manual '.$decision.' replay has no duplicate mutation');
        ok($db->query('SELECT COUNT(*) FROM users')->fetchColumn()===2,'manual review deletes no account');
    }
    [$db,$s,$a,$r,$p]=staffFx();$r['decision']='reject';$r['reason_code']='documents_and_residency_checked';
    denied(fn()=>(new LocalStaffApproval($db,$s,$a,$p))->decide(2,$r),'rejection requires an explicit rejection reason');
    ok($db->query('SELECT verification_status FROM users WHERE id=4')->fetchColumn()==='pending','invalid rejection preserves account');
    [$db,$s,$a,$r,$p]=staffFx();$db->prepare('UPDATE users SET auth_version=? WHERE id=4')->execute([CredentialVersion::MAX]);
    denied(fn()=>(new LocalStaffApproval($db,$s,$a,$p))->decide(2,$r),'unrepresentable/exhausted epoch cannot overflow through staff review');
    ok($db->query('SELECT verification_status FROM users WHERE id=4')->fetchColumn()==='pending','exhausted review never partially activates');
    echo json_encode(['status'=>'PASS','checks'=>$checks,'sqlite'=>'disposable :memory: only','mariadb'=>'NOT TESTED','model_inference'=>'NOT TESTED; injected transport and comparison fixtures','live_network_calls'=>0,'live_biometrics'=>0]),PHP_EOL;
}finally{$path=$dir.DIRECTORY_SEPARATOR.'local-ai.job.lock';if(is_file($path))unlink($path);rmdir($dir);}

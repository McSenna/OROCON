<?php
declare(strict_types=1);
/** Native lab driver. CLI + verified random disposable schema + FICTIONAL ONLY.
 * Never configured for main XAMPP, production or a retired acceptance database.
 */
if(PHP_SAPI!=='cli'||count($argv)<2)exit(2);
require_once __DIR__.'/../backend/integration/Profile.php';
require_once __DIR__.'/../backend/integration/Authorization.php';
require_once __DIR__.'/../backend/services/kyc/RegistrationSyntheticRuntime.php';
require_once __DIR__.'/../backend/services/RegistrationIntakeCorrections.php';
require_once __DIR__.'/../backend/services/RegistrationRetention.php';
try{
    $phase='RUNTIME_ADMISSION';
    $c=Module01AProfile::config();if($c['environment']!=='isolated-development'||$c['provider_dispatch_enabled']!==false||$c['mail_transport']!=='fake')throw new RuntimeException('NATIVE_SYNTHETIC_ONLY');
    $db=Module01AProfile::db();$root=$c['private_root'];$mode=$argv[1];
    if($mode==='setup'){require __DIR__.'/../backend/integration/tests/Setup.php';exit;}
    if((int)$db->query("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@fixture.invalid'")->fetchColumn()!==0)throw new RuntimeException('NATIVE_FICTIONAL_ACCOUNTS_REQUIRED');
    // Native private-storage context: after DB and fictional-account admission.
    if(defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE!==true)throw new RuntimeException('NATIVE_STORAGE_CONTEXT_CONFLICT');
    if(!defined('OROCONNECT_UNIFIED_ACTIVE'))define('OROCONNECT_UNIFIED_ACTIVE',true);
    if(oroconnect_uploads_root()!==realpath($root.DIRECTORY_SEPARATOR.'private-images'))throw new RuntimeException('NATIVE_STORAGE_CONTEXT_REQUIRED');
    // End native private-storage context.
    if($mode==='counts'){
        $out=[];foreach(['users','residents','registration_intakes','registration_intake_revisions','registration_intake_evidence','registration_intake_operations','registration_kyc_attempts']as $table)$out[$table]=(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
        $out['pending_accounts']=(int)$db->query("SELECT COUNT(*) FROM users WHERE verification_status='pending'")->fetchColumn();
        $out['approval_receipts']=(int)$db->query("SELECT COUNT(*) FROM registration_intake_operations WHERE action='auto_approve'")->fetchColumn();
        $out['case_states']=$db->query('SELECT public_id,current_revision,workflow_state,user_id FROM registration_intakes ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($out),PHP_EOL;exit;
    }
    if($mode==='rollback'){
        $before=$db->query('SELECT name FROM users WHERE id=1')->fetchColumn();$repo=new RegistrationIntakeRepository($db,RegistrationIntakeDFixture::codec());
        try{$repo->transaction(function()use($db):void{$db->exec("UPDATE users SET name='FICTIONAL ROLLBACK SENTINEL' WHERE id=1");throw new RuntimeException('EXPECTED_ROLLBACK');});}catch(RegistrationIntakePersistenceException $e){throw $e;}catch(RuntimeException $e){if($e->getMessage()!=='EXPECTED_ROLLBACK')throw $e;}
        if($before!==$db->query('SELECT name FROM users WHERE id=1')->fetchColumn())throw new RuntimeException('ROLLBACK_FAILED');
        echo '{"status":"PASS","actual_mariadb_rollback":true}',PHP_EOL;exit;
    }
    if($mode==='services'){require __DIR__.'/unified-services-native.php';exit;}
    $id=$argv[2]??'';RegistrationIntakePersistenceData::hex($id,32);
    $q=$db->prepare('SELECT user_id,current_revision,verification_log_id FROM registration_intakes WHERE public_id=?');$q->execute([$id]);$case=$q->fetch(PDO::FETCH_ASSOC);
    if(!$case)throw new RuntimeException('NATIVE_OWNED_CASE_REQUIRED');$owner=(int)$case['user_id'];
    if($mode==='case-proof'){
        $q=$db->prepare('SELECT u.id,(SELECT r.id FROM residents r WHERE r.user_id=u.id LIMIT 1) AS resident_id,u.password,u.verification_status FROM users u WHERE u.id=?');$q->execute([$owner]);$u=$q->fetch(PDO::FETCH_ASSOC);
        $count=function(string $sql,array $params)use($db):int{$q=$db->prepare($sql);$q->execute($params);return (int)$q->fetchColumn();};
        echo json_encode(['user_id'=>(int)$u['id'],'resident_id'=>$u['resident_id']===null?null:(int)$u['resident_id'],'password_sha256'=>hash('sha256',$u['password']),
            'revision'=>(int)$case['current_revision'],'status'=>$u['verification_status'],'legacy_snapshots'=>$count('SELECT COUNT(*) FROM registration_submissions WHERE user_id=?',[$owner]),
            'submit_receipts'=>$count("SELECT COUNT(*) FROM registration_intake_operations o JOIN registration_intakes i ON i.id=o.intake_id WHERE i.public_id=? AND o.action='submit'",[$id]),
            'approval_receipts'=>$count("SELECT COUNT(*) FROM registration_intake_operations o JOIN registration_intakes i ON i.id=o.intake_id WHERE i.public_id=? AND o.action='auto_approve'",[$id])]),PHP_EOL;exit;
    }
    if($mode==='request-correction'){
        $service=new RegistrationIntakeCorrections($db,RegistrationIntakeDFixture::codec(),new Module01AAuthorization(),static function(int $actor)use($c):void{if(!in_array($actor,$c['synthetic_reviewer_ids'],true))throw new RuntimeException('NATIVE_REVIEWER_REQUIRED');});
        echo json_encode($service->request(2,$id,(int)$case['current_revision'],bin2hex(random_bytes(16)),['first_name'],['front'],'FICTIONAL correction scope')),PHP_EOL;exit;
    }
    if($mode==='schema-constraints'){
        $phase='SCHEMA_CONSTRAINTS';
        $q=$db->prepare('SELECT id FROM registration_intakes WHERE public_id=?');$q->execute([$id]);$internal=(int)$q->fetchColumn();$checks=[];
        $reject=function(string $sql,array $params,string $state,int $number,string $label)use($db,&$checks):void{
            $db->beginTransaction();try{$q=$db->prepare($sql);$q->execute($params);throw new RuntimeException('NATIVE_CONSTRAINT_NOT_ENFORCED');}
            catch(PDOException $e){if((string)$e->getCode()!==$state||($e->errorInfo[1]??null)!==$number)throw $e;$checks[]=$label;}finally{if($db->inTransaction())$db->rollBack();}
        };
        // A BEFORE UPDATE association guard fires before the users foreign key.
        $reject('UPDATE registration_intakes SET user_id=2147483646 WHERE id=?',[$internal],'45000',1644,'actual account association immutability');
        if((int)$db->query('SELECT COUNT(*) FROM registration_intakes WHERE id=2147483646')->fetchColumn()!==0)throw new RuntimeException('NATIVE_CONSTRAINT_FIXTURE_COLLISION');
        // A new operation has no BEFORE INSERT trigger: isolate its parent FK.
        $reject("INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status) VALUES (?,NULL,'native_fk_probe',?,?,'reserved')",[2147483646,random_bytes(32),random_bytes(32)],'23000',1452,'actual foreign-key rejection');
        $reject("UPDATE registration_intake_revisions SET submitted_details_json='{}' WHERE intake_id=? AND sealed_at IS NOT NULL",[$internal],'45000',1644,'actual sealed revision immutability');
        $reject("INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) SELECT intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json FROM registration_intake_operations WHERE intake_id=? AND action='submit' LIMIT 1",[$internal],'23000',1062,'actual duplicate submission-key rejection');
        echo json_encode(['status'=>'PASS','checks'=>$checks]),PHP_EOL;exit;
    }
    if($mode==='retention'){
        $phase='RETENTION';
        $q=$db->prepare('SELECT e.public_id FROM registration_intake_evidence e JOIN registration_intake_revisions r ON r.id=e.revision_id JOIN registration_intakes i ON i.id=r.intake_id WHERE i.public_id=? AND r.revision=i.current_revision');$q->execute([$id]);$evidence=$q->fetchColumn();
        $policy=['version'=>'FICTIONAL_TEST_ONLY','execution_authorized'=>true,'categories'=>['source_images'=>['duration_seconds'=>1,'trigger'=>'created']]];
        $scope=new UnifiedRegistrationDatabaseBoundary($c);$worker=new RegistrationRetention($db,RegistrationIntakeDFixture::codec(),fn(PDO $d)=>$scope->verify($d),static function(int $actor):void{if($actor!==2)throw new RuntimeException('NATIVE_REVIEWER_REQUIRED');},$policy,new RegistrationPrivateEvidenceAsset(UnifiedDevelopment::identityCipher()),static fn():int=>time()+2);
        $request=bin2hex(random_bytes(16));$worker->control(2,$id,$evidence,$request,'retention_hold');
        try{$worker->execute(2,$id,$evidence,bin2hex(random_bytes(16)));throw new RuntimeException('NATIVE_HOLD_BYPASSED');}catch(RuntimeException $e){if($e->getMessage()!=='RETENTION_PRESERVATION_HOLD')throw $e;}
        $worker->control(2,$id,$evidence,bin2hex(random_bytes(16)),'retention_release',$request);
        $erase=bin2hex(random_bytes(16));$result=$worker->execute(2,$id,$evidence,$erase);$again=$worker->execute(2,$id,$evidence,$erase);
        if($result['state']!=='deleted'||!$result['asset_absence_verified']||!$again['replayed'])throw new RuntimeException('NATIVE_RETENTION_UNCONFIRMED');
        echo json_encode(['status'=>'PASS','preservation_hold_enforced'=>true,'actual_source_file_absent'=>true,'metadata_tombstone'=>true,'replay_idempotent'=>true,'provider_backup_erasure'=>'NOT_ASSERTED']),PHP_EOL;exit;
    }
    $phase='KYC_COMPOSITION';$dispatcher=RegistrationSyntheticRuntime::dispatcher($db,$c);
    $factory=(new ReflectionProperty($dispatcher,'factory'))->getValue($dispatcher);
    $phase='KYC_OWNED_COMPONENTS';$components=$factory($owner);
    if($mode==='reject-old-attempt'){
        $old=$argv[3]??'';RegistrationIntakePersistenceData::hex($old,32);$approval=(new ReflectionProperty($components['assessment'],'approvalWork'))->getValue($components['assessment']);
        try{$approval($owner,$old);throw new RuntimeException('NATIVE_STALE_ATTEMPT_WAS_ADMITTED');}
        catch(RegistrationKycException $e){if($e->reason!=='APPROVAL_CONTEXT_CHANGED')throw $e;}
        echo '{"status":"PASS","old_revision_approval_rejected":true}',PHP_EOL;exit;
    }
    if($mode==='prepare-attempt'){
        $acks=[];foreach($components['notices']as $p=>$notice)$acks[$p]=['notice_version'=>$notice['version'],'notice_sha256'=>$notice['sha256'],'accepted'=>true];
        $phase='KYC_BEGIN';$begun=$components['service']->begin($owner,['intake_id'=>$id,'request_id'=>bin2hex(random_bytes(16)),'consents'=>$acks]);$attempt=$begun['attempt_id'];
        $phase='KYC_PROVIDER_START';$components['assessment']->start($owner,$attempt);
        $phase='KYC_ASSESSMENT';$work=(new ReflectionProperty($components['assessment'],'assessWork'))->getValue($components['assessment']);$view=$work($owner,$attempt);
        if($view['synthetic_only']!==true||$view['automatic_activation']!==false)throw new RuntimeException('NATIVE_MOCK_BOUNDARY');
        echo json_encode(['attempt_id'=>$attempt,'intake_id'=>$id,'revision'=>(int)$case['current_revision'],'account_still_pending'=>true]),PHP_EOL;exit;
    }
    if(in_array($mode,['race-approve','race-correct'],true)){
        $tag=$argv[3]??'';$race=$argv[4]??'';if(!in_array($tag,['a','b'],true)||!preg_match('/^[a-f0-9]{16}$/D',$race))throw new RuntimeException('NATIVE_WORKER_TAG');
        $directory=$root.'/race-'.$race;$work=json_decode(file_get_contents($directory.'/request.json'),true,8,JSON_THROW_ON_ERROR);
        $ready=fopen($directory.'/READY-'.$tag,'x');if(!$ready)throw new RuntimeException('NATIVE_BARRIER_ALREADY_CONSUMED');fwrite($ready,'READY');fclose($ready);$until=microtime(true)+15;
        while(!is_file($directory.'/GO')&&microtime(true)<$until)usleep(10000);
        if(!is_file($directory.'/GO'))throw new RuntimeException('NATIVE_BARRIER_TIMEOUT');
        if($mode==='race-approve'){$approval=(new ReflectionProperty($components['assessment'],'approvalWork'))->getValue($components['assessment']);$r=$approval($owner,$work['attempt_id']);}
        else{$service=new RegistrationIntakeCorrections($db,RegistrationIntakeDFixture::codec(),new Module01AAuthorization(),static function(int $actor)use($c):void{if(!in_array($actor,$c['synthetic_reviewer_ids'],true))throw new RuntimeException('NATIVE_REVIEWER_REQUIRED');});
            $r=$service->request(2,$id,(int)$case['current_revision'],bin2hex(random_bytes(16)),['first_name'],['front'],'FICTIONAL correction scope');}
        echo json_encode(['status'=>'COMMITTED','automatic_activation'=>$r['automatic_activation']??false,'workflow_state'=>$r['workflow_state']??null,'replayed'=>$r['replayed']??false]),PHP_EOL;exit;
    }
    throw new RuntimeException('NATIVE_MODE_INVALID');
}catch(Throwable $e){
    $class=get_class($e);$known=['RuntimeException','LogicException','PDOException','Error','TypeError','ReflectionException','JsonException','InvalidArgumentException','ValueError','IdentityUploadException','RegistrationKycException','RegistrationIntakePersistenceException','DocumentWorkflowException','AppointmentWorkflowException','ComplaintWorkflowException'];
    echo json_encode(['status'=>'STOP_PRESERVE_STATE','safe_error'=>$e instanceof RegistrationKycException?$e->reason:($e instanceof RegistrationIntakePersistenceException?$e->reason:'NATIVE_OPERATION_UNCONFIRMED'),
        'safe_phase'=>$phase??'RUNTIME_ADMISSION','error_class'=>in_array($class,$known,true)?$class:'OTHER_THROWABLE',
        'http_status'=>in_array($class,['DocumentWorkflowException','AppointmentWorkflowException','ComplaintWorkflowException'],true)&&isset($e->httpStatus)&&is_int($e->httpStatus)&&$e->httpStatus>=400&&$e->httpStatus<=599?$e->httpStatus:null,
        'sqlstate'=>$e instanceof PDOException&&preg_match('/^[A-Z0-9]{5}$/D',(string)$e->getCode())?(string)$e->getCode():null]),PHP_EOL;exit(1);
}

<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeA2Fixture.php';

if(PHP_SAPI!=='cli' || count($argv)!==3 || !in_array($argv[2],['setup','migrate','test'],true))exit(2);
set_time_limit(60);
$config=$argv[1];$checks=0;$failures=0;
$check=static function(bool $ok,string $label)use(&$checks,&$failures):void {
    ++$checks;if(!$ok){++$failures;echo 'FAIL '.$label."\n";}
};
$denied=static function(callable $work,string $code)use($check):void {
    try{$work();$check(false,'refuse '.$code);}catch(Throwable $e){$check($e->getMessage()===$code,'refuse '.$code);}
};
try {
    $pdo=RegistrationIntakeA2Scope::connect($config);
    $identity=RegistrationIntakeA2Scope::verify($pdo);
    if($argv[2]==='setup') {
        RegistrationIntakeA2Fixture::legacySchema($pdo);
        $pdo->exec("INSERT INTO users(name,email,phone_number,password,role,verification_status) VALUES ('Synthetic prior resident','old@fixture.invalid','09000000000','not-a-live-hash','resident','verified'),('Synthetic reviewer','reviewer@fixture.invalid','09000000000','not-a-live-hash','admin','verified'),('Synthetic pending','pending@fixture.invalid','09000000000','not-a-live-hash','resident','pending')");
        $pdo->exec("INSERT INTO face_verification_logs(user_id,verification_status) VALUES(3,'pending')");
        $pdo->exec("INSERT INTO registration_submissions(user_id,verification_log_id,submitted_name,email,phone_number) VALUES(3,1,'Synthetic pending','pending@fixture.invalid','09000000000')");
        $s=$pdo->prepare('UPDATE users SET password=? WHERE id=1');$s->execute([password_hash('only-synthetic-fixture-password',PASSWORD_DEFAULT)]);
        $pdo->exec("INSERT INTO residents(user_id,first_name,last_name,verification_status) VALUES(1,'Synthetic','Prior resident','verified')");
        $pdo->exec("INSERT INTO document_requests(user_id,resident_id,document_type,purpose,status) VALUES(1,1,'Synthetic historical document','Synthetic compatibility fixture','released')");
        $pdo->exec("INSERT INTO appointments(user_id,resident_id,reason,appointment_date,start_time,end_time,status) VALUES(1,1,'Synthetic history','2026-11-20','09:00:00','09:30:00','completed')");
        $pdo->exec("INSERT INTO complaints(user_id,resident_id,complaint_text,status) VALUES(1,1,'Synthetic history only','resolved')");
        $pdo->exec("INSERT INTO verification_timelines(user_id,verification_log_id,event_type,event_title,event_description) VALUES(3,1,'synthetic_history','Synthetic history','Synthetic compatibility fixture')");
        $snapshot=RegistrationIntakeA2Fixture::legacySnapshot($pdo);
        $root=dirname(realpath($config));
        file_put_contents($root.'/legacy-before.json',json_encode($snapshot,JSON_THROW_ON_ERROR));
        $receipt=RegistrationIntakeA2Migration::apply($pdo);
        file_put_contents($root.'/migration-receipt.json',json_encode($receipt,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        echo json_encode(['status'=>'PASS','database'=>$identity['db'],'version'=>$identity['version'],'new_objects'=>count($receipt['objects']),'legacy_tables'=>count($snapshot)],JSON_THROW_ON_ERROR)."\n";
        exit;
    }
    $before=json_decode((string)file_get_contents(dirname(realpath($config)).'/legacy-before.json'),true,32,JSON_THROW_ON_ERROR);
    if($argv[2]==='migrate') {
        if($before!==RegistrationIntakeA2Fixture::legacySnapshot($pdo))throw new RuntimeException('A2_LEGACY_FIXTURE_DRIFT');
        $receipt=RegistrationIntakeA2Migration::apply($pdo);
        file_put_contents(dirname(realpath($config)).'/migration-receipt.json',json_encode($receipt,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        echo 'A2_SCHEMA_MIGRATION_VERIFIED '.count($receipt['objects'])." objects\n";exit;
    }
    $check($before===RegistrationIntakeA2Fixture::legacySnapshot($pdo),'legacy schema and synthetic prior records preserved on migration');
    $check(password_verify('only-synthetic-fixture-password',(string)$pdo->query('SELECT password FROM users WHERE id=1')->fetchColumn()),'existing synthetic password hash remains usable, no rehash/reset');
    foreach(['document_requests','appointments','complaints','residents','registration_submissions','verification_timelines'] as $table)
        $check((int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn()===1,'nonempty legacy synthetic record preserved: '.$table);
    $receipt=RegistrationIntakeA2Migration::fingerprint($pdo);
    $check($receipt===RegistrationIntakeA2Migration::apply($pdo),'exact migration repeat verifies without replacement');
    $repo=new RegistrationIntakeRepository($pdo,RegistrationIntakeA2Fixture::codec());
    $owner=bin2hex(random_bytes(32));$scope=['session_hash'=>$owner];$req=RegistrationIntakeA2Fixture::draft();
    $denied(fn()=>$repo->createDraft($owner,$req),'INTAKE_TRANSACTION_REQUIRED');
    $case=$repo->transaction(fn($r)=>$r->createDraft($owner,$req));$id=$case['intake_id'];
    $check($case['revision']===1 && !$case['replayed'],'draft committed, no user created');
    $replay=$repo->transaction(fn($r)=>$r->createDraft($owner,$req));
    $check($replay['intake_id']===$id && $replay['replayed'],'same scoped creation key returns original');
    $different=clone $req;$different->id_type='postal_id';$different->profile_id='synthetic-postal-two';
    $denied(fn()=>$repo->transaction(fn($r)=>$r->createDraft($owner,$different)),'INTAKE_IDEMPOTENCY_CONFLICT');
    $denied(fn()=>$repo->transaction(fn($r)=>$r->createDraft($owner,RegistrationIntakeA2Fixture::draft())),'INTAKE_ACTIVE_DRAFT_EXISTS');
    foreach([['session_hash'=>str_repeat('f',64)],['user_id'=>1]] as $foreign)
        $denied(fn()=>$repo->transaction(fn($r)=>$r->owned($foreign,$id)),'INTAKE_NOT_FOUND');
    $denied(fn()=>$repo->transaction(fn($r)=>$r->owned(['session_hash'=>$owner,'user_id'=>3],$id)),'INTAKE_SCOPE_INVALID');
    $row=$repo->transaction(fn($r)=>$r->owned($scope,$id));
    $check($row['workflow_state']==='draft' && $row['user_id']===null && $row['verification_log_id']===null,'anonymous draft does not invent account association');
    $revision=$pdo->query('SELECT * FROM registration_intake_revisions WHERE intake_id='.(int)$row['id'])->fetch(PDO::FETCH_ASSOC);
    $consent=json_decode($revision['upload_consent_json'],true,16,JSON_THROW_ON_ERROR);
    $check($consent['purpose']==='upload_ocr' && $consent['revision']===1 && $consent['notice_version']==='synthetic-upload-not-approved'
        && $consent['affirmative_action']===true && str_ends_with($consent['recorded_at'],'Z'),'server-owned versioned receipt and time');
    $check((strtotime($row['initial_draft_expires_at'])-strtotime($row['created_at']))===1800,'initial TTL1800seconds');
    foreach(['notice_version','notice_sha256','accepted'] as $field) {
        $bad=RegistrationIntakeA2Fixture::draft();$bad->upload_consent->{$field}=$field==='accepted'?false:'wrong';
        $denied(fn()=>$repo->transaction(fn($r)=>$r->createDraft(bin2hex(random_bytes(32)),$bad)),'INTAKE_METADATA_INVALID');
    }
    $bad=RegistrationIntakeA2Fixture::draft();$bad->upload_consent->recorded_at='forged';
    $denied(fn()=>$repo->transaction(fn($r)=>$r->createDraft(bin2hex(random_bytes(32)),$bad)),'INTAKE_METADATA_INVALID');
    $count=(int)$pdo->query('SELECT COUNT(*) FROM registration_intakes')->fetchColumn();
    $denied(fn()=>$repo->transaction(function($r){$r->createDraft(bin2hex(random_bytes(32)),RegistrationIntakeA2Fixture::draft());throw new RuntimeException('synthetic_rollback');}),'synthetic_rollback');
    $check((int)$pdo->query('SELECT COUNT(*) FROM registration_intakes')->fetchColumn()===$count,'transaction rollback preserves preoperation rows');
    $metadata=RegistrationIntakeA2Fixture::evidence();
    $eid=$repo->transaction(fn($r)=>$r->attachEvidence($scope,$id,1,$metadata));
    $denied(fn()=>$repo->transaction(fn($r)=>$r->attachEvidence($scope,$id,1,$metadata)),'INTAKE_WRITE_CONFLICT');
    foreach(['verification_status','confidence','biometric_status','password','raw_text','user_id'] as $field) {
        $bad=$metadata;$bad[$field]='forged';
        $denied(fn()=>$repo->transaction(fn($r)=>$r->attachEvidence($scope,$id,1,$bad)),'INTAKE_METADATA_INVALID');
    }
    foreach(['https://private.invalid/id.jpg','../../id.jpg','uploads/id_verify/evil.php'] as $reference) {
        $bad=$metadata;$bad['storage_reference']=$reference;
        $denied(fn()=>$repo->transaction(fn($r)=>$r->attachEvidence($scope,$id,1,$bad)),'INTAKE_METADATA_INVALID');
    }
    $bad=$metadata;$bad['side']='back';$denied(fn()=>$repo->transaction(fn($r)=>$r->attachEvidence($scope,$id,1,$bad)),'INTAKE_SIDE_INVALID');
    $requestId=bin2hex(random_bytes(16));
    $op=$repo->transaction(fn($r)=>$r->reserveExtraction($scope,$id,1,$eid,$requestId));
    $denied(fn()=>$repo->transaction(fn($r)=>$r->reserveExtraction($scope,$id,1,$eid,$requestId)),'INTAKE_OPERATION_NOT_RETRYABLE');
    $denied(fn()=>$repo->transaction(fn($r)=>$r->reserveExtraction($scope,$id,1,$eid,bin2hex(random_bytes(16)))),'INTAKE_OPERATION_NOT_RETRYABLE');
    $result=RegistrationIntakeA2Fixture::extraction($eid);
    $denied(fn()=>$repo->transaction(fn($r)=>$r->recordExtraction($scope,$id,1,$eid,$op['operation_id'],str_repeat('f',64),$result)),'INTAKE_RESERVATION_INVALID');
    foreach(['confidence','liveness_passed','authenticity_verified','raw_text','password','verification_status'] as $field) {
        $bad=$result;$bad[$field]=true;
        $denied(fn()=>$repo->transaction(fn($r)=>$r->recordExtraction($scope,$id,1,$eid,$op['operation_id'],$op['reservation_token'],$bad)),'INTAKE_METADATA_INVALID');
    }
    $bad=$result;$bad['fields']['first_name']['source']['evidence_id']=str_repeat('0',32);
    $denied(fn()=>$repo->transaction(fn($r)=>$r->recordExtraction($scope,$id,1,$eid,$op['operation_id'],$op['reservation_token'],$bad)),'INTAKE_METADATA_INVALID');
    $xid=$repo->transaction(fn($r)=>$r->recordExtraction($scope,$id,1,$eid,$op['operation_id'],$op['reservation_token'],$result));
    $replayed=$repo->transaction(fn($r)=>$r->reserveExtraction($scope,$id,1,$eid,$requestId));
    $check($replayed['replayed'] && $replayed['result']['extraction_id']===$xid,'completed extraction replay returns only original nonsecret IDs');
    $denied(fn()=>$repo->transaction(fn($r)=>$r->recordExtraction($scope,$id,1,$eid,$op['operation_id'],$op['reservation_token'],$result)),'INTAKE_RESERVATION_INVALID');
    $repo->transaction(fn($r)=>$r->sealSnapshot($scope,$id,1,RegistrationIntakeA2Fixture::details(),RegistrationIntakeA2Fixture::notice(true),new stdClass()));
    $sealed=$pdo->query('SELECT * FROM registration_intake_revisions WHERE id='.(int)$revision['id'])->fetch(PDO::FETCH_ASSOC);
    $check($sealed['sealed_at']!==null && $sealed['submission_consent_json']!==null && $sealed['extraction_result_sha256']!==null,'snapshot sealed with provenance and both consent receipts');
    $state=$repo->transaction(fn($r)=>$r->owned($scope,$id));
    $check($state['workflow_state']==='awaiting_biometrics','only pending workflow state, never verified');
    $denied(fn()=>$repo->transaction(fn($r)=>$r->sealSnapshot($scope,$id,1,RegistrationIntakeA2Fixture::details(),RegistrationIntakeA2Fixture::notice(true),new stdClass())),'INTAKE_REVISION_IMMUTABLE');
    $denied(fn()=>$repo->transaction(fn($r)=>$r->appendRevision($scope,$id,1,'synthetic-national-front','national_id',RegistrationIntakeA2Fixture::notice())),'INTAKE_CORRECTION_NOT_OPEN');
    // Raw SQL attempts verify database enforcement independent of repository code.
    $sqlDenied=static function(string $sql)use($pdo,$check):void{
        try{$pdo->exec($sql);$check(false,'DB constraint/trigger enforced');}catch(PDOException){$check(true,'DB constraint/trigger enforced');}
    };
    $sqlDenied("UPDATE registration_intake_revisions SET submitted_details_json='{}' WHERE id=".(int)$revision['id']);
    $sqlDenied("UPDATE registration_intake_evidence SET content_sha256=UNHEX(REPEAT('e',64)) WHERE public_id='$eid'");
    $sqlDenied("DELETE FROM registration_intake_revisions WHERE id=".(int)$revision['id']);
    $sqlDenied("DELETE FROM registration_intake_evidence WHERE public_id='$eid'");
    $sqlDenied("UPDATE registration_intakes SET workflow_state='verified' WHERE id=".(int)$row['id']);
    $sqlDenied("UPDATE registration_intakes SET user_id=999999,verification_log_id=1,owner_session_hash=NULL WHERE id=".(int)$row['id']);
    $sqlDenied("UPDATE registration_intake_operations SET status='failed' WHERE id=".(int)$op['operation_id']);
    $sqlDenied("DELETE FROM registration_intake_operations WHERE id=".(int)$op['operation_id']);
    $sqlDenied("UPDATE registration_intake_revisions SET intake_id=999999 WHERE id=".(int)$revision['id']);
    // Corrections remain persistence-only: the existing audit event is synthetic,
    // staff authority is checked and original snapshot/account data never updated.
    $pdo->beginTransaction();
    $correction=json_encode(['correction_request_id'=>str_repeat('a',32),'scope'=>['target_fields'=>['first_name']],'instruction'=>'Synthetic correction'],JSON_THROW_ON_ERROR);
    $s=$pdo->prepare("INSERT INTO verification_review_logs(verification_log_id,admin_id,action,notes) VALUES(1,2,'registration_intake_correction_requested',?)");$s->execute([$correction]);$event=(int)$pdo->lastInsertId();
    $s=$pdo->prepare("UPDATE registration_intakes SET owner_session_hash=NULL,user_id=3,verification_log_id=1,workflow_state='correction_requested',correction_event_id=?,open_correction_json=? WHERE id=?");$s->execute([$event,$correction,$row['id']]);
    $next=$repo->appendRevision(['user_id'=>3],$id,1,'synthetic-national-front','national_id',RegistrationIntakeA2Fixture::notice());
    $check($next===2,'owned pending correction creates same-case immutable descendant');
    $copy=$pdo->query('SELECT * FROM registration_intake_revisions WHERE intake_id='.(int)$row['id'].' AND revision=2')->fetch(PDO::FETCH_ASSOC);
    $check($copy['correction_request_id']===str_repeat('a',32) && $copy['correction_scope_json']===$correction,'scope/history copied from matching existing staff audit');
    $check($sealed===$pdo->query('SELECT * FROM registration_intake_revisions WHERE id='.(int)$revision['id'])->fetch(PDO::FETCH_ASSOC),'original sealed history unchanged by correction');
    $ceid=$repo->attachEvidence(['user_id'=>3],$id,2,RegistrationIntakeA2Fixture::evidence());
    $cop=$repo->reserveExtraction(['user_id'=>3],$id,2,$ceid,bin2hex(random_bytes(16)));
    $repo->recordExtraction(['user_id'=>3],$id,2,$ceid,$cop['operation_id'],$cop['reservation_token'],RegistrationIntakeA2Fixture::extraction($ceid));
    $outside=RegistrationIntakeA2Fixture::details();$outside->phone_number='09111111111';
    try{$repo->sealSnapshot(['user_id'=>3],$id,2,$outside,RegistrationIntakeA2Fixture::notice(true),new stdClass());$check(false,'correction cannot change account contact');}
    catch(RegistrationIntakePersistenceException $e){$check($e->reason==='INTAKE_CORRECTION_SCOPE_CONFLICT','correction cannot change account contact');}
    $changed=RegistrationIntakeA2Fixture::details();$changed->first_name='𠮷';
    $repo->sealSnapshot(['user_id'=>3],$id,2,$changed,RegistrationIntakeA2Fixture::notice(true),(object)['first_name'=>(object)['reason'=>'ocr_reading_error']]);
    $latest=$pdo->query('SELECT submitted_details_json FROM registration_intake_revisions WHERE id='.(int)$copy['id'])->fetchColumn();
    $check(json_decode($latest,true)['first_name']==='𠮷','same-case correction snapshot stores supplementary Unicode without replacing original');
    try{$repo->owned($scope,$id);$check(false,'retired anonymous capability refused');}catch(RegistrationIntakePersistenceException $e){$check($e->reason==='INTAKE_NOT_FOUND','retired anonymous capability refused');}
    // FK RESTRICT preserves the associated account and original verification log.
    $sqlDenied('DELETE FROM users WHERE id=3');
    $sqlDenied('DELETE FROM face_verification_logs WHERE id=1');
    $sqlDenied('DELETE FROM verification_review_logs WHERE id='.$event);
    $pdo->rollBack();
    $check($before===RegistrationIntakeA2Fixture::legacySnapshot($pdo),'account/registration/audit history and all legacy DDL remain exact after rollback');
    // Native two-connection contention: worker waits behind the held case row.
    $raceOwner=bin2hex(random_bytes(32));$raceScope=['session_hash'=>$raceOwner];
    $race=$repo->transaction(fn($r)=>$r->createDraft($raceOwner,RegistrationIntakeA2Fixture::draft()));
    $pdo->beginTransaction();$repo->owned($raceScope,$race['intake_id']);
    $command=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql',__DIR__.'/RegistrationIntakeA2Worker.php',$config,'revision',$raceOwner,$race['intake_id'],'1'];
    $child=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($child))throw new RuntimeException('A2_WORKER_START_FAILED');fclose($pipes[0]);
    usleep(200000);
    $repo->appendRevision($raceScope,$race['intake_id'],1,'synthetic-national-front','national_id',RegistrationIntakeA2Fixture::notice());$pdo->commit();
    $output=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($child);
    $check($exit===3 && str_contains($output,'INTAKE_STALE_REVISION') && $err==='','concurrent stale worker refused after winning commit');
    $check((int)$pdo->query("SELECT COUNT(*) FROM registration_intake_revisions r JOIN registration_intakes i ON i.id=r.intake_id WHERE i.public_id='".$race['intake_id']."'")->fetchColumn()===2,'concurrent revisions create exactly one descendant');
    $denied(fn()=>$repo->transaction(fn($r)=>$r->appendRevision($raceScope,$race['intake_id'],1,'synthetic-national-front','national_id',RegistrationIntakeA2Fixture::notice())),'INTAKE_STALE_REVISION');
    for($rev=2;$rev<10;$rev++)$repo->transaction(fn($r)=>$r->appendRevision($raceScope,$race['intake_id'],$rev,'synthetic-national-front','national_id',RegistrationIntakeA2Fixture::notice()));
    $denied(fn()=>$repo->transaction(fn($r)=>$r->appendRevision($raceScope,$race['intake_id'],10,'synthetic-national-front','national_id',RegistrationIntakeA2Fixture::notice())),'INTAKE_REVISION_LIMIT');
    // Same create request on two real connections: no duplicate draft on replay.
    $sameOwner=bin2hex(random_bytes(32));$sameRequest=bin2hex(random_bytes(16));
    $pdo->beginTransaction();$created=$repo->createDraft($sameOwner,RegistrationIntakeA2Fixture::draft($sameRequest));
    $command=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql',__DIR__.'/RegistrationIntakeA2Worker.php',$config,'create',$sameOwner,$sameRequest,'0'];
    $child=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($child))throw new RuntimeException('A2_WORKER_START_FAILED');fclose($pipes[0]);usleep(200000);$pdo->commit();
    $output=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($child);
    $check($exit===0 && trim($output)==='A2_WORKER_COMMITTED' && $err==='','concurrent duplicate create returns recorded committed IDs');
    $s=$pdo->prepare('SELECT COUNT(*) FROM registration_intakes WHERE owner_session_hash=UNHEX(?)');$s->execute([$sameOwner]);
    $check((int)$s->fetchColumn()===1,'database stores one draft for concurrent duplicate request');
    $expiredOwner=bin2hex(random_bytes(32));$expiredScope=['session_hash'=>$expiredOwner];
    $expired=$repo->transaction(fn($r)=>$r->createDraft($expiredOwner,RegistrationIntakeA2Fixture::draft()));
    $expiredId=$expired['intake_id'];$expiredEid=$repo->transaction(fn($r)=>$r->attachEvidence($expiredScope,$expiredId,1,RegistrationIntakeA2Fixture::evidence()));
    $expiredOp=$repo->transaction(fn($r)=>$r->reserveExtraction($expiredScope,$expiredId,1,$expiredEid,bin2hex(random_bytes(16))));
    $pdo->exec("UPDATE registration_intake_operations SET lease_expires_at=DATE_SUB(UTC_TIMESTAMP(6),INTERVAL 1 SECOND) WHERE id=".(int)$expiredOp['operation_id']);
    $denied(fn()=>$repo->transaction(fn($r)=>$r->recordExtraction($expiredScope,$expiredId,1,$expiredEid,$expiredOp['operation_id'],$expiredOp['reservation_token'],RegistrationIntakeA2Fixture::extraction($expiredEid))),'INTAKE_RESERVATION_INVALID');
    $pdo->beginTransaction();
    $s=$pdo->prepare("UPDATE registration_intakes SET workflow_state='rejected' WHERE public_id=?");$s->execute([$expiredId]);
    try{$repo->appendRevision($expiredScope,$expiredId,1,'synthetic-national-front','national_id',RegistrationIntakeA2Fixture::notice());$check(false,'rejected cases never reopen');}
    catch(RegistrationIntakePersistenceException $e){$check($e->reason==='INTAKE_STALE_REVISION','rejected cases never reopen');}$pdo->rollBack();
    $sqlDenied("UPDATE registration_intake_evidence SET processed_at=UTC_TIMESTAMP(6) WHERE public_id='$expiredEid'");
    $sqlDenied("UPDATE registration_intake_revisions SET id_type='passport' WHERE intake_id=(SELECT id FROM registration_intakes WHERE public_id='$expiredId')");
    $sqlDenied("UPDATE registration_intake_revisions SET upload_consent_json='not-json' WHERE intake_id=(SELECT id FROM registration_intakes WHERE public_id='$expiredId')");
    $sqlDenied("UPDATE registration_intake_evidence SET byte_count=4000001 WHERE public_id='$expiredEid'");
    $sqlDenied("UPDATE registration_intake_revisions SET sealed_at=UTC_TIMESTAMP(6) WHERE intake_id=(SELECT id FROM registration_intakes WHERE public_id='$expiredId')");
    $sqlDenied("UPDATE registration_intake_operations SET intake_id=999999 WHERE id=".(int)$expiredOp['operation_id']);
    // Native partial-DDL failure recovery is explicit, never IF NOT EXISTS repair.
    $partial=RegistrationIntakeA2Scope::connect($config,RegistrationIntakeA2Scope::DATABASES[1]);
    RegistrationIntakeA2Fixture::legacySchema($partial);
    $partialBefore=RegistrationIntakeA2Fixture::legacySnapshot($partial);
    $partial->exec(RegistrationIntakeA2Migration::statements()[0]);
    $denied(fn()=>RegistrationIntakeA2Migration::apply($partial),'A2_PARTIAL_SCHEMA_REVIEW_REQUIRED');
    $pin=RegistrationIntakeA2Migration::fingerprint($partial);
    $done=RegistrationIntakeA2Migration::apply($partial,$pin);
    $check(count($done['objects'])===count(RegistrationIntakeA2Migration::statements()),'exact recorded partial DDL explicitly completed without replacing originals');
    $check($partialBefore===RegistrationIntakeA2Fixture::legacySnapshot($partial),'failure recovery preserves legacy schema');
    $partial->exec('ALTER TABLE registration_intakes ADD unexpected_column INT NULL');
    $denied(fn()=>RegistrationIntakeA2Migration::apply($partial),'A2_SCHEMA_DRIFT');
    $check($before===RegistrationIntakeA2Fixture::legacySnapshot($pdo),'final all legacy rows and definitions unchanged');
    $check($receipt===RegistrationIntakeA2Migration::fingerprint($pdo),'DDL receipt stable after commits/rollbacks/concurrency');
    $report=['status'=>$failures===0?'PASS':'FAIL','checks'=>$checks,'failures'=>$failures,'native_engine'=>$identity['version'],
        'database'=>$identity['db'],'port'=>(int)$identity['port'],'legacy_tables_preserved'=>count($before),
        'real_ids'=>false,'production_access'=>false,'routes_wired'=>false,'ocr_executed'=>false];
    file_put_contents(dirname(realpath($config)).'/RESULT.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
    exit($failures===0?0:1);
} catch(Throwable $error) {
    if(isset($pdo) && $pdo->inTransaction())$pdo->rollBack();
    fwrite(STDERR,'A2_TEST_STOP '.get_class($error).' '.$error->getMessage()."\n");exit(1);
}

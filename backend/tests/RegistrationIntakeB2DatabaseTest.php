<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeB2Fixture.php';
$db=RegistrationIntakeB2Scope::connect();$root=RegistrationIntakeB2Scope::root();
$_SERVER['DOCUMENT_ROOT']=$root.'/http';
$checks=0;$failures=[];
$check=function(bool $ok,string $name)use(&$checks,&$failures):void { $checks++;if(!$ok)$failures[]=$name; };
$reject=function(callable $fn,string $code,string $name)use($check):void {
    try{$fn();$check(false,$name);}catch(RegistrationIntakePersistenceException $e){$check($e->reason===$code,$name);}catch(Throwable){$check(false,$name);}
};
if (($argv[1]??'')==='setup') {
    if ((int)$db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()!==0) throw new RuntimeException('B2_FRESH_SCHEMA_REQUIRED');
    preg_match_all('/CREATE TABLE IF NOT EXISTS `\w+` \([\s\S]*?\) ENGINE=InnoDB[^;]*;/',(string)file_get_contents(__DIR__.'/../schema.sql'),$tables);
    if(count($tables[0])<20)throw new RuntimeException('B2_SCHEMA_EXTRACTION_FAILED');
    foreach($tables[0] as $ddl)$db->exec($ddl);
    // Synthetic legacy resident/account only; no real PII or production snapshots.
    $db->exec("INSERT INTO users(name,email,phone_number,password,role,verification_status) VALUES('SYNTHETIC NOT A RESIDENT','b2@fixture.invalid','09000000000','not-a-login-hash','resident','pending')");
    $db->exec("INSERT INTO users(name,email,phone_number,password,role,verification_status) VALUES('Synthetic prior resident','prior@fixture.invalid','09000000000','not-a-live-hash','resident','verified')");
    $db->exec("INSERT INTO face_verification_logs(user_id,verification_status) VALUES(1,'pending')");
    $db->exec("INSERT INTO registration_submissions(user_id,verification_log_id,submitted_name,email,phone_number) VALUES(1,1,'Synthetic pending','b2@fixture.invalid','09000000000')");
    $db->exec("INSERT INTO residents(user_id,first_name,last_name,verification_status) VALUES(2,'Synthetic','Prior resident','verified')");
    $db->exec("INSERT INTO document_requests(user_id,resident_id,document_type,purpose,status) VALUES(2,1,'Synthetic historical document','Synthetic compatibility fixture','released')");
    $db->exec("INSERT INTO appointments(user_id,resident_id,reason,appointment_date,start_time,end_time,status) VALUES(2,1,'Synthetic history','2026-11-20','09:00:00','09:30:00','completed')");
    $db->exec("INSERT INTO complaints(user_id,resident_id,complaint_text,status) VALUES(2,1,'Synthetic history only','resolved')");
    $db->exec("INSERT INTO verification_timelines(user_id,verification_log_id,event_type,event_title,event_description) VALUES(1,1,'synthetic_history','Synthetic history','Synthetic compatibility fixture')");
    $legacy=RegistrationIntakeA2Fixture::legacySnapshot($db);
    foreach(RegistrationIntakeA2Migration::statements() as $ddl)$db->exec($ddl);
    foreach(RegistrationIntakeA2Migration::statements() as $ddl) RegistrationIntakeA2Migration::verifyObject($db,$ddl);
    $check(count(RegistrationIntakeA2Migration::statements())===13,'four tables nine triggers unchanged');
    $check($legacy===RegistrationIntakeA2Fixture::legacySnapshot($db),'legacy rows/schema unchanged after additive migration');
    $repo=RegistrationIntakeB2Fixture::repository($db);$drafts=[];
    foreach(['a','b','c','d','e','f','g','h','i','j','k','l'] as $suffix) {
        $owner='owner-'.$suffix;$dto=RegistrationIntakeA2Fixture::draft();
        if($suffix==='c'){$dto->id_type='drivers_license';$dto->profile_id='synthetic-driver-front';}
        if($suffix==='d'){$dto->id_type='postal_id';$dto->profile_id='synthetic-postal-two';}
        $drafts[$owner]=$repo->transaction(fn()=>$repo->createDraft(RegistrationIntakeB2Fixture::scope($owner)['session_hash'],$dto));
    }
    file_put_contents($root.'/drafts.json',json_encode($drafts,JSON_THROW_ON_ERROR));
    file_put_contents($root.'/legacy-before.json',json_encode($legacy,JSON_THROW_ON_ERROR));
    $q=$db->prepare('SELECT COUNT(*) FROM registration_intake_evidence');$q->execute();$check((int)$q->fetchColumn()===0,'draft creation creates no images');
    $check((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()===2,'draft creation creates no accounts');
} elseif (($argv[1]??'')==='verify') {
    $drafts=json_decode(file_get_contents($root.'/drafts.json'),true,16,JSON_THROW_ON_ERROR);
    $uploads=json_decode(file_get_contents($root.'/uploaded.json'),true,16,JSON_THROW_ON_ERROR);
    $repo=RegistrationIntakeB2Fixture::repository($db);$service=RegistrationIntakeB2Fixture::service($db);
    $a=$drafts['owner-a']['intake_id'];$b=$drafts['owner-b']['intake_id'];$eid=$uploads['national']['evidence_id'];
    $read=$service->read(RegistrationIntakeB2Fixture::scope('owner-a'),$a,1,$eid);
    $check(hash('sha256',$read['bytes'])===$uploads['national']['content_sha256'],'owned read matches fresh stored bytes');
    $check(!isset($read['path']) && !isset($read['storage_reference']),'read never discloses private path');
    $reject(fn()=>$service->read(RegistrationIntakeB2Fixture::scope('owner-b'),$a,1,$eid),'INTAKE_NOT_FOUND','cross-owner read denied');
    $reject(fn()=>$service->read(RegistrationIntakeB2Fixture::scope('owner-b'),$b,1,$eid),'INTAKE_NOT_FOUND','wrong draft/evidence pairing denied');
    $reject(fn()=>$service->read(RegistrationIntakeB2Fixture::scope('owner-a'),$a,1,str_repeat('f',32)),'INTAKE_NOT_FOUND','unknown evidence denied');
    $reject(fn()=>$service->read(RegistrationIntakeB2Fixture::scope('owner-a'),$a,1,'../secret'),'INTAKE_NOT_FOUND','evidence traversal denied');
    $reject(fn()=>RegistrationIntakeB2Fixture::service($db,'default')->read([], $a,1,$eid),'INTAKE_EVIDENCE_DISABLED','default disabled read');
    $reject(fn()=>RegistrationIntakeB2Fixture::service($db,'no-consent')->read(RegistrationIntakeB2Fixture::scope('owner-a'),$a,1,$eid),'INTAKE_SERVER_CONSENT_REQUIRED','missing server grant denies read');
    $row=$db->query('SELECT * FROM registration_intake_evidence ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $check($row['processed_at']===null && $row['recognized_type']===null && $row['observed_fields_json']===null,'no fake OCR/provenance observations');
    $check($row['declared_capture_source']==='gallery' && $row['retention_state']==='retained','declared source provenance only');
    $check($row['purge_after']===null && $row['purged_at']===null,'no invented retention duration');
    $check($db->query("SELECT COUNT(*) FROM registration_intakes WHERE workflow_state<>'draft'")->fetchColumn()==0,'all cases remain drafts no activation');
    $check($db->query("SELECT COUNT(*) FROM registration_intake_operations WHERE action='upload' AND status<>'succeeded'")->fetchColumn()==0,'rolled-back ledger operations absent');
    $check((int)$db->query("SELECT COUNT(*) FROM registration_intake_operations WHERE action='upload'")->fetchColumn()===count($uploads)+1,'one ledger receipt per committed upload including uncertain outcome');
    $check((int)$db->query('SELECT COUNT(*) FROM registration_intake_evidence')->fetchColumn()===count($uploads)+1,'only committed evidence including uncertain outcome retained');
    $q=$db->prepare('SELECT e.* FROM registration_intake_evidence e JOIN registration_intake_revisions r ON r.id=e.revision_id JOIN registration_intakes i ON i.id=r.intake_id WHERE i.public_id=?');
    $q->execute([$drafts['owner-g']['intake_id']]);$uncertain=$q->fetch(PDO::FETCH_ASSOC);
    $resolved=$uncertain?IdentityUploadService::resolve($uncertain['storage_reference'],'id_verify'):null;
    $check($resolved!==null && hash_file('sha256',$resolved['path'])===bin2hex($uncertain['content_sha256']),'ambiguous commit preserves actual stored bytes and evidence');
    $paths=glob($root.'/private-images/id_verify/*');
    $check(count($paths)===count($uploads)+1,'no orphan from known rolled-back upload');
    $check((int)$db->query("SELECT COUNT(*) FROM registration_intake_operations o JOIN registration_intake_revisions r ON r.intake_id=o.intake_id AND r.revision=o.revision JOIN registration_intake_evidence e ON e.revision_id=r.id WHERE o.action='upload' AND (o.completed_at<e.created_at OR o.completed_at<o.started_at)")->fetchColumn()===0,'upload completion timestamp follows actual storage/attachment');
    $before=json_decode(file_get_contents($root.'/legacy-before.json'),true,16,JSON_THROW_ON_ERROR);
    $check($before===RegistrationIntakeA2Fixture::legacySnapshot($db),'all legacy rows account hashes schema unchanged');
    // Rollback A2 primitive and immutable provenance guards against actual MariaDB.
    $count=(int)$db->query('SELECT COUNT(*) FROM registration_intakes')->fetchColumn();
    try { $repo->transaction(function()use($repo){$repo->createDraft(hash('sha256','rollback-only'),RegistrationIntakeA2Fixture::draft());throw new RuntimeException('synthetic abort');}); } catch(RuntimeException) {}
    $check((int)$db->query('SELECT COUNT(*) FROM registration_intakes')->fetchColumn()===$count,'A2 draft transaction rollback retained');
    try{$db->exec("UPDATE registration_intake_evidence SET declared_capture_source='camera' WHERE id=".(int)$row['id']);$check(false,'evidence immutable');}catch(PDOException){$check(true,'evidence immutable');}
    try{$db->exec('DELETE FROM registration_intake_evidence WHERE id='.(int)$row['id']);$check(false,'evidence history preserved');}catch(PDOException){$check(true,'evidence history preserved');}
    try{$db->exec("UPDATE registration_intake_revisions SET id_type='passport' WHERE id=".(int)$row['revision_id']);$check(false,'invalid ID/immutable revision denied');}catch(PDOException){$check(true,'invalid ID/immutable revision denied');}
    foreach(RegistrationIntakeA2Migration::statements() as $ddl)RegistrationIntakeA2Migration::verifyObject($db,$ddl);
    $check(true,'four original tables/nine triggers still match exact migration');
} else throw new RuntimeException('B2_ACTION_REQUIRED');
echo json_encode(['suite'=>'B2 native DB '.($argv[1]??''),'checks'=>$checks,'failures'=>$failures],JSON_THROW_ON_ERROR).PHP_EOL;
exit($failures===[]?0:1);

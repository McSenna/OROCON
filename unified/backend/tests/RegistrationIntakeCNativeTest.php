<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeCFixture.php';
$root=RegistrationIntakeCScope::root();$_SERVER['DOCUMENT_ROOT']=$root.'/http';$db=RegistrationIntakeCScope::connect();
$checks=0;$failures=[];$check=function(bool $ok,string $name)use(&$checks,&$failures):void{$checks++;if(!$ok)$failures[]=$name;};
if(($argv[1]??'')==='setup') {
    if((int)$db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()!==0)throw new RuntimeException('C_EMPTY_DB_REQUIRED');
    preg_match_all('/CREATE TABLE IF NOT EXISTS `\w+` \([\s\S]*?\) ENGINE=InnoDB[^;]*;/',file_get_contents(__DIR__.'/../schema.sql'),$tables);
    if(count($tables[0])<20)throw new RuntimeException('C_SCHEMA_REQUIRED');foreach($tables[0] as $ddl)$db->exec($ddl);
    $db->exec("INSERT INTO users(name,email,phone_number,password,role,verification_status) VALUES('Synthetic prior','prior@fixture.invalid','09000000000','not-a-live-hash','resident','verified'),('Synthetic pending','pending@fixture.invalid','09000000000','not-a-live-hash','resident','pending')");
    $db->exec("INSERT INTO face_verification_logs(user_id,verification_status) VALUES(2,'pending')");
    $db->exec("INSERT INTO registration_submissions(user_id,verification_log_id,submitted_name,email,phone_number) VALUES(2,1,'Synthetic pending','pending@fixture.invalid','09000000000')");
    $db->exec("INSERT INTO residents(user_id,first_name,last_name,verification_status) VALUES(1,'Synthetic','Prior','verified')");
    $db->exec("INSERT INTO document_requests(user_id,resident_id,document_type,purpose,status) VALUES(1,1,'Synthetic document','Synthetic compatibility','released')");
    $db->exec("INSERT INTO appointments(user_id,resident_id,reason,appointment_date,start_time,end_time,status) VALUES(1,1,'Synthetic history','2026-11-20','09:00:00','09:30:00','completed')");
    $db->exec("INSERT INTO complaints(user_id,resident_id,complaint_text,status) VALUES(1,1,'Synthetic history','resolved')");
    $db->exec("INSERT INTO verification_timelines(user_id,verification_log_id,event_type,event_title,event_description) VALUES(2,1,'synthetic_history','Synthetic history','Synthetic fixture')");
    file_put_contents($root.'/legacy-before.json',json_encode(RegistrationIntakeA2Fixture::legacySnapshot($db),JSON_THROW_ON_ERROR));
    foreach(RegistrationIntakeA2Migration::statements() as $ddl)$db->exec($ddl);
    foreach(RegistrationIntakeA2Migration::statements() as $ddl)RegistrationIntakeA2Migration::verifyObject($db,$ddl);
    $check(true,'unchanged A2 migration four tables nine triggers verified');
    $repo=new RegistrationIntakeRepository($db,CFixture::codec());$drafts=[];
    for($n=1;$n<=24;$n++) {
        $dto=RegistrationIntakeA2Fixture::draft();
        if($n===2){$dto->id_type='drivers_license';$dto->profile_id='synthetic-driver-front';}
        if($n===24){$dto->id_type='postal_id';$dto->profile_id='synthetic-postal-provisional';}
        $drafts[$n]=$repo->transaction(fn()=>$repo->createDraft(CFixture::scope($n)['session_hash'],$dto));
    }
    file_put_contents($root.'/drafts.json',json_encode($drafts,JSON_THROW_ON_ERROR));
    $check((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()===2,'no accounts created by intake bootstrap');
}elseif(($argv[1]??'')==='verify') {
    $before=json_decode(file_get_contents($root.'/legacy-before.json'),true,16,JSON_THROW_ON_ERROR);
    $check(RegistrationIntakeA2Fixture::legacySnapshot($db)===$before,'all original records and DDL unchanged');
    $check((int)$db->query("SELECT COUNT(*) FROM registration_intakes WHERE workflow_state NOT IN ('draft','needs_input')")->fetchColumn()===0,'no account submission or activation state');
    $check((int)$db->query("SELECT COUNT(*) FROM registration_intake_operations WHERE action='ocr' AND status='running'")->fetchColumn()===0,'no unaccounted running OCR');
    $check((int)$db->query("SELECT COUNT(*) FROM registration_intake_operations WHERE action='ocr' AND status='uncertain'")->fetchColumn()===1,'expired lease remains uncertain non-retryable');
    $q=$db->query("SELECT result_code FROM registration_intake_operations WHERE action='ocr' AND status='failed'");$codes=$q->fetchAll(PDO::FETCH_COLUMN);
    foreach(['INTAKE_OCR_TIMEOUT','INTAKE_OCR_ENGINE_UNAVAILABLE','INTAKE_SERVER_CONSENT_REQUIRED','INTAKE_STALE_REVISION','INTAKE_OCR_EVIDENCE_CHANGED'] as $code)$check(in_array($code,$codes,true),'failed ledger retains safe code '.$code);
    $rows=$db->query('SELECT * FROM registration_intake_evidence WHERE processed_at IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC);
    $check(count($rows)===5,'only successful/commit-uncertain real OCR evidence recorded');
    foreach($rows as $row) {
        $fields=json_decode($row['observed_fields_json'],true,16,JSON_THROW_ON_ERROR);
        $check($row['parser_version']===RegistrationIntakeOcrParser::VERSION && $fields['first_name']['source']['evidence_id']===$row['public_id'],'persisted versioned evidence provenance');
        $check($row['recognized_type']!==null && $row['processing_ms']<=25000,'bounded processed result');
    }
    $q=$db->prepare('SELECT COUNT(*) FROM registration_intake_evidence e JOIN registration_intake_revisions r ON r.id=e.revision_id JOIN registration_intakes i ON i.id=r.intake_id WHERE i.public_id=? AND e.processed_at IS NOT NULL');
    $q->execute([json_decode(file_get_contents($root.'/drafts.json'),true)[11]['intake_id']]);
    $check((int)$q->fetchColumn()===1,'ambiguous final commit retains actual extraction');
    $check(count(glob($root.'/scratch/*'))===0,'processing snapshots cleaned only');
    $check(count(glob($root.'/raw/*.json'))===9,'synthetic raw text preserved including finish-guard failures');
    foreach(RegistrationIntakeA2Migration::statements() as $ddl)RegistrationIntakeA2Migration::verifyObject($db,$ddl);
    $check(true,'schema and triggers still match approved A2');
}else throw new RuntimeException('C_TEST_ACTION_REQUIRED');
echo json_encode(['suite'=>'C native DB '.($argv[1]??''),'checks'=>$checks,'failures'=>$failures],JSON_THROW_ON_ERROR).PHP_EOL;exit($failures===[]?0:1);

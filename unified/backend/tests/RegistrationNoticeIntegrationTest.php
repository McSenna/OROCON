<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['sqlite'])exit(2);
require_once __DIR__.'/../services/ResidentNotificationService.php';
$checks=0;
function checkNotice(bool $v,string $label):void{global $checks;$checks++;if(!$v)throw new RuntimeException('FAIL: '.$label);}
function denyNotice(callable $f,string $label):void{try{$f();}catch(Throwable){checkNotice(true,$label);return;}checkNotice(false,$label);}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT);
CREATE TABLE registration_intakes(public_id TEXT PRIMARY KEY,user_id INTEGER,current_revision INTEGER,workflow_state TEXT);
CREATE TABLE user_notifications(id INTEGER PRIMARY KEY,user_id INTEGER,title TEXT,message TEXT);
CREATE TABLE admin_action_audit_logs(id INTEGER PRIMARY KEY,action_type TEXT,actor_user_id INTEGER,target_user_id INTEGER,metadata_json TEXT);
INSERT INTO users VALUES(1,'resident','pending'),(2,'resident','pending'),(3,'admin','verified');");
$id=str_repeat('a',32);$foreign=str_repeat('b',32);
$db->prepare('INSERT INTO registration_intakes VALUES(?,1,1,?)')->execute([$id,'awaiting_biometrics']);
$db->prepare('INSERT INTO registration_intakes VALUES(?,2,1,?)')->execute([$foreign,'awaiting_biometrics']);
$notice=fn($event='submitted',$revision=1,$intake=null)=>ResidentNotificationService::queueRegistration($db,$intake??$id,$revision,$event);
$count=fn($table)=>(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
denyNotice(fn()=>$notice(),'transaction required');
$db->beginTransaction();$notice();$notice();$db->commit();
checkNotice($count('user_notifications')===1&&$count('admin_action_audit_logs')===1,'same event replay is one notice/audit');
checkNotice((int)$db->query('SELECT user_id FROM user_notifications')->fetchColumn()===1,'owner derived from intake');
checkNotice($db->query('SELECT verification_status FROM users WHERE id=1')->fetchColumn()==='pending','notice never activates account');
$db->beginTransaction();
foreach([fn()=>$notice('forged'),fn()=>$notice('submitted',2),fn()=>$notice('submitted',1,'../../private'),fn()=>$notice('submitted',1,str_repeat('f',32)),fn()=>$notice('automatically_approved')]as $bad)denyNotice($bad,'invalid event/revision/reference/state fails closed');
$db->rollBack();
checkNotice($count('user_notifications')===1,'failed events create no notice');
$db->beginTransaction();$notice('submitted',1,$foreign);$db->commit();
checkNotice((int)$db->query('SELECT user_id FROM user_notifications ORDER BY id DESC')->fetchColumn()===2,'other intake always uses its own owner');
$db->beginTransaction();$db->exec("UPDATE registration_intakes SET current_revision=2 WHERE user_id=1");$notice('resubmitted',2);$notice('resubmitted',2);$db->commit();
checkNotice($count('user_notifications')===3,'same-account next revision records one resubmission notice');
$db->beginTransaction();$db->exec("UPDATE users SET verification_status='verified' WHERE id=1");$notice('automatically_approved',2);$notice('automatically_approved',2);$db->commit();
checkNotice($count('user_notifications')===4,'one activation notice after actual transaction state change');
checkNotice(str_contains((string)$db->query('SELECT message FROM user_notifications ORDER BY id DESC')->fetchColumn(),'Sign in again'),'fresh login instruction, no credential in notice');
$db->beginTransaction();denyNotice(fn()=>$notice('submitted',2),'verified cannot emit pending submission');$db->rollBack();
foreach(['user_notifications','admin_action_audit_logs']as $target){
    $before=$count('user_notifications');$audits=$count('admin_action_audit_logs');
    $db->exec("CREATE TRIGGER synthetic_failure BEFORE INSERT ON $target BEGIN SELECT RAISE(ABORT,'FICTIONAL insert fault'); END");
    $db->beginTransaction();$db->exec("UPDATE users SET verification_status='verified' WHERE id=2");
    denyNotice(fn()=>$notice('automatically_approved',1,$foreign),'notice/audit fault propagated to caller');$db->rollBack();
    checkNotice($db->query('SELECT verification_status FROM users WHERE id=2')->fetchColumn()==='pending'&&$count('user_notifications')===$before&&$count('admin_action_audit_logs')===$audits,'account, notice and audit roll back together');
    $db->exec('DROP TRIGGER synthetic_failure');
}
$db->beginTransaction();$db->exec('UPDATE registration_intakes SET user_id=3 WHERE user_id=1');denyNotice(fn()=>$notice('automatically_approved',2),'admin account cannot receive resident activation notice');$db->rollBack();
$public=json_encode($db->query('SELECT title,message FROM user_notifications')->fetchAll(PDO::FETCH_ASSOC));
foreach(['@','OTP','password','confidence','evidence_sha256',$id,$foreign]as $secret)checkNotice(!str_contains($public,$secret),'no private value in public notice: '.$secret);
foreach(['RegistrationIntakeSubmissionService.php'=>['pending_submission_recorded','same_account_resubmitted'],'kyc/AutomaticApproval.php'=>['genuine_kyc_account_approved']]as $file=>$markers){
    $source=file_get_contents(__DIR__.'/../services/'.$file);
    checkNotice(str_contains($source,'ResidentNotificationService::queueRegistration('),'actual orchestrator linked: '.$file);
    foreach($markers as $marker)checkNotice(strpos($source,$marker)<strrpos($source,'ResidentNotificationService::queueRegistration('),'notice follows operation record inside transaction');
}
$before=$count('user_notifications');
$db->beginTransaction();$db->exec("UPDATE registration_intakes SET workflow_state='admin_review',current_revision=3 WHERE user_id=2");
$notice('submitted',3,$foreign);$notice('submitted',3,$foreign);$db->commit();
checkNotice($count('user_notifications')===$before+1,'manual-review submission records exactly one notice');
$db->beginTransaction();$db->exec("UPDATE users SET verification_status='verified' WHERE id=2");
denyNotice(fn()=>$notice('automatically_approved',3,$foreign),'manual-review queue cannot fabricate an automatic-approval notice');$db->rollBack();
checkNotice($db->query('SELECT verification_status FROM users WHERE id=2')->fetchColumn()==='pending','manual notice never activates applicant');
echo json_encode(['status'=>'PASS','checks'=>$checks,'database'=>'sqlite::memory:','external_calls'=>0,'native_approval_transaction'=>'NOT TESTED']),PHP_EOL;

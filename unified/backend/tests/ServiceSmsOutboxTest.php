<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['sqlite'])exit(2);
require_once __DIR__.'/../services/ServiceSmsOutbox.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$checks=0;
function sc(bool $ok):void{global $checks;if(!$ok)throw new RuntimeException('SERVICE_SMS_OUTBOX_CHECK_FAILED');$checks++;}
function sd(callable $f):void{try{$f();}catch(Throwable){sc(true);return;}sc(false);}
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT,phone_number TEXT);CREATE TABLE document_requests(id INTEGER PRIMARY KEY,user_id INTEGER,status TEXT);CREATE TABLE document_request_status_log(document_request_id INTEGER);CREATE TABLE registration_intakes(public_id TEXT,user_id INTEGER,current_revision INTEGER);CREATE TABLE admin_action_audit_logs(id INTEGER PRIMARY KEY,action_type TEXT,actor_user_id INTEGER,target_user_id INTEGER,metadata_json TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);INSERT INTO users VALUES(1,'admin','verified','09000000001'),(2,'resident','verified','09000000002'),(3,'resident','verified','09000000003');INSERT INTO document_requests VALUES(1,2,'approved');INSERT INTO document_request_status_log VALUES(1);INSERT INTO registration_intakes VALUES('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',2,1);");
sd(fn()=>ServiceSmsOutbox::document($db,1,1));
$db->beginTransaction();ServiceSmsOutbox::document($db,1,1);ServiceSmsOutbox::document($db,1,1);$db->commit();
sc((int)$db->query('SELECT COUNT(*) FROM admin_action_audit_logs')->fetchColumn()===1);
$key=json_decode($db->query('SELECT metadata_json FROM admin_action_audit_logs')->fetchColumn(),true)['delivery_key'];$calls=0;$saved=null;
$sender=function($phone,$message,$owner,$delivery)use(&$calls,&$saved,$db):bool{sc(!$db->inTransaction());$calls++;$saved=$delivery;return true;};
sc(ServiceSmsOutbox::dispatch($db,1,$key,null)['status']==='queued_provider_not_authorized');
sd(fn()=>ServiceSmsOutbox::dispatch($db,3,$key,$sender));sc($calls===0);
sc(ServiceSmsOutbox::dispatch($db,1,$key,$sender)['status']==='provider_accepted_delivery_unconfirmed');sc($calls===1&&$saved===$key);
sc(ServiceSmsOutbox::dispatch($db,1,$key,$sender)['status']==='absent_or_already_reserved_no_resend'&&$calls===1);
$db->beginTransaction();ServiceSmsOutbox::registrationApproved($db,1,str_repeat('a',32),1);ServiceSmsOutbox::registrationApproved($db,1,str_repeat('a',32),1);$db->commit();
$key=json_decode($db->query("SELECT metadata_json FROM admin_action_audit_logs WHERE action_type='service_sms_queued' ORDER BY id DESC LIMIT 1")->fetchColumn(),true)['delivery_key'];
$fail=function()use(&$calls):bool{$calls++;throw new RuntimeException('INERT_TIMEOUT');};
sc(ServiceSmsOutbox::dispatch($db,1,$key,$fail)['status']==='delivery_unknown');sc(ServiceSmsOutbox::dispatch($db,1,$key,$fail)['status']==='absent_or_already_reserved_no_resend'&&$calls===2);
$before=(int)$db->query('SELECT COUNT(*) FROM admin_action_audit_logs')->fetchColumn();$db->beginTransaction();$db->exec("UPDATE document_requests SET status='released' WHERE id=1;INSERT INTO document_request_status_log VALUES(1)");ServiceSmsOutbox::document($db,1,1);$db->rollBack();sc((int)$db->query('SELECT COUNT(*) FROM admin_action_audit_logs')->fetchColumn()===$before);
// A later status cycle may return to the same text. It must not make an older
// queued notification current again; compare the persisted workflow version.
$db->beginTransaction();$db->exec("INSERT INTO document_requests VALUES(2,2,'approved');INSERT INTO document_request_status_log VALUES(2)");ServiceSmsOutbox::document($db,1,2);$db->commit();
$staleKey=json_decode($db->query("SELECT metadata_json FROM admin_action_audit_logs WHERE action_type='service_sms_queued' ORDER BY id DESC LIMIT 1")->fetchColumn(),true)['delivery_key'];
$db->exec('INSERT INTO document_request_status_log VALUES(2),(2)');$priorCalls=$calls;
sc(ServiceSmsOutbox::dispatch($db,1,$staleKey,$sender)['status']==='superseded_not_dispatched');sc($calls===$priorCalls);
$db->beginTransaction();ServiceSmsOutbox::document($db,1,2);$db->commit();
$freshKey=json_decode($db->query("SELECT metadata_json FROM admin_action_audit_logs WHERE action_type='service_sms_queued' ORDER BY id DESC LIMIT 1")->fetchColumn(),true)['delivery_key'];
sc($freshKey!==$staleKey&&ServiceSmsOutbox::dispatch($db,1,$freshKey,$sender)['status']==='provider_accepted_delivery_unconfirmed');
echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'ACTUAL_SQLITE_SERVICE_COMMIT_OUTBOX_WITH_INERT_SENDER','sms_sent'=>0,'provider_requests'=>0,'production_changed'=>false]),PHP_EOL;

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['sqlite'])exit(2);
require_once __DIR__.'/../services/AppointmentConfirmation.php';
require_once __DIR__.'/../services/AppointmentWorkflowException.php';
require_once __DIR__.'/../services/DocumentPickupNotification.php';
require_once __DIR__.'/../services/ResidentNotificationService.php';
require_once __DIR__.'/../services/TextBeeCommittedDelivery.php';
require_once __DIR__.'/../services/CommittedServiceSmsDispatch.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$checks=0;
function hc(bool $v):void{global $checks;if(!$v)throw new RuntimeException('TEXTBEE_OUTBOX_HANDOFF_FAILED');$checks++;}
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT,phone_number TEXT);CREATE TABLE appointments(id INTEGER PRIMARY KEY,user_id INTEGER);CREATE TABLE complaints(id INTEGER PRIMARY KEY,user_id INTEGER);CREATE TABLE document_requests(id INTEGER PRIMARY KEY,user_id INTEGER,status TEXT);CREATE TABLE admin_action_audit_logs(id INTEGER PRIMARY KEY,action_type TEXT,actor_user_id INTEGER,target_user_id INTEGER,metadata_json TEXT);INSERT INTO users VALUES(1,'admin','verified','09000000001'),(2,'resident','verified','09000000002');INSERT INTO appointments VALUES(1,2);INSERT INTO complaints VALUES(1,2);INSERT INTO document_requests VALUES(1,2,'ready_for_pickup');");
$db->exec("CREATE TABLE document_request_status_log(document_request_id INTEGER);CREATE TABLE registration_intakes(public_id TEXT,user_id INTEGER,current_revision INTEGER);INSERT INTO document_requests VALUES(2,2,'approved');INSERT INTO document_request_status_log VALUES(2);INSERT INTO registration_intakes VALUES('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',2,1);");
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-textbee-handoff-'.bin2hex(random_bytes(8));mkdir($root,0700);$file=$root.DIRECTORY_SEPARATOR.'textbee-delivery-ledger.json';$now=time();$posts=0;$deliveryKeys=[];$ok=false;
$usage=['plan'=>['name'=>'free','interval'=>null,'price'=>null],'status'=>'active','paymentHold'=>false,'messages'=>['today'=>['used'=>0,'limit'=>50,'remaining'=>50],'period'=>['used'=>0,'limit'=>300,'remaining'=>300,'startedAt'=>gmdate('Y-m-01\T00:00:00\Z'),'resetsAt'=>gmdate('Y-m-01\T00:00:00\Z',strtotime('first day of next month UTC'))]]];
$ledger=new TextBeeCommittedDelivery($file,str_repeat('a',64),str_repeat('b',24),str_repeat('k',32),function($scope,$owner,$key)use($db):bool{hc(!$db->inTransaction());hc($owner===2);return true;},fn()=>['observed_at'=>time(),'body'=>$usage],function($request)use(&$posts,&$deliveryKeys,$db):array{hc(!$db->inTransaction());hc(count($request['body']['recipients'])===1);$deliveryKeys[]=substr($request['headers']['Idempotency-Key'],4);$posts++;return ['status'=>200,'body'=>json_encode(['data'=>['success'=>true,'recipientCount'=>1,'smsBatchId'=>str_repeat('c',24)]])];});
try{
    $cases=[['appointment_notice_queued','appointment_id','appointment',fn($sender)=>AppointmentConfirmation::dispatch($db,1,1,$sender)],['complaint_notice_queued','complaint_id','complaint_update',fn($sender)=>ResidentNotificationService::dispatchComplaint($db,1,1,$sender)],['document_pickup_queued','request_id','document_pickup',fn($sender)=>DocumentPickupNotification::dispatch($db,1,1,$sender)]];
    foreach($cases as [$action,$field,$scope,$dispatch]){
        $key=hash('sha256','FICTIONAL COMMITTED '.$action);VerificationService::auditLogStrict($db,$action,1,2,[$field=>1,'delivery_key'=>$key,'message'=>'FICTIONAL '.$scope,'status'=>'queued_not_dispatched']);
        $dispatch($ledger->sender($scope));hc(end($deliveryKeys)===$key);$before=$posts;$dispatch($ledger->sender($scope));hc($posts===$before);
    }
    hc($posts===3&&count(array_unique($deliveryKeys))===3);
    $factory=fn(string $scope):Closure=>$ledger->sender($scope);
    $db->beginTransaction();ServiceSmsOutbox::document($db,2,2);$db->commit();
    hc(CommittedServiceSmsDispatch::document($db,2,2)['status']==='queued_provider_not_authorized'&&$posts===3);
    hc(CommittedServiceSmsDispatch::document($db,2,2,$factory)['status']==='provider_accepted_delivery_unconfirmed');
    hc(CommittedServiceSmsDispatch::document($db,2,2,$factory)['status']==='absent_or_already_reserved_no_resend'&&$posts===4);
    $db->beginTransaction();ServiceSmsOutbox::registrationApproved($db,1,str_repeat('a',32),1);$db->commit();
    $decision=['registration_status'=>'verified','manual_decision'=>true,'intake_id'=>str_repeat('a',32)];
    hc(CommittedServiceSmsDispatch::registration($db,1,array_replace($decision,['registration_status'=>'rejected']),$factory)['status']==='no_approved_activation_notification'&&$posts===4);
    hc(CommittedServiceSmsDispatch::registration($db,1,$decision,$factory)['status']==='provider_accepted_delivery_unconfirmed');
    hc(CommittedServiceSmsDispatch::registration($db,1,$decision,$factory)['status']==='absent_or_already_reserved_no_resend'&&$posts===5);
    $db->beginTransaction();hc(CommittedServiceSmsDispatch::document($db,2,2,$factory)['status']==='notification_unconfirmed_inspect_no_automatic_retry'&&$db->inTransaction()&&$posts===5);$db->rollBack();
    hc($posts===5&&count(array_unique($deliveryKeys))===5);$ok=true;
    echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'ACTUAL_SQLITE_COMMIT_TO_NATIVE_FILE_RESERVATION_TO_INERT_HTTP_CONTRACT','provider_requests'=>0,'sms_sent'=>0,'production_changed'=>false]),PHP_EOL;
}finally{if($ok){if(is_file($file))unlink($file);rmdir($root);}}

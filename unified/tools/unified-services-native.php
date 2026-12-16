<?php
declare(strict_types=1);
/** Future admitted disposable campaign ONLY. No standalone launcher or genuine authority. */
if(PHP_SAPI!=='cli'||!isset($db,$c,$root)||($mode??null)!=='services'
    ||($c['environment']??null)!=='isolated-development'||($c['provider_dispatch_enabled']??null)!==false
    ||($c['mail_transport']??null)!=='fake')throw new RuntimeException('NATIVE_SERVICES_CONTEXT_REQUIRED');
$phase='SERVICES_SCHEMA';Module01AProfile::verify($db);
require_once __DIR__.'/../backend/migrations/UnifiedDocumentSchema.php';
require_once __DIR__.'/../backend/migrations/UnifiedServicePolicySchema.php';
require_once __DIR__.'/../backend/services/DocumentWorkflowService.php';
require_once __DIR__.'/../backend/services/UnifiedServerAuthority.php';
require_once __DIR__.'/../backend/services/UnifiedAnalytics.php';
require_once __DIR__.'/../backend/services/ComplaintWorkflowService.php';
require_once __DIR__.'/../backend/services/AppointmentWorkflowService.php';
require_once __DIR__.'/../backend/tests/DocumentServicePolicyFixture.php';
$checks=[];$check=static function(bool $pass,string $name)use(&$checks):void{
    $checks[]=['check'=>$name,'status'=>$pass?'PASS':'FAIL'];if(!$pass)throw new RuntimeException('NATIVE_SERVICES_CHECK_FAILED');
};
$count=(int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('document_fee_versions','document_request_fees','document_requester_checks','document_receipts','document_receipt_events','document_finance_audit','document_request_policy_snapshots','document_requester_contexts','document_eligibility_decisions')")->fetchColumn();
$check($count===0,'all nine additive finance/policy tables absent before exclusive migration');
foreach(UnifiedDocumentSchema::statements('mysql')as $sql)$db->exec($sql);
foreach(UnifiedServicePolicySchema::statements('mysql')as $sql)$db->exec($sql);
$admin=$db->query("SELECT id FROM users WHERE email='admin@fixture.invalid' AND role='admin' AND verification_status='verified'")->fetchColumn();
$resident=$db->query("SELECT id FROM users WHERE email='resident@fixture.invalid' AND role='resident' AND verification_status='verified'")->fetchColumn();
$check($admin!==false&&$resident!==false,'fictional verified seed accounts retained');$admin=(int)$admin;$resident=(int)$resident;
$db->prepare("INSERT INTO residents(user_id,first_name,last_name,masterlist_status,verification_status,record_source) VALUES(?,'SYNTHETIC','LEGACY FIXTURE','active','verified','synthetic_test')")->execute([$resident]);$residentId=(int)$db->lastInsertId();
$phase='SERVICES_CONFIGURATION';$c['document_service_policy']=DocumentServicePolicyFixture::configuration();
foreach($c['document_service_policy']['services']as &$service){
    $service['automatic_approval_enabled']=true;$service['processing_required']=false;
    $service['automatic_rules']=['version'=>'stored-facts.v1','conditions'=>[
        ['field'=>'resident.verification_status','operator'=>'equals','value'=>'verified'],
        ['field'=>'resident.masterlist_status','operator'=>'equals','value'=>'active']],
        'supporting_checks'=>['fictional_original'=>['field'=>'resident.last_name','operator'=>'equals','value'=>'LEGACY FIXTURE']]];
}unset($service);
$c['staff_capabilities']=[$admin=>['fees.configure','requester.verify','receipts.issue','receipts.reconcile','cashier.collect','cashier.reconcile','documents.print','documents.eligibility']];
$c['approved_service_policies']=['fees.configure'=>['SYNTHETIC-POLICY'],'requester.verify'=>['SYNTHETIC-POLICY'],'cashier.collect'=>['SYNTHETIC-CASHIER'],'cashier.reconcile'=>['SYNTHETIC-CASHIER']];
$c['document_cashier']=['contract'=>'document-physical-cashier.v1','approved'=>true,'synthetic_only'=>true,
    'approval_reference'=>'SYNTHETIC-CASHIER','approval_sha256'=>hash('sha256','FICTIONAL CASHIER NOT AUTHORITY'),'expires_at'=>time()+1800];
$configFile=getenv('OROCONNECT_UNIFIED_CONFIG');
if(realpath($configFile)!==realpath($root.DIRECTORY_SEPARATOR.'configuration.json'))throw new RuntimeException('NATIVE_CONFIG_BINDING_REQUIRED');
$h=fopen($configFile,'r+b');if(!$h)throw new RuntimeException('NATIVE_CONFIG_UNAVAILABLE');
try{if(!flock($h,LOCK_EX))throw new RuntimeException('NATIVE_CONFIG_BUSY');$raw=json_encode($c,JSON_THROW_ON_ERROR);if(fwrite($h,$raw)!==strlen($raw)||!ftruncate($h,strlen($raw))||!fflush($h))throw new RuntimeException('NATIVE_CONFIG_WRITE_UNCERTAIN');}finally{fclose($h);}
if(!defined('OROCONNECT_UNIFIED_ACTIVE'))define('OROCONNECT_UNIFIED_ACTIVE',true);
$authority=UnifiedServerAuthority::fromConfiguration($c);$finance=new DocumentFinanceService($db,$authority);
$compliance=DocumentComplianceService::forRuntime($db);$policyPin=$compliance->policy->sha256;
$pickup=function(int $id,string $operation)use($compliance,$admin):void{$compliance->recordRequester($admin,$id,
    ['stage'=>'pickup','attendee_type'=>'resident','proof_codes'=>['fictional_original_seen'],'requirements'=>['fictional_original'=>'seen'],
     'expected_check_id'=>null,'outcome'=>'verified','reason_code'=>'owner_matched','policy_ref'=>'SYNTHETIC-POLICY','operation_id'=>$operation]);};
$create=function(string $type,string $key)use($db,$admin,$resident,$residentId,$finance,$policyPin):array{
    $business=$type==='Barangay Business Clearance'?['application_type'=>'new','business_name'=>'SYNTHETIC ONLY','business_location'=>'FICTIONAL LOCATION','owner_manager'=>'FICTIONAL OWNER','postal_address'=>'FICTIONAL ADDRESS']:[];
    return DocumentWorkflowService::create($db,$admin,$resident,$residentId,$type,'FICTIONAL TEST PURPOSE',$business,'walk_in',$key,'other','FICTIONAL TEST PURPOSE',$finance->fee($type)['id'],$policyPin);
};
$phase='SERVICES_DOCUMENTS';$records=[];
foreach(array_keys(DocumentRequestCatalog::services())as $i=>$type){
    $db->prepare('INSERT INTO document_types(name,is_active) VALUES(?,1)')->execute([$type]);$amount=$type==='Certificate of Indigency'?0:12500;
    $finance->configureFee($admin,$type,$amount,'SYNTHETIC-POLICY','native-fee-'.str_repeat((string)$i,20));
    $created=$create($type,'native-request-'.str_repeat((string)$i,20));$id=(int)$created['request']['id'];
    $check($created['request']['status']==='approved'&&$created['eligibility']['automatically_approved'],'native automatic eligible approval without routine administrator decision '.$i);
    $check($finance->summary($resident,$id)['amount_centavos']===$amount,'exact immutable fee snapshot '.$i);
    DocumentWorkflowService::updateStatus($db,$admin,$id,'ready_for_pickup','approved','FICTIONAL TEST');
    try{DocumentWorkflowService::updateStatus($db,$admin,$id,'released','ready_for_pickup','');throw new RuntimeException('NATIVE_PICKUP_CHECK_BYPASSED');}
    catch(DocumentWorkflowException $e){$check($e->httpStatus===409,'ready before cash; release still needs pickup proof '.$i);}
    $pickup($id,'native-pickup-'.str_repeat((string)$i,20));$receipt=null;
    if($amount>0){
        try{DocumentWorkflowService::updateStatus($db,$admin,$id,'released','ready_for_pickup','');throw new RuntimeException('NATIVE_CASH_BYPASSED');}
        catch(DocumentWorkflowException $e){$check($e->httpStatus===409,'positive fee unpaid release denied '.$i);}
        $receipt=$finance->recordPhysicalPayment($admin,$id,$amount,true,'native-cash-'.str_repeat((string)$i,20));
        $check($finance->recordPhysicalPayment($admin,$id,$amount,true,'native-cash-'.str_repeat((string)$i,20))['id']===$receipt['id'],'physical cash retry yields one receipt '.$i);
    }
    DocumentWorkflowService::updateStatus($db,$admin,$id,'released','ready_for_pickup','');
    $history=DocumentWorkflowService::statusHistory($db,$resident,$id,false);
    $check($history['current_status']==='released'&&$history['history_matches_current_status'],'native requester/cash/status/audit lifecycle '.$i);
    if($amount===0){$q=$db->prepare('SELECT COUNT(*) FROM document_receipts WHERE request_id=?');$q->execute([$id]);$check((int)$q->fetchColumn()===0,'free document has no paid receipt');}
    $records[]=['request_id'=>$id,'receipt_id'=>$receipt['id']??null,'amount_centavos'=>$amount];
}
$phase='SERVICES_REVERSALS';foreach(['refund','void']as $kind){
    $op='native-'.$kind.'-'.str_repeat('a',20);$created=$create('Barangay Certification',$op.'-request');$id=(int)$created['request']['id'];
    DocumentWorkflowService::updateStatus($db,$admin,$id,'ready_for_pickup','approved','FICTIONAL TEST');$pickup($id,$op.'-pickup');
    $receipt=$finance->recordPhysicalPayment($admin,$id,12500,true,$op.'-cash');
    $reversed=$finance->recordPhysicalReversal($admin,$receipt['id'],$kind,'clerical_error',true,$op.'-reverse');$state=$kind==='refund'?'refunded':'voided';
    $check($reversed['status']===$state&&$reversed['amount_centavos']===12500,'physical reversal preserves amount');
    $check($finance->recordPhysicalReversal($admin,$receipt['id'],$kind,'clerical_error',true,$op.'-reverse')['status']===$state,'physical reversal idempotent');
    try{DocumentWorkflowService::updateStatus($db,$admin,$id,'released','ready_for_pickup','');throw new RuntimeException('NATIVE_REVERSED_RELEASE_ADMITTED');}
    catch(DocumentWorkflowException $e){$check($e->httpStatus===409,'reversed payment cannot release');}
    $records[]=['request_id'=>$id,'receipt_id'=>$receipt['id'],'amount_centavos'=>12500,'status'=>$state];
}
$phase='SERVICES_APPOINTMENTS';$date=(new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$db->prepare("INSERT INTO barangay_officials(full_name,position,is_active,appointment_eligible) VALUES('FICTIONAL SCHEDULER','FICTIONAL OFFICE',1,1)")->execute();$official=(int)$db->lastInsertId();
$settings=AppointmentWorkflowService::settings($db,$date);
AppointmentWorkflowService::saveSettings($db,$admin,['date'=>$date,'start_working_time'=>'09:00','end_working_time'=>'11:00','expected_revision'=>$settings['revision'],'policy'=>array_replace(AppointmentSchedulePolicy::legacy(),['working_days'=>[1,2,3,4,5,6,7]])]);
$book=['date'=>$date,'reason'=>'FICTIONAL NATIVE TEST','official_id'=>$official,'request_key'=>'native-unified-booking-001'];
$appointment=AppointmentWorkflowService::book($db,$resident,$resident,$book);
$check($appointment['appointment']['status']==='approved'&&$appointment['appointment']['start_time']==='09:00:00','native earliest same-date automatic appointment');
$check(AppointmentWorkflowService::book($db,$resident,$resident,$book)['replayed'],'native booking replay');
AppointmentWorkflowService::cancel($db,$resident,(int)$appointment['appointment']['id']);
$phase='SERVICES_COMPLAINTS';$input=['category'=>'Noise','complaint_text'=>'FICTIONAL NATIVE CONCERN','request_key'=>'native-unified-complaint-001'];
$complaint=ComplaintWorkflowService::create($db,$resident,$input,null)['complaint'];$complaintId=(int)$complaint['id'];
$check($complaint['status']==='received'&&ComplaintWorkflowService::create($db,$resident,$input,null)['replayed'],'native automatic complaint receipt/replay');
foreach(['under_review','in_progress','resolved','closed']as $state){
    $change=['id'=>$complaintId,'expected_revision'=>$complaint['revision'],'status'=>$state,'reason'=>'FICTIONAL handling'];
    if($state==='resolved')$change['resolution']='FICTIONAL resolution';if($state==='closed')$change['closure_reason']='resolved';
    $complaint=ComplaintWorkflowService::update($db,$admin,$change,false)['complaint'];
}
$check(count($complaint['history'])===5,'native complaint receipt and handling history retained');
$phase='SERVICES_ANALYTICS';$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$analytics=(new UnifiedAnalytics($db))->dashboard($admin,$today,$today,[]);
$check($analytics['financial']['issued_count']===4&&$analytics['financial']['issued_centavos']===50000&&$analytics['financial']['refunded_centavos']===12500&&$analytics['financial']['voided_centavos']===12500&&$analytics['financial']['net_centavos']===25000,'four cash receipts; zero free receipt; reversals not revenue');
$check($analytics['details']['physical_payments']['collected_centavos']===50000,'actual physical-cash analytics integration');
$q=$db->prepare("SELECT COUNT(*) FROM users WHERE id IN (?,?) AND verification_status='verified'");$q->execute([$admin,$resident]);$check((int)$q->fetchColumn()===2,'seed account states preserved');
echo json_encode(['status'=>'PASS','checks'=>$checks,'records'=>$records,'eligibility_request_id'=>$records[0]['request_id'],'appointment_date'=>$date,'official_id'=>$official,'resident_user_id'=>$resident,'complaint_id'=>$complaintId,'genuine_payment_authority'=>false,'seed_account_statuses_preserved'=>true],JSON_THROW_ON_ERROR),PHP_EOL;

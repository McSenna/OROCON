<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['sqlite'])exit(2);
require __DIR__.'/DocumentEligibilityCompletionTest.php';
require_once __DIR__.'/../services/DocumentWorkflowService.php';
require_once __DIR__.'/../services/DocumentPolicyEligibilitySource.php';
require_once __DIR__.'/../services/DocumentResidentProfile.php';
require_once __DIR__.'/../services/DocumentPickupNotification.php';
require_once __DIR__.'/../services/DocumentServiceCatalog.php';
require_once __DIR__.'/../services/SMSService.php';
require_once __DIR__.'/../services/TemplatePreviewService.php';
$start=$checks;
foreach(['middle_name TEXT','suffix TEXT','birthdate TEXT','house_no TEXT','purok TEXT','address TEXT','civil_status TEXT','nationality TEXT']as $column)$db->exec('ALTER TABLE residents ADD COLUMN '.$column);
foreach(['application_type TEXT','business_location TEXT','owner_manager TEXT','postal_address TEXT']as $column)$db->exec('ALTER TABLE business_clearance_details ADD COLUMN '.$column);
foreach(['id INTEGER','description TEXT']as $column)$db->exec('ALTER TABLE document_types ADD COLUMN '.$column);
$db->exec("ALTER TABLE users ADD COLUMN phone_number TEXT DEFAULT '09999999999'");
$db->exec('CREATE TABLE face_verification_logs(user_id INTEGER,verification_status TEXT)');
$db->exec('CREATE TABLE user_notifications(id INTEGER PRIMARY KEY,user_id INTEGER,title TEXT,message TEXT)');
$db->exec("CREATE TRIGGER synthetic_schema_timestamp AFTER INSERT ON document_requests WHEN NEW.created_at IS NULL BEGIN UPDATE document_requests SET created_at=CURRENT_TIMESTAMP WHERE id=NEW.id; END");
$db->exec("UPDATE residents SET birthdate='2000-01-02',house_no='1',purok='Purok 1',address='FICTIONAL TEST ADDRESS' WHERE id=1");
$autoSettings=$settings;
foreach($autoSettings['services'] as &$service){
    $service['automatic_approval_enabled']=true;
    $service['processing_required']=false; // Explicit fictional ordinary-service policy; pickup proof remains required.
    // FICTIONAL TEST RULES. These never claim actual business/indigency eligibility.
    $service['automatic_rules']=['version'=>'stored-facts.v1','conditions'=>[
        ['field'=>'resident.verification_status','operator'=>'equals','value'=>'verified'],
        ['field'=>'resident.masterlist_status','operator'=>'equals','value'=>'active']],
        'supporting_checks'=>['fictional_original'=>['field'=>'resident.last_name','operator'=>'equals','value'=>'SAMPLE']]];
}unset($service);
$autoPolicy=new DocumentServicePolicy($autoSettings,true);$autoCompliance=new DocumentComplianceService($db,$autoPolicy,$authority);
$purposes=['Barangay Certification'=>'employment_requirement','Certificate of Indigency'=>'medical_assistance','Barangay Business Clearance'=>'new_business_registration'];
$business=['application_type'=>'new','business_name'=>'FICTIONAL DEMO SHOP','business_location'=>'FICTIONAL TEST ADDRESS','owner_manager'=>'FICTIONAL SAMPLE','postal_address'=>'FICTIONAL TEST ADDRESS'];
$created=[];
foreach(DocumentRequestCatalog::services() as $name=>$definition){
    if($s->fee($name)===null)$s->configureFee(1,$name,$name==='Certificate of Indigency'?0:10000,'SYNTHETIC-fee','automation-fee-'.hash('sha256',$name));
    $purpose=$purposes[$name];$resolved=DocumentRequestCatalog::resolvePurpose($name,$purpose,null);
    $v=DocumentWorkflowService::create($db,2,2,null,$name,$resolved['purpose'],$name==='Barangay Business Clearance'?$business:[],'online','automation-create-'.hash('sha256',$name),$purpose,null,$s->fee($name)['id'],$autoPolicy->sha256,$autoCompliance);
    $id=(int)$v['request']['id'];$created[$name]=$id;
    check($v['request']['status']==='approved'&&$v['eligibility']['automatically_approved'],'actual submission auto approves '.$name.' without staff or cash');
    check($db->query('SELECT approved_by FROM document_requests WHERE id='.$id)->fetchColumn()===null,'server approval does not invent an administrator signatory');
    $autoCompliance->authorizePrint(1,$id,DocumentServicePolicy::TEMPLATES[$name]);check(true,'current eligible request can be prepared before pickup/payment');
    $saved=$autoCompliance->generationFields($id);check($saved['first_name']==='FICTIONAL'&&$saved['last_name']==='SAMPLE','PDF input uses saved verified applicant');
    $issue=DocumentPrintPolicy::issueDate(new DateTimeImmutable('2026-12-04'));
    $pdfFields=array_replace($saved,['full_name'=>'FICTIONAL SAMPLE','age'=>DocumentPrintPolicy::ageOn($saved['birthdate']??null,$issue)]);
    $pdf=match($name){'Barangay Certification'=>TemplatePreviewService::renderCertificationPdf($pdfFields,$issue),'Certificate of Indigency'=>TemplatePreviewService::renderIndigencyPdf($pdfFields,$issue),default=>TemplatePreviewService::renderBusinessClearancePdf($pdfFields,$issue)};
    check(str_starts_with($pdf['content'],'%PDF-')&&str_contains($pdf['content'],$name==='Barangay Business Clearance'?'FICTIONAL DEMO SHOP':'FICTIONAL SAMPLE'),'actual saved-field PDF generation '.$name);
    if($name==='Barangay Business Clearance')check($saved['business_name']===$business['business_name'],'business PDF uses saved request details');
    $replay=DocumentWorkflowService::create($db,2,2,null,$name,$resolved['purpose'],$name==='Barangay Business Clearance'?$business:[],'online','automation-create-'.hash('sha256',$name),$purpose,null,$s->fee($name)['id'],$autoPolicy->sha256,$autoCompliance);
    check($replay['replayed']&&(int)$replay['request']['id']===$id,'replay neither resubmits nor reevaluates');
    check(DocumentWorkflowService::updateStatus($db,1,$id,'approved','approved','',$autoCompliance)['replayed'],'same-status response does not reapprove');
}
// The existing idempotent status response is allowed; no second approval occurs.
$id=$created['Barangay Certification'];$r=$autoCompliance->request($id);
$profile=DocumentResidentProfile::owned($db,2,'Barangay Certification');
check($profile['fields']['full_name']==='FICTIONAL SAMPLE'&&str_contains($profile['fields']['complete_address'],'FICTIONAL TEST ADDRESS'),'owned profile provides name/address without reentry');
check(!array_key_exists('nationality',$profile['fields']),'unneeded demographic not disclosed or relabelled citizenship');
rejects(fn()=>DocumentResidentProfile::owned($db,4,'Barangay Certification'),'foreign/missing resident profile denied',403);
rejects(fn()=>DocumentResidentProfile::owned($db,3,'Barangay Certification'),'pending resident cannot request verified information',403);
$catalog=DocumentServiceCatalog::read($db,$autoPolicy,2);check(count($catalog)===3&&$catalog[0]['applicant']['fields']['last_name']==='SAMPLE','catalogue returns only current owned profile');
$saved=$autoCompliance->generationFields($id);$db->exec("UPDATE residents SET last_name='EDITED AFTER REQUEST' WHERE id=1");
check($autoCompliance->generationFields($id)===$saved,'request-time PDF values survive later resident edits');
rejects(fn()=>$autoCompliance->authorizePrint(1,$id,'certification.pdf'),'changed identity blocks stale approval use',409);
$db->exec("UPDATE residents SET last_name='SAMPLE' WHERE id=1");
$db->exec("UPDATE users SET verification_status='suspended' WHERE id=2");
rejects(fn()=>$autoCompliance->authorizePrint(1,$id,'certification.pdf'),'suspended account cannot reuse an older eligible decision',409);
$db->exec("UPDATE users SET verification_status='verified' WHERE id=2");
check(DocumentPrintPolicy::ageOn($saved['birthdate'],new DateTimeImmutable('2026-12-04'))==='26','saved birth date produces actual issuance-date age');
$pur='employment_requirement';$label=DocumentRequestCatalog::resolvePurpose($type,$pur,null)['purpose'];
rejects(fn()=>DocumentWorkflowService::create($db,4,2,null,$type,$label,[],'online',null,$pur,null,null,$autoPolicy->sha256,$autoCompliance),'cross-account submission denied',403);
rejects(fn()=>DocumentWorkflowService::create($db,3,3,null,$type,$label,[],'online',null,$pur,null,null,$autoPolicy->sha256,$autoCompliance),'unverified account denied',403);
rejects(fn()=>DocumentWorkflowService::create($db,2,2,null,'Barangay Business Clearance','New Business Registration',[],'online',null,'new_business_registration'),'missing business-specific details rejected',422);
rejects(fn()=>DocumentWorkflowService::create($db,2,2,null,$type,$label,[],'online',null,$pur,null,str_repeat('0',32),$autoPolicy->sha256,$autoCompliance),'stale fee cannot create or approve',409);
$db->exec("UPDATE residents SET first_name='' WHERE id=1");
rejects(fn()=>DocumentWorkflowService::create($db,1,2,1,$type,$label,[],'walk_in',null,$pur,null,$s->fee($type)['id'],$autoPolicy->sha256,$autoCompliance),'missing mandatory profile returns correction',422);
$db->exec("UPDATE residents SET first_name='FICTIONAL' WHERE id=1");
foreach(['absent','ineligible','inactive','uncertain']as $mode){
    $settings2=$autoSettings;
    if($mode==='absent')unset($settings2['services'][$type]['automatic_rules']);
    if($mode==='ineligible')$settings2['services'][$type]['automatic_rules']['conditions'][]=['field'=>'resident.last_name','operator'=>'equals','value'=>'ANOTHER FICTIONAL NAME'];
    if($mode==='uncertain')$settings2['services'][$type]['automatic_rules']['conditions'][]=['field'=>'resident.civil_status','operator'=>'present'];
    if($mode==='inactive')$db->exec("UPDATE residents SET verification_status='pending' WHERE id=1");
    $p2=new DocumentServicePolicy($settings2,true);$c2=new DocumentComplianceService($db,$p2,$authority);
    $v=DocumentWorkflowService::create($db,1,2,1,$type,$label,[],'walk_in',null,$pur,null,$s->fee($type)['id'],$p2->sha256,$c2);
    check($v['request']['status']==='pending'&&!$v['eligibility']['automatically_approved'],$mode.' evidence cannot auto approve');
    rejects(fn()=>DocumentWorkflowService::updateStatus($db,1,(int)$v['request']['id'],'approved','pending','',$c2),'routine staff approval cannot bypass automatic-policy exception',409);
    rejects(fn()=>DocumentWorkflowService::updateStatus($db,1,(int)$v['request']['id'],'in_progress','pending','',$c2) // harmless exception preparation alone is not eligibility
        && $c2->authorizePrint(1,(int)$v['request']['id'],'certification.pdf'),'pending exception cannot print approved template');
    $db->exec("UPDATE residents SET verification_status='verified' WHERE id=1");
}
$separateReview=$autoSettings;$separateReview['services'][$type]['processing_required']=true;
$reviewPolicy=new DocumentServicePolicy($separateReview,true);$reviewCompliance=new DocumentComplianceService($db,$reviewPolicy,$authority);
$v=DocumentWorkflowService::create($db,1,2,1,$type,$label,[],'walk_in',null,$pur,null,$s->fee($type)['id'],$reviewPolicy->sha256,$reviewCompliance);$reviewId=(int)$v['request']['id'];
check($v['request']['status']==='approved','required separate processing proof does not reintroduce manual approval at submission');
rejects(fn()=>$reviewCompliance->authorizePrint(1,$reviewId,'certification.pdf'),'separately mandatory processing proof cannot be silently bypassed',409);
$reviewCompliance->recordRequester(1,$reviewId,array_replace($input,['expected_check_id'=>null,'operation_id'=>'automation-separate-processing']));
$reviewCompliance->authorizePrint(1,$reviewId,'certification.pdf');check(true,'explicit processing-proof policy honored before printing');
foreach(['field'=>'resident.citizenship','operator'=>'sql','support'=>false]as $bad=>$value){
    $broken=$autoSettings;
    if($bad==='support')$broken['services'][$type]['automatic_rules']['supporting_checks']=[];
    else $broken['services'][$type]['automatic_rules']['conditions'][0][$bad]=$value;
    rejects(fn()=>new DocumentServicePolicy($broken,true),'unapproved field/operator/incomplete supporting rules rejected',503);
}
$count=(int)$db->query('SELECT COUNT(*) FROM document_requests')->fetchColumn();
$db->exec("CREATE TRIGGER automation_failure BEFORE INSERT ON admin_action_audit_logs WHEN NEW.action_type='document_automatic_eligibility' BEGIN SELECT RAISE(ABORT,'SYNTHETIC AUDIT FAILURE'); END");
rejects(fn()=>DocumentWorkflowService::create($db,1,2,1,$type,$label,[],'walk_in',null,$pur,null,$s->fee($type)['id'],$autoPolicy->sha256,$autoCompliance),'audit failure rolls back whole submission');
check((int)$db->query('SELECT COUNT(*) FROM document_requests')->fetchColumn()===$count,'no orphan request survives automatic approval failure');$db->exec('DROP TRIGGER automation_failure');
// Prepare before cash; immutable outbox is part of the same transition.
$beforeReceipts=(int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id='.$id)->fetchColumn();
$v=DocumentWorkflowService::updateStatus($db,1,$id,'ready_for_pickup','approved','',$autoCompliance);
check($v['request']['status']==='ready_for_pickup'&&$beforeReceipts===0,'ready transition does not require advance cash');
check($db->query('SELECT approved_by FROM document_requests WHERE id='.$id)->fetchColumn()===null,'staff preparation does not rewrite automatic approval as manual');
check((int)$db->query('SELECT COUNT(*) FROM user_notifications WHERE user_id=2')->fetchColumn()===1,'one owned pickup in-app notice committed');
check(DocumentPickupNotification::dispatch($db,1,$id,null)['status']==='queued_provider_not_authorized','unconfigured SMS remains queued; no fake success');
$calls=0;$sender=function($phone,$message,$owner)use(&$calls){$calls++;check($owner===2&&str_contains($message,'PHP 150.00')&&str_contains($message,'Barangay Hall')&&str_contains($message,'#'),'SMS uses actual type/reference/saved amount and pickup place');return true;};
$v=DocumentPickupNotification::dispatch($db,1,$id,$sender);check($v['status']==='provider_accepted_delivery_unconfirmed','provider acceptance does not claim handset delivery');
check(DocumentPickupNotification::dispatch($db,1,$id,$sender)['status']==='already_reserved_no_resend'&&$calls===1,'repeat dispatch never sends twice');
check(DocumentWorkflowService::updateStatus($db,1,$id,'ready_for_pickup','ready_for_pickup','',$autoCompliance)['replayed'],'ready replay preserves outbox');
rejects(fn()=>DocumentWorkflowService::updateStatus($db,1,$id,'released','ready_for_pickup','',$autoCompliance),'release still requires pickup proof/payment',409);
$pickup2=array_replace($input,['stage'=>'pickup','expected_check_id'=>null,'operation_id'=>'automation-pickup-paid']);$autoCompliance->recordRequester(1,$id,$pickup2);
rejects(fn()=>DocumentWorkflowService::updateStatus($db,1,$id,'released','ready_for_pickup','',$autoCompliance),'pickup proof alone does not pay positive fee',409);
require_once __DIR__.'/../services/UnifiedServerAuthority.php';
$cashConfig=['environment'=>'isolated-development','staff_capabilities'=>[1=>['cashier.collect','requester.verify','receipts.issue']],
    'approved_service_policies'=>['cashier.collect'=>['SYNTHETIC-CASHIER'],'requester.verify'=>['SYNTHETIC']],
    'document_cashier'=>['contract'=>'document-physical-cashier.v1','approved'=>true,'synthetic_only'=>true,'approval_reference'=>'SYNTHETIC-CASHIER','approval_sha256'=>hash('sha256','fictional only'),'expires_at'=>time()+300]];
$cashAuthority=UnifiedServerAuthority::fromConfiguration($cashConfig);$cash=new DocumentFinanceService($db,$cashAuthority);
$receipt=$cash->recordPhysicalPayment(1,$id,15000,true,'automation-cash-paid');
check($receipt['payment_method']==='Cash'&&(int)$db->query("SELECT owner_user_id FROM document_receipts WHERE request_id=".$id)->fetchColumn()===2,'actual fictional physical cash produces owned receipt');
check(DocumentWorkflowService::updateStatus($db,1,$id,'released','ready_for_pickup','',$autoCompliance,$cashAuthority)['request']['status']==='released','paid pickup releases with retained receipt and proof');
$free=$created['Certificate of Indigency'];DocumentWorkflowService::updateStatus($db,1,$free,'ready_for_pickup','approved','',$autoCompliance);
$autoCompliance->recordRequester(1,$free,array_replace($pickup2,['operation_id'=>'automation-free-pickup']));
check(DocumentWorkflowService::updateStatus($db,1,$free,'released','ready_for_pickup','',$autoCompliance,$cashAuthority)['request']['status']==='released','approved zero fee releases without payment receipt');
check((int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id='.$free)->fetchColumn()===0,'free service never invents paid receipt');
$smsFree=DocumentPickupNotification::compose(['id'=>$free,'document_type'=>'Certificate of Indigency'],['amount_centavos'=>0]);check(str_contains($smsFree,'no payment required'),'free pickup SMS states no payment required');
$businessId=$created['Barangay Business Clearance'];DocumentWorkflowService::updateStatus($db,1,$businessId,'ready_for_pickup','approved','',$autoCompliance);
$unknown=0;$failed=function()use(&$unknown){$unknown++;throw new RuntimeException('synthetic transport uncertainty');};
check(DocumentPickupNotification::dispatch($db,1,$businessId,$failed)['status']==='delivery_unknown','transport error recorded as unknown');
DocumentPickupNotification::dispatch($db,1,$businessId,$failed);check($unknown===1,'uncertain transmission is never automatically retried');
check(SMSService::documentPickupSender()===null,'no runtime/provider authorization means no real sender');
rejects(fn()=>DocumentPickupNotification::dispatch($db,2,$businessId,$sender),'resident cannot dispatch a staff pickup notice',403);
rejects(fn()=>TemplatePreviewService::renderCertificationPdf(['full_name'=>str_repeat('FICTIONAL ',100)],$issue),'oversized print values fail visibly rather than clip silently');
// Transactional outbox failure rolls back readiness, not the approved request.
$v=DocumentWorkflowService::create($db,1,2,1,$type,$label,[],'walk_in',null,$pur,null,$s->fee($type)['id'],$autoPolicy->sha256,$autoCompliance);$rollbackId=(int)$v['request']['id'];
$notifications=(int)$db->query('SELECT COUNT(*) FROM user_notifications')->fetchColumn();
$db->exec("CREATE TRIGGER pickup_queue_failure BEFORE INSERT ON admin_action_audit_logs WHEN NEW.action_type='document_pickup_queued' BEGIN SELECT RAISE(ABORT,'SYNTHETIC OUTBOX FAILURE'); END");
rejects(fn()=>DocumentWorkflowService::updateStatus($db,1,$rollbackId,'ready_for_pickup','approved','',$autoCompliance),'durable queue failure rolls back readiness');
check($autoCompliance->request($rollbackId)['status']==='approved'&&(int)$db->query('SELECT COUNT(*) FROM user_notifications')->fetchColumn()===$notifications,'no partial ready notification or status survives rollback');$db->exec('DROP TRIGGER pickup_queue_failure');
DocumentWorkflowService::updateStatus($db,1,$rollbackId,'ready_for_pickup','approved','',$autoCompliance);
$db->exec("CREATE TRIGGER pickup_result_failure BEFORE INSERT ON admin_action_audit_logs WHEN NEW.action_type='document_pickup_dispatch_result' BEGIN SELECT RAISE(ABORT,'SYNTHETIC RESULT FAILURE'); END");
$sent=0;$callback=function()use(&$sent){$sent++;return true;};
rejects(fn()=>DocumentPickupNotification::dispatch($db,1,$rollbackId,$callback),'result-audit failure preserves uncertain dispatch reservation');$db->exec('DROP TRIGGER pickup_result_failure');
check(DocumentPickupNotification::dispatch($db,1,$rollbackId,$callback)['status']==='already_reserved_no_resend'&&$sent===1,'crash after accepted send cannot cause a second send');
check(DocumentPickupNotification::status($db,$rollbackId)['status']==='reserved_delivery_unknown','uncertain evidence remains visible for reconciliation');
check((int)$db->query("SELECT COUNT(*) FROM users WHERE verification_status='verified'")->fetchColumn()===4,'document flow never activates an account');
echo json_encode(['status'=>'PASS','additional_checks'=>$checks-$start,'total_checks'=>$checks,'database'=>'SQLite memory only','network_calls'=>0,'real_sms_delivery'=>'NOT TESTED','real_policy'=>'NOT CONFIGURED']),PHP_EOL;

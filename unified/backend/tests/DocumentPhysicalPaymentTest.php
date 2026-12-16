<?php
declare(strict_types=1);
// SQLite memory ONLY; no database server, HTTP, real cash or institution approval.
if(defined('UNIFIED_NATIVE_TEST_ACTIVE')||extension_loaded('pdo_mysql'))throw new RuntimeException('SQLITE_ONLY_TEST_REQUIRED');
require __DIR__.'/analytics-assistant.php';
require_once __DIR__.'/../services/UnifiedServerAuthority.php';
require_once __DIR__.'/../services/DocumentServiceCatalog.php';
$start=$checks;$users=(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
$day=(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$initialFinancial=(new UnifiedAnalytics($db))->dashboard(1,$day,$day)['financial_events'];
$config=['environment'=>'isolated-development','staff_capabilities'=>[1=>['fees.configure','requester.verify','cashier.collect','receipts.issue','cashier.reconcile','receipts.reconcile']],
    'approved_service_policies'=>['cashier.collect'=>['SYNTHETIC-CASHIER'],'requester.verify'=>['SYNTHETIC']],
    'document_cashier'=>['contract'=>'document-physical-cashier.v1','approved'=>true,'synthetic_only'=>true,
        'approval_reference'=>'SYNTHETIC-CASHIER','approval_sha256'=>hash('sha256','fictional approval; not real authority'),'expires_at'=>time()+300]];
$cash=new DocumentFinanceService($db,UnifiedServerAuthority::fromConfiguration($config));
function readyCashRequest(PDO $db,DocumentFinanceService $cash,int $id):array {
    $cash->recordRequester(1,$id,'verified','owner_matched','SYNTHETIC','cashier-requester-'.$id);
    $db->prepare("UPDATE document_requests SET status='ready_for_pickup' WHERE id=?")->execute([$id]);
    return $db->query('SELECT * FROM document_requests WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);
}
check($s->canConfigureFee(1)&&!$s->canConfigureFee(2)&&!$s->canConfigureFee(5),'price changes only granted admins');
request($db,$s,300,$type);$amount=$s->summary(2,300)['amount_centavos'];
check($amount>0&&(int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id=300')->fetchColumn()===0,'request creates saved fee, not paid receipt');
$terms=$cash->summary(2,300);
$noPolicy=$config;$noPolicy['approved_service_policies']['cashier.collect']=[];
$unapprovedCash=new DocumentFinanceService($db,UnifiedServerAuthority::fromConfiguration($noPolicy));
check(!$unapprovedCash->summary(1,300)['can_record_cash'],'private mode flag alone does not confer collection policy authorization');
rejects(fn()=>$unapprovedCash->recordPhysicalPayment(1,300,$amount,true,'physical-no-policy'),'missing actual cashier policy admission denied',403);
check($terms['payment_method']==='Pay upon pickup'&&$terms['payment_location']==='Barangay Hall'&&$terms['payment_required']===true,'resident gets physical payment terms');
check(!$terms['can_record_cash']&&!$terms['cashier_enabled'],'resident cannot gain collection permission');
rejects(fn()=>$cash->recordPhysicalPayment(2,300,$amount,true,'physical-owner-denial'),'resident cannot confirm paid',403);
rejects(fn()=>$cash->recordPhysicalPayment(5,300,$amount,true,'physical-admin-denial'),'ungranted admin cannot collect',403);
rejects(fn()=>$s->recordPhysicalPayment(1,300,$amount,true,'physical-mode-denial'),'existing external authority cannot impersonate cashier mode',403);
rejects(fn()=>$cash->recordPhysicalPayment(1,300,$amount,true,'physical-not-ready-1'),'pending request not collected',409);
foreach([false,null,1,'true']as $v)rejects(fn()=>$cash->recordPhysicalPayment(1,300,$amount,$v,'physical-not-confirmed'),'explicit actual cash confirmation required');
foreach([$amount-1,$amount+1]as $v)rejects(fn()=>$cash->recordPhysicalPayment(1,300,$v,true,'physical-wrong-amount'),'no underpayment or modified fee',409);
foreach([(string)$amount,(float)$amount,true,-1]as $v)rejects(fn()=>$cash->recordPhysicalPayment(1,300,$v,true,'physical-invalid-type'),'strict integer centavos');
$db->exec("UPDATE document_requests SET status='ready_for_pickup' WHERE id=300");
rejects(fn()=>$cash->recordPhysicalPayment(1,300,$amount,true,'physical-no-requester'),'requester verification required',409);
$row=readyCashRequest($db,$cash,300);
$s->configureFee(1,$type,$amount+500,'SYNTHETIC-future-fee','physical-fee-version-2');
check($cash->summary(2,300)['amount_centavos']===$amount,'later configured price cannot alter existing request');
request($db,$s,301,$type);check($cash->summary(2,301)['amount_centavos']===$amount+500,'new requests use new fee');
rejects(fn()=>$cash->assertRelease($row),'positive price still requires actual payment',409);
$r=$cash->recordPhysicalPayment(1,300,$amount,true,'physical-payment-300');
check($r['payment_method']==='Cash'&&$r['payment_location']==='Barangay Hall'&&$r['amount_centavos']===$amount,'cash recorded with owned digital receipt');
check($r['document_kind']==='payment_record_not_an_official_tax_receipt','does not claim fiscal authority');
check($cash->recordPhysicalPayment(1,300,$amount,true,'physical-payment-300')['id']===$r['id'],'same operation replay returns same receipt');
rejects(fn()=>$cash->recordPhysicalPayment(1,300,$amount,true,'physical-different-300'),'different operation cannot duplicate collection',409);
check((int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id=300')->fetchColumn()===1,'exactly one physical payment receipt');
check((int)$db->query("SELECT COUNT(*) FROM document_finance_audit WHERE request_id=300 AND event_type='physical_cash_received'")->fetchColumn()===1,'exactly one collection audit');
check($cash->ownedReceipt(2,$r['id'])['id']===$r['id'],'resident owns receipt');
rejects(fn()=>$cash->ownedReceipt(4,$r['id']),'foreign receipt denied',404);
rejects(fn()=>$cash->summary(4,300),'foreign payment summary denied',404);
$cash->assertRelease($row);check(true,'actual internally recorded cash releases without external ledger');
$db->beginTransaction();$db->exec("DELETE FROM document_finance_audit WHERE request_id=300 AND event_type='physical_cash_received'");
rejects(fn()=>$cash->assertRelease($row),'receipt alone without collection audit is insufficient',409);$db->rollBack();
$db->beginTransaction();$db->exec('UPDATE document_receipts SET amount_centavos=1 WHERE request_id=300');
rejects(fn()=>$cash->assertRelease($row),'tampered collection amount cannot release',409);$db->rollBack();
request($db,$s,302,'Certificate of Indigency');$free=readyCashRequest($db,$cash,302);
$cash->assertRelease($free);check(true,'approved zero-price request releases without payment or waiver import');
check($cash->summary(2,302)['payment_required']===false&&$cash->summary(2,302)['receipt']===null,'free summary does not claim paid');
rejects(fn()=>$cash->recordPhysicalPayment(1,302,0,true,'physical-free-302'),'free document must not collect cash',409);
check((int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id=302')->fetchColumn()===0,'free document has no fabricated paid receipt');
request($db,$s,303,$type,false);readyCashRequest($db,$cash,303);
rejects(fn()=>$cash->recordPhysicalPayment(1,303,$amount,true,'physical-unknown-303'),'unknown price not treated as zero',409);
$row301=readyCashRequest($db,$cash,301);
$db->exec("CREATE TRIGGER physical_audit_failure BEFORE INSERT ON document_finance_audit BEGIN SELECT RAISE(ABORT,'synthetic audit failure'); END");
rejects(fn()=>$cash->recordPhysicalPayment(1,301,$amount+500,true,'physical-payment-301'),'audit failure rolls back collection');
check((int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id=301')->fetchColumn()===0,'no receipt without atomic audit');$db->exec('DROP TRIGGER physical_audit_failure');
$db->beginTransaction();$cash->recordPhysicalPayment(1,301,$amount+500,true,'physical-payment-301');$db->rollBack();
check((int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id=301')->fetchColumn()===0,'outer transaction rollback preserved');
$r301=$cash->recordPhysicalPayment(1,301,$amount+500,true,'physical-payment-301');
check($db->query('SELECT status FROM document_requests WHERE id=301')->fetchColumn()==='ready_for_pickup','cash collection never silently releases a document');
$collected=(new UnifiedAnalytics($db))->dashboard(1,$day,$day)['financial_events'];
check($collected['recorded_centavos']-$initialFinancial['recorded_centavos']===$amount+$amount+500,'analytics sums actual collections exactly once; free and failed entries excluded');
$db->exec("UPDATE document_requests SET status='released' WHERE id=300");
check($cash->recordPhysicalPayment(1,300,$amount,true,'physical-payment-300')['id']===$r['id'],'lost-response reconciliation does not recollect after release');
foreach([[],['document_cashier'=>null]]as $override){
 $no=$config;unset($no['document_cashier']);$a=UnifiedServerAuthority::fromConfiguration(array_replace($no,$override));
 rejects(fn()=>(new DocumentFinanceService($db,$a))->recordPhysicalPayment(1,301,$amount+500,true,'physical-not-admitted'),'default disabled cashier',403);
}
foreach([['approved'=>false],['synthetic_only'=>false],['expires_at'=>time()-1],['approval_sha256'=>'bad'],['approval_reference'=>'bad policy reference'],['contract'=>'online-checkout']]as $bad){
 $c=$config;$c['document_cashier']=array_replace($c['document_cashier'],$bad);
 rejects(fn()=>UnifiedServerAuthority::fromConfiguration($c),'invalid unapproved or wrong-mode cashier configuration');
}
$before=(new UnifiedAnalytics($db))->dashboard(1,$day,$day)['financial_events'];
rejects(fn()=>$cash->recordPhysicalReversal(2,$r['id'],'refund','cancelled_request',true,'physical-refund-300'),'resident refund denied',403);
rejects(fn()=>$cash->recordPhysicalReversal(1,$r['id'],'refund','cancelled_request',false,'physical-refund-300'),'unconfirmed refund denied');
$refunded=$cash->recordPhysicalReversal(1,$r['id'],'refund','cancelled_request',true,'physical-refund-300');
check($refunded['status']==='refunded'&&count($refunded['reversal_history'])===1,'authorized full physical refund retains history');
check($cash->recordPhysicalReversal(1,$r['id'],'refund','cancelled_request',true,'physical-refund-300')['status']==='refunded','refund idempotent');
rejects(fn()=>$cash->recordPhysicalReversal(1,$r['id'],'void','clerical_error',true,'physical-void-300'),'no second reversal',409);
rejects(fn()=>$cash->assertRelease($row),'refunded cash blocks release',409);
$void=$cash->recordPhysicalReversal(1,$r301['id'],'void','clerical_error',true,'physical-void-301');
check($void['status']==='voided','authorized full void recorded without online service');
rejects(fn()=>$cash->assertRelease($row301),'void blocks release',409);
$after=(new UnifiedAnalytics($db))->dashboard(1,$day,$day)['financial_events'];
check($after['refunded_centavos']-$before['refunded_centavos']===$amount,'analytics counts actual recorded physical refund');
check($after['voided_centavos']-$before['voided_centavos']===$amount+500,'analytics counts actual recorded physical void');
check($after['net_recorded_centavos']===$before['net_recorded_centavos']-$amount-($amount+500),'financial net accounts for both reversals');
$payload=['request_id'=>300,'amount_received_centavos'=>$amount,'cash_received_confirmed'=>true,'operation_id'=>'physical-json-001'];
check(RegistrationIntakeJson::decode(json_encode($payload),'finance_cash_payment','application/json')['valid'],'strict cash request contract accepted');
foreach(['owner_user_id'=>4,'paid'=>true,'approval_status'=>'approved','fee_version'=>'forged']as $k=>$v){
 check(!RegistrationIntakeJson::decode(json_encode($payload+[$k=>$v]),'finance_cash_payment','application/json')['valid'],'privileged cash field rejected '.$k);
}
check(!RegistrationIntakeJson::decode('{"request_id":300,"request_id":301}','finance_cash_payment','application/json')['valid'],'duplicate cash request keys rejected');
$db->exec('ALTER TABLE document_types ADD COLUMN id INTEGER');$db->exec('ALTER TABLE document_types ADD COLUMN description TEXT');
$catalog=DocumentServiceCatalog::read($db);check(count($catalog)===3,'exactly three current priced services');
foreach($catalog as $c)check($c['payment_method']==='Pay upon pickup'&&$c['payment_location']==='Barangay Hall'&&$c['total_amount_due_centavos']===($c['fee']['amount_centavos']??null),'catalogue terms and total from server fee');
check((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()===$users,'no account or activation changes');
require_once __DIR__.'/../services/PaymentRecordPdf.php';
$scratch=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oc-physical-receipt-'.bin2hex(random_bytes(8));
if(!mkdir($scratch,0700))throw new RuntimeException('PRIVATE_SYNTHETIC_PDF_SCRATCH_REQUIRED');
try{
 $pdf=PaymentRecordPdf::render($cash->ownedReceipt(2,$r['id']),$scratch);
 check(str_starts_with($pdf,'%PDF-')&&strlen($pdf)>1000,'actual private physical-payment PDF generated');
 check(str_contains(DocumentFinanceService::printable($r),'Cash received at Barangay Hall'),'physical collection terms included in printable record');
}finally{foreach(glob($scratch.DIRECTORY_SEPARATOR.'*')as $file)unlink($file);rmdir($scratch);}
echo json_encode(['status'=>'PASS','physical_payment_checks'=>$checks-$start,'inherited_checks'=>$start,'database'=>'sqlite::memory:','native_database_started'=>false,'network_calls'=>0]),PHP_EOL;

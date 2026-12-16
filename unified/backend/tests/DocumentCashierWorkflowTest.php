<?php
declare(strict_types=1);
// Reuse the actual existing fee/receipt/reversal service and disposable schema.
// The inherited checks are reported separately; do not add overlapping totals.
require __DIR__.'/unified-workflows.php';
require_once __DIR__.'/../services/DocumentCashierExport.php';
require_once __DIR__.'/../services/UnifiedServerAuthority.php';
$before=$checks;$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oc-internal-ledger-'.bin2hex(random_bytes(8));
if(!mkdir($dir,0700))throw new RuntimeException('SYNTHETIC_FIXTURE_UNAVAILABLE');
$file=$dir.DIRECTORY_SEPARATOR.'fictional.json';$at=time();
$entries=[];
$p=['contract'=>'document-cashier-export.v1','approved'=>true,'synthetic_only'=>true,'approval_reference'=>'FICTIONAL-INTERNAL-CASHIER',
    'approval_sha256'=>str_repeat('d',64),'expires_at'=>$at+240,'max_age_seconds'=>240,'export_file'=>$file,'export_sha256'=>str_repeat('0',64)];
$make=function()use(&$entries,$p,$file,$at,$db):DocumentFinanceService{
    $raw=TrustedFactEnvelope::json(['contract'=>'document-cashier-records.v1','approval_sha256'=>$p['approval_sha256'],
        'synthetic_only'=>true,'exported_at'=>$at,'expires_at'=>$at+180,'records'=>$entries]);
    file_put_contents($file,$raw);chmod($file,0600);
    return new DocumentFinanceService($db,UnifiedServerAuthority::fromConfiguration(['environment'=>'isolated-development',
        'staff_capabilities'=>['1'=>['receipts.issue','receipts.reconcile','requester.verify']],
        'approved_service_policies'=>['requester.verify'=>['SYNTHETIC']],
        'document_ledger'=>array_replace($p,['export_sha256'=>hash('sha256',$raw)])]));
};
$entry=function(string $ref,int $id,int $amount,string $kind='payment',?string $receipt=null,?string $reverse=null)use($at):array{
    return ['reference'=>$ref,'kind'=>$kind,'request_id'=>$id,'owner_user_id'=>2,'resident_id'=>1,'amount_centavos'=>$amount,
        'currency'=>'PHP','state'=>'settled','receipt_id'=>$receipt,'reverses_reference'=>$reverse,'settled_at'=>$at-1,'source_record_reference'=>'SOURCE-'.$ref];
};
try{
    $fee=$s->fee($type)['amount_centavos'];request($db,$s,190,$type);request($db,$s,191,$type);request($db,$s,192,$type);
    $entries=[$entry('FICTIONAL-CASH-190',190,$fee),$entry('FICTIONAL-CASH-191',191,$fee),$entry('FICTIONAL-BAD-AMOUNT',192,1)];
    $cash=$make();
    rejects(fn()=>$cash->issueReceipt(2,190,'FICTIONAL-CASH-190','cashier-resident-denied-1'),'resident cannot authorize collection',403);
    rejects(fn()=>$cash->issueReceipt(1,191,'FICTIONAL-CASH-190','cashier-wrong-request-01'),'cashier reference bound to correct request',409);
    rejects(fn()=>$cash->issueReceipt(1,192,'FICTIONAL-BAD-AMOUNT','cashier-fee-mismatch-001'),'ledger cannot replace immutable fee',409);
    check((int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id>=190')->fetchColumn()===0,'failed internal imports rolled back');
    $first=$cash->issueReceipt(1,190,'FICTIONAL-CASH-190','cashier-payment-190-once');
    check($first['status']==='issued'&&$first['amount_centavos']===$fee,'actual finance issues owned payment record');
    check($cash->issueReceipt(1,190,'FICTIONAL-CASH-190','cashier-payment-190-once')['id']===$first['id'],'same operation returns immutable result');
    rejects(fn()=>$cash->issueReceipt(1,190,'FICTIONAL-CASH-190','cashier-payment-190-other'),'different operation cannot duplicate payment',409);
    rejects(fn()=>$cash->ownedReceipt(4,$first['id']),'other resident cannot obtain record',404);
    $cash->recordRequester(1,190,'verified','owner_matched','SYNTHETIC','cashier-requester-190-01');
    $requestRow=$db->query('SELECT * FROM document_requests WHERE id=190')->fetch(PDO::FETCH_ASSOC);$cash->assertRelease($requestRow);
    check(true,'requester and settlement satisfy existing release prerequisites');
    $second=$cash->issueReceipt(1,191,'FICTIONAL-CASH-191','cashier-payment-191-once');
    $entries[]=$entry('FICTIONAL-REFUND-190',190,$fee,'refund',$first['id'],'FICTIONAL-CASH-190');
    $entries[]=$entry('FICTIONAL-VOID-191',191,$fee,'void',$second['id'],'FICTIONAL-CASH-191');
    $cash=$make();
    rejects(fn()=>$cash->assertRelease($requestRow),'new source reversal blocks release BEFORE local reconciliation',503);
    check($cash->ownedReceipt(2,$first['id'])['status']==='issued','historical view remains distinct from current settlement');
    $refunded=$cash->changeReceipt(1,$first['id'],'refund','FICTIONAL-REFUND-190','cancelled_request','cashier-refund-190-once');
    check($refunded['status']==='refunded','full refund connected to original record');
    check($cash->changeReceipt(1,$first['id'],'refund','FICTIONAL-REFUND-190','cancelled_request','cashier-refund-190-once')['status']==='refunded','reversal replay does not duplicate');
    $voided=$cash->changeReceipt(1,$second['id'],'void','FICTIONAL-VOID-191','clerical_error','cashier-void-191-once');
    check($voided['status']==='voided','trusted void retained');
    rejects(fn()=>$cash->assertRelease($requestRow),'reversed payment cannot release document',409);
    check((int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id IN(190,191)')->fetchColumn()===2,'original receipts retained');
    check((int)$db->query('SELECT COUNT(*) FROM document_receipt_events WHERE receipt_id IN(SELECT id FROM document_receipts WHERE request_id IN(190,191))')->fetchColumn()===2,'exactly one immutable reversal for each record');
    check(count($refunded['reversal_history'])===1&&count($voided['reversal_history'])===1,'history visible');
    check(!str_contains(json_encode($cash->ownedReceipt(2,$first['id']),JSON_THROW_ON_ERROR),'SOURCE-'),'private ledger source omitted from public view');
    echo json_encode(['status'=>'PASS','additional_checks'=>$checks-$before,'inherited_checks'=>$before,
        'database'=>'SQLite memory only','network_calls'=>0,'genuine_financial_records'=>0]),PHP_EOL;
}finally{if(is_file($file))unlink($file);rmdir($dir);}

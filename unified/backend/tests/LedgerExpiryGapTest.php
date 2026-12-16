<?php
declare(strict_types=1);
require __DIR__.'/unified-workflows.php';
$start=$checks;
request($db,$s,130,$type);$amount=$s->fee($type)['amount_centavos'];$kind=$amount===0?'waiver':'payment';
$authority->add('FICTIONAL-EXPIRED',130,$amount,$kind);$authority->facts['FICTIONAL-EXPIRED']['expires_at']=time()-1;
rejects(fn()=>$s->issueReceipt(1,130,'FICTIONAL-EXPIRED','expired-ledger-operation-001'),'expired fact cannot commit receipt',409);
check((int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id=130')->fetchColumn()===0,'receipt rolled back');
check((int)$db->query("SELECT COUNT(*) FROM document_finance_audit WHERE request_id=130 AND event_type='receipt_issued'")->fetchColumn()===0,'audit rolled back with expired receipt');
$authority->add('FICTIONAL-FRESH',130,$amount,$kind);$authority->facts['FICTIONAL-FRESH']['expires_at']=time()+60;
$r=$s->issueReceipt(1,130,'FICTIONAL-FRESH','fresh-ledger-operation-0001');
$authority->add('FICTIONAL-REFUND-EXPIRED',130,$amount,'refund',$r['id']);$authority->facts['FICTIONAL-REFUND-EXPIRED']['expires_at']=time()-1;
rejects(fn()=>$s->changeReceipt(1,$r['id'],'refund','FICTIONAL-REFUND-EXPIRED','clerical_error','expired-refund-operation-01'),'expired reversal cannot commit',409);
check($s->ownedReceipt(2,$r['id'])['status']==='issued','original receipt retained');
check((int)$db->query("SELECT COUNT(*) FROM document_receipt_events WHERE receipt_id='".$r['id']."'")->fetchColumn()===0,'expired event rolled back');
echo json_encode(['status'=>'PASS','additional_checks'=>$checks-$start,'total_checks'=>$checks,'database'=>'synthetic SQLite in-memory','network_calls'=>0]),PHP_EOL;

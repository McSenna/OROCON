<?php
declare(strict_types=1);
// Synthetic-only SQLite transactions and private OS-temp signed test envelopes.
require __DIR__.'/analytics-assistant.php';
require_once __DIR__.'/../services/UnifiedServerAuthority.php';
require_once __DIR__.'/../services/DocumentLedgerInbox.php';
require_once __DIR__.'/../services/DocumentWorkflowService.php';
$start=$checks;
$now=time();$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-unified-ledger-test-'.bin2hex(random_bytes(8));
if (!mkdir($root,0700)) throw new RuntimeException('PRIVATE_TEST_DIRECTORY_UNAVAILABLE');
$keyPath=$root.DIRECTORY_SEPARATOR.'fictional.key';$key=random_bytes(32);
$files=[];
function privateTestFile(string $p,string $body): void {
    global $files;
    $h=fopen($p,'xb');if (!$h) throw new RuntimeException('EXCLUSIVE_TEST_FILE_REQUIRED');
    try {if (fwrite($h,$body)!==strlen($body)) throw new RuntimeException('TEST_WRITE_FAILED');}finally{fclose($h);}
    chmod($p,0600);$files[]=$p;
}
privateTestFile($keyPath,$key);
$policy=['contract'=>'document-ledger-inbox.v1','approved'=>true,'synthetic_only'=>true,
    'approval_reference'=>'SYNTHETIC-NOT-INSTITUTIONAL-APPROVAL','approval_sha256'=>hash('sha256','FICTIONAL-POLICY'),
    'issuer'=>'fictional-cashier','max_age_seconds'=>60,'expires_at'=>$now+600,'directory'=>$root,'key_file'=>$keyPath];
$canonical=static fn($v)=>json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$base=['contract'=>'document-ledger-fact.v1','issuer'=>$policy['issuer'],'approval_sha256'=>$policy['approval_sha256'],
    'synthetic_only'=>true,'reference'=>'SYNTHETIC-settlement-90','kind'=>'payment','request_id'=>90,
    'owner_user_id'=>2,'resident_id'=>1,'amount_centavos'=>15000,'currency'=>'PHP','state'=>'settled','receipt_id'=>null,
    'source_evidence_sha256'=>hash('sha256','FICTIONAL-SOURCE-EVIDENCE'),'issued_at'=>$now-1,'expires_at'=>$now+30];
$write=function(array $changes=[],?Closure $alter=null)use($base,$root,$key,$canonical):array {
    $p=array_replace($base,$changes);$payload=$canonical($p);
    $raw=$canonical(['payload'=>$payload,'hmac_sha256'=>hash_hmac('sha256',$payload,$key)]);
    if ($alter) $raw=$alter($raw,$payload);
    $path=$root.DIRECTORY_SEPARATOR.hash('sha256',$p['reference']).'.json';privateTestFile($path,$raw);return [$p,$raw];
};
try {
    $inbox=new DocumentLedgerInbox($policy,true);
    check($inbox->resolve('missing',$now)===null,'missing ledger fact cannot settle');
    check($inbox->resolve('../../private',$now)===null,'reference never used as file path');
    $made=$write();$fact=$inbox->resolve($base['reference'],$now);
    check($fact['evidence_sha256']===hash('sha256',$canonical($made[0])),'complete signed fact retained by digest');
    check(!str_contains(json_encode($fact),'fictional.key')&&!isset($fact['source_evidence_sha256']),'private source details omitted');
    request($db,$s,90,$type);
    $config=['environment'=>'isolated-development','document_ledger'=>$policy,
        'staff_capabilities'=>[1=>['receipts.issue','receipts.reconcile']]];
    $composed=new DocumentFinanceService($db,UnifiedServerAuthority::fromConfiguration($config));
    $issued=$composed->issueReceipt(1,90,$base['reference'],'signed-receipt-0001');
    check($issued['status']==='issued'&&$issued['amount_centavos']===15000,'runtime-composed signed fact issues exact synthetic receipt');
    check($composed->issueReceipt(1,90,$base['reference'],'signed-receipt-0001')['id']===$issued['id'],'signed fact replay remains one receipt');
    $db->exec('UPDATE document_requests SET resident_id=999 WHERE id=90');
    check(!in_array($issued['id'],array_column($composed->receipts(2),'id'),true),'changed resident binding hides resident list record');
    rejects(fn()=>$composed->ownedReceipt(2,$issued['id']),'changed resident binding blocks resident PDF',404);
    check($composed->ownedReceipt(1,$issued['id'])['id']===$issued['id'],'admin retains historical financial audit access');
    $write(['reference'=>'SYNTHETIC-refund-90','kind'=>'refund','receipt_id'=>$issued['id']]);
    check($composed->changeReceipt(1,$issued['id'],'refund','SYNTHETIC-refund-90','clerical_error','signed-refund-0001')['status']==='refunded','reversal binds original receipt owner/resident despite later request change');
    $db->exec('UPDATE document_requests SET resident_id=1 WHERE id=90');
    $s->recordRequester(1,90,'verified','owner_matched','SYNTHETIC','signed-requester-0001');
    $db->exec('UPDATE document_requests SET resident_id=999 WHERE id=90');
    check($s->summary(2,90)['requester_outcome']==='not_checked','changed requester binding never displays stale verified outcome');
    $db->exec('UPDATE document_requests SET resident_id=1 WHERE id=90');
    $i=0;
    foreach ([['issuer'=>'wrong-issuer'],['approval_sha256'=>str_repeat('a',64)],['synthetic_only'=>false],
        ['request_id'=>'90'],['owner_user_id'=>true],['resident_id'=>0],['amount_centavos'=>'15000'],
        ['amount_centavos'=>-1],['currency'=>'USD'],['state'=>'pending'],['kind'=>'unsupported'],
        ['kind'=>'waiver'],['receipt_id'=>str_repeat('a',32)],['source_evidence_sha256'=>'bad'],
        ['issued_at'=>$now+1],['expires_at'=>$now],['issued_at'=>$now-120],['expires_at'=>$now+1000]]as $change) {
        $ref='SYNTHETIC-negative-'.++$i;$write(array_replace($change,['reference'=>$ref]));
        rejects(fn()=>$inbox->resolve($ref,$now),'signed fact still must satisfy exact semantic constraint '.$i,503);
    }
    foreach (['tamper','duplicate','noncanonical','extra']as $mode) {
        $ref='SYNTHETIC-envelope-'.$mode;
        $write(['reference'=>$ref],function($raw,$payload)use($mode,$key,$canonical) {
            return match($mode) {
                'tamper'=>str_replace('fictional-cashier','changed-cashier',$raw),
                'duplicate'=>'{"payload":"ignored",'.substr($raw,1),
                'noncanonical'=>" \n".$raw,
                'extra'=>$canonical(['payload'=>$payload,'hmac_sha256'=>hash_hmac('sha256',$payload,$key),'paid'=>true]),
            };
        });rejects(fn()=>$inbox->resolve($ref,$now),'invalid envelope '.$mode,503);
    }
    $ref='SYNTHETIC-payload-duplicate';
    $write(['reference'=>$ref],function($raw,$payload)use($key,$canonical){$payload='{"state":"pending",'.substr($payload,1);return $canonical(['payload'=>$payload,'hmac_sha256'=>hash_hmac('sha256',$payload,$key)]);});
    rejects(fn()=>$inbox->resolve($ref,$now),'signed duplicate payload keys rejected',503);
    foreach ([['approved'=>false],['synthetic_only'=>false],['max_age_seconds'=>0],['max_age_seconds'=>3601],['directory'=>__DIR__],['expires_at'=>0]]as $change) {
        rejects(fn()=>new DocumentLedgerInbox(array_replace($policy,$change),true),'policy bounds and private storage');
    }
    rejects(fn()=>new DocumentLedgerInbox($policy,false),'synthetic policy cannot enter genuine mode');
    check(UnifiedServerAuthority::fromConfiguration(['environment'=>'isolated-development'])->payment('anything')===null,'missing ledger stays denied');
    // A successful void is distinct from rejecting a second reversal. Exercise
    // the real signed adapter, transaction, retained row and release gate.
    request($db,$s,91,$type);
    $s->recordRequester(1,91,'verified','owner_matched','SYNTHETIC','void-requester-0001');
    $write(['reference'=>'SYNTHETIC-VOID-payment-91','request_id'=>91]);
    $voidReceipt=$composed->issueReceipt(1,91,'SYNTHETIC-VOID-payment-91','void-receipt-0001');
    $request91=$db->query('SELECT * FROM document_requests WHERE id=91')->fetch(PDO::FETCH_ASSOC);
    $composed->assertRelease($request91);check(true,'signed payment and current review satisfy gate before void');
    rejects(fn()=>$composed->changeReceipt(1,$voidReceipt['id'],'void','SYNTHETIC-MISSING-REVERSAL','clerical_error','void-event-000001'),'void cannot erase payment without trusted reversal',409);
    check($composed->ownedReceipt(2,$voidReceipt['id'])['status']==='issued','failed void preserves issued state');
    $write(['reference'=>'SYNTHETIC-VOID-wrong-91','request_id'=>91,'kind'=>'void','receipt_id'=>str_repeat('f',32)]);
    rejects(fn()=>$composed->changeReceipt(1,$voidReceipt['id'],'void','SYNTHETIC-VOID-wrong-91','clerical_error','void-event-000001'),'void proof must bind exact original receipt',409);
    $write(['reference'=>'SYNTHETIC-VOID-91','request_id'=>91,'kind'=>'void','receipt_id'=>$voidReceipt['id']]);
    $voided=$composed->changeReceipt(1,$voidReceipt['id'],'void','SYNTHETIC-VOID-91','clerical_error','void-event-000001');
    check($voided['status']==='voided'&&$voided['amount_centavos']===15000,'trusted void preserves original amount');
    check($composed->changeReceipt(1,$voidReceipt['id'],'void','SYNTHETIC-VOID-91','clerical_error','void-event-000001')['status']==='voided','same operation reconciles void idempotently');
    $q=$db->prepare('SELECT COUNT(*) FROM document_receipt_events WHERE receipt_id=?');$q->execute([$voidReceipt['id']]);
    check((int)$q->fetchColumn()===1,'void creates exactly one immutable reversal event');
    $q=$db->prepare('SELECT payment_ref,amount_centavos FROM document_receipts WHERE id=?');$q->execute([$voidReceipt['id']]);$originalVoid=$q->fetch(PDO::FETCH_ASSOC);
    check($originalVoid['payment_ref']==='SYNTHETIC-VOID-payment-91'&&(int)$originalVoid['amount_centavos']===15000,'void retains original financial source and row');
    rejects(fn()=>$composed->assertRelease($request91),'voided receipt blocks release',409);
    rejects(fn()=>$composed->changeReceipt(1,$voidReceipt['id'],'refund','SYNTHETIC-VOID-91','clerical_error','void-event-000002'),'refund cannot apply after void',409);
    check($composed->ownedReceipt(2,$voidReceipt['id'])['status']==='voided','owned payment read exposes actual void state');
    $db->exec("INSERT INTO users VALUES(7,'admin','pending','2026-12-03 00:00:00')");
    $authority->grants[7]=$authority->grants[1];
    rejects(fn()=>$s->configureFee(7,$type,0,'SYNTHETIC','pending-admin-fee01'),'capability cannot authorize pending admin',403);
    rejects(fn()=>$s->receipts(7),'pending admin cannot read financial records',403);
    rejects(fn()=>(new UnifiedAnalytics($db))->dashboard(7,'2026-12-02','2026-12-03'),'pending admin cannot read aggregates',403);
    $db->exec('ALTER TABLE document_requests ADD COLUMN updated_at DATETIME');
    $db->exec('CREATE TABLE document_request_status_log(id INTEGER,document_request_id INTEGER,previous_status TEXT,new_status TEXT,created_at DATETIME)');
    rejects(fn()=>DocumentWorkflowService::statusHistory($db,7,90,true),'pending admin cannot read request history',404);
    check(DocumentWorkflowService::statusHistory($db,1,90,true)['request_id']===90,'verified admin history preserved');
    $badEntry=['approved'=>true,'version'=>'v1','text'=>'Fictional approved guidance','service'=>[],
        'source_ref'=>'SYNTHETIC','sha256'=>hash('sha256','Fictional approved guidance'),'keywords'=>['certification']];
    check((new ServiceAssistant([$badEntry]))->answer('certification',fn()=>null)['sources']===[],'malformed service type excluded without exception');
    $badEntry['service']=$type;$badEntry['keywords']='certification';
    check((new ServiceAssistant([$badEntry]))->answer('certification',fn()=>null)['sources']===[],'incorrect keyword shape excluded');
    $badEntry['keywords']=array_fill(0,21,'certification');
    check((new ServiceAssistant([$badEntry]))->answer('certification',fn()=>null)['sources']===[],'keyword work bounded');
    rejects(fn()=>(new ServiceAssistant(array_fill(0,101,[])))->answer('certification',fn()=>null),'corpus work bounded',503);
    echo json_encode(['status'=>'PASS','additional_checks'=>$checks-$start,'total_checks'=>$checks,
        'database'=>'SQLite in-memory synthetic','genuine_ledger_verified'=>false,'network_calls'=>0],JSON_THROW_ON_ERROR),PHP_EOL;
} finally {
    foreach ($files as $file) if(is_file($file)&&!is_link($file)) unlink($file);
    rmdir($root);
}

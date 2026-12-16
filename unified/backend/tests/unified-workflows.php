<?php
declare(strict_types=1);
require_once __DIR__.'/../services/DocumentFinanceService.php';
require_once __DIR__.'/../migrations/UnifiedDocumentSchema.php';
require_once __DIR__.'/../config/UnifiedDevelopment.php';

$checks=0;
function check(bool $v,string $label): void {global $checks;$checks++;if(!$v)throw new RuntimeException('FAIL: '.$label);}
function rejects(callable $f,string $label,?int $status=null): void {
    try {$f();}catch(Throwable $e){check($status===null||($e instanceof DocumentWorkflowException&&$e->httpStatus===$status),$label);return;}
    check(false,$label);
}
final class FictionalLedger implements DocumentFinanceAuthority {
    public array $facts=[];public array $grants=[1=>['fees.configure','requester.verify','receipts.issue','receipts.reconcile']];
    public function permits(int $actor,string $capability):bool{return in_array($capability,$this->grants[$actor]??[],true);}
    public function policy(string $reference,string $capability):bool{return str_starts_with($reference,'SYNTHETIC');}
    public function payment(string $ref):?array{return $this->facts[$ref]??null;}
    public function add(string $ref,int $request,int $amount,string $kind='payment',?string $receipt=null,?int $owner=2,?int $resident=1):void{
        $this->facts[$ref]=['reference'=>$ref,'request_id'=>$request,'owner_user_id'=>$owner,'resident_id'=>$resident,
            'amount_centavos'=>$amount,'kind'=>$kind,'receipt_id'=>$receipt,'currency'=>'PHP','state'=>'settled','evidence_sha256'=>hash('sha256','FICTIONAL-'.$ref)];
    }
}
$native=defined('UNIFIED_NATIVE_TEST_ACTIVE')&&UNIFIED_NATIVE_TEST_ACTIVE===true;
$db=$native?$GLOBALS['unified_native_db']:new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if(!$native)$db->exec('PRAGMA foreign_keys=ON');
$uid=$native?'INT UNSIGNED':'INTEGER';$suffix=$native?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci':'';
$db->exec("CREATE TABLE users(id $uid PRIMARY KEY,role VARCHAR(20),verification_status VARCHAR(20),created_at DATETIME)$suffix");
$db->exec("CREATE TABLE residents(id $uid PRIMARY KEY,user_id $uid,created_at DATETIME,verification_status VARCHAR(30) DEFAULT 'verified',masterlist_status VARCHAR(30) DEFAULT 'active',record_source VARCHAR(30) DEFAULT 'synthetic_test')$suffix");
$db->exec("CREATE TABLE document_types(name VARCHAR(255) PRIMARY KEY,is_active INTEGER)$suffix");
$db->exec("CREATE TABLE document_requests(id $uid PRIMARY KEY,user_id $uid,resident_id $uid,document_type VARCHAR(255),status VARCHAR(30),created_at DATETIME)$suffix");
$db->exec("INSERT INTO users VALUES(1,'admin','verified','2026-12-02 00:00:00'),(2,'resident','verified','2026-12-02 00:00:00'),(3,'resident','pending','2026-12-02 00:00:00'),(4,'resident','verified','2026-12-02 00:00:00'),(5,'admin','verified','2026-12-02 00:00:00'),(6,'resident','suspended','2026-12-02 00:00:00')");
$db->exec("INSERT INTO residents(id,user_id,created_at) VALUES(1,2,'2026-12-02 00:00:00')");
foreach(array_keys(DocumentRequestCatalog::services())as $name){$q=$db->prepare('INSERT INTO document_types VALUES(?,1)');$q->execute([$name]);}
foreach(UnifiedDocumentSchema::statements($native?'mysql':'sqlite') as $sql)$db->exec($sql);
check(count(UnifiedDocumentSchema::statements('mysql'))===9,'same nine migration statements');
rejects(fn()=>$db->exec(UnifiedDocumentSchema::statements($native?'mysql':'sqlite')[0]),'repeat migration refuses overwrite');
$authority=new FictionalLedger();$s=new DocumentFinanceService($db,$authority);$denied=new DocumentFinanceService($db);
$type='Barangay Certification';
function request(PDO $db,DocumentFinanceService $s,int $id,string $type,bool $snapshot=true):void {
    $db->beginTransaction();$q=$db->prepare("INSERT INTO document_requests(id,user_id,resident_id,document_type,status,created_at) VALUES(?,2,1,?,'pending','2026-12-02 00:00:00')");$q->execute([$id,$type]);
    if($snapshot)$s->snapshotCreatedRequest($id);$db->commit();
}
check($s->fee($type)===null,'unconfigured fee distinct from free');
request($db,$s,10,$type);
check($s->summary(2,10)['amount_centavos']===null,'unknown snapshot');
rejects(fn()=>$s->snapshotCreatedRequest(10),'snapshot transaction required');
rejects(fn()=>$denied->configureFee(1,$type,100,'SYNTHETIC-policy','fee-0000000000001'),'default authority denies',403);
rejects(fn()=>$s->configureFee(2,$type,100,'SYNTHETIC-policy','fee-0000000000001'),'resident cannot configure fees',403);
rejects(fn()=>$s->configureFee(5,$type,100,'SYNTHETIC-policy','fee-0000000000001'),'undesignated admin denied',403);
foreach([-1,1.5,'100',true,2147483648]as $v)rejects(fn()=>DocumentFinanceService::amount($v),'invalid centavos type or bound');
check(DocumentFinanceService::amount(0)===0,'explicit zero permitted');
check(DocumentFinanceService::amount(2147483647)===2147483647,'amount maximum');
rejects(fn()=>$s->configureFee(1,'Invented document',100,'SYNTHETIC-policy','fee-0000000000001'),'unsupported document');
$fee=$s->configureFee(1,$type,12500,'SYNTHETIC-policy','fee-0000000000001');
check($s->configureFee(1,$type,12500,'SYNTHETIC-policy','fee-0000000000001')['id']===$fee['id'],'fee idempotent');
rejects(fn()=>$s->configureFee(1,$type,100,'SYNTHETIC-policy','fee-0000000000001'),'conflicting fee operation',409);
request($db,$s,11,$type);check($s->summary(2,11)['amount_centavos']===12500,'fee snapshotted');
$s->configureFee(1,$type,15000,'SYNTHETIC-policy-v2','fee-0000000000002');
check($s->summary(2,11)['amount_centavos']===12500,'fee snapshot immutable after schedule change');
check($s->summary(2,10)['amount_centavos']===null,'no historical fee reconstruction');
foreach([3,4,6,999]as $u)rejects(fn()=>$s->summary($u,11),'foreign pending suspended or absent user');
rejects(fn()=>$s->recordRequester(2,11,'verified','owner_matched','SYNTHETIC','requester00000001'),'resident cannot verify requester',403);
rejects(fn()=>$s->recordRequester(1,11,'verified','policy_escalation','SYNTHETIC','requester00000001'),'inconsistent outcome');
$v=$s->recordRequester(1,11,'verified','owner_matched','SYNTHETIC','requester00000001');
check($s->recordRequester(1,11,'verified','owner_matched','SYNTHETIC','requester00000001')['id']===$v['id'],'requester replay');
rejects(fn()=>$s->recordRequester(1,11,'mismatch','identity_mismatch','SYNTHETIC','requester00000001'),'requester conflict',409);
$r=$db->query('SELECT * FROM document_requests WHERE id=11')->fetch(PDO::FETCH_ASSOC);
rejects(fn()=>$s->assertRelease($r),'release needs payment',409);
rejects(fn()=>$s->issueReceipt(1,11,'forged-ledger','receipt000000001'),'no client paid assertion',409);
$authority->add('payment-11',11,12500);$authority->facts['payment-11']['owner_user_id']=4;
rejects(fn()=>$s->issueReceipt(1,11,'payment-11','receipt000000001'),'payment owner binding',409);
$authority->add('payment-11',11,12000);
rejects(fn()=>$s->issueReceipt(1,11,'payment-11','receipt000000001'),'payment amount binding',409);
$authority->add('payment-11',11,12500);$authority->facts['payment-11']['state']='pending';
rejects(fn()=>$s->issueReceipt(1,11,'payment-11','receipt000000001'),'unsettled payment',409);
$authority->add('payment-11',11,12500);
$receipt=$s->issueReceipt(1,11,'payment-11','receipt000000001');
check($receipt['status']==='issued'&&$receipt['amount_centavos']===12500,'trusted receipt issued');
check($s->issueReceipt(1,11,'payment-11','receipt000000001')['id']===$receipt['id'],'receipt replay no duplicate');
check((int)$db->query('SELECT COUNT(*) FROM document_receipts')->fetchColumn()===1,'exactly one receipt');
rejects(fn()=>$s->issueReceipt(1,11,'payment-11','receipt000000002'),'different operation cannot reissue',409);
$s->assertRelease($r);check(true,'verified requester and trusted payment release');
$s->recordRequester(1,11,'manual_review','policy_escalation','SYNTHETIC','requester00000002');
rejects(fn()=>$s->assertRelease($r),'new escalation supersedes check',409);
$s->recordRequester(1,11,'verified','owner_matched','SYNTHETIC','requester00000003');
$r['user_id']=4;rejects(fn()=>$s->assertRelease($r),'changed request owner invalidates review',409);$r['user_id']=2;
check(count($s->receipts(2))===1&&count($s->receipts(4))===0,'resident receipt scope');
check(count($s->receipts(1))===1,'admin receipts');
check($s->ownedReceipt(2,$receipt['id'])['id']===$receipt['id'],'owned PDF record access');
rejects(fn()=>$s->ownedReceipt(4,$receipt['id']),'foreign PDF record blocked',404);
rejects(fn()=>$s->ownedReceipt(2,'../../private'),'PDF identifier traversal blocked',404);
check(!str_contains(json_encode($s->receipts(2)),'evidence_sha256'),'public view omits private evidence');
rejects(fn()=>$s->changeReceipt(1,$receipt['id'],'refund','not-settled','cancelled_request','refund0000000001'),'refund trusted evidence required',409);
$authority->add('refund-11',11,12500,'refund',$receipt['id']);
$refund=$s->changeReceipt(1,$receipt['id'],'refund','refund-11','cancelled_request','refund0000000001');
check($refund['status']==='refunded','refund state');
check($s->changeReceipt(1,$receipt['id'],'refund','refund-11','cancelled_request','refund0000000001')['status']==='refunded','refund idempotent');
rejects(fn()=>$s->changeReceipt(1,$receipt['id'],'void','refund-11','clerical_error','refund0000000002'),'no second financial reversal',409);
rejects(fn()=>$s->assertRelease($r),'refunded receipt cannot release',409);
check((int)$db->query('SELECT amount_centavos FROM document_receipts WHERE request_id=11')->fetchColumn()===12500,'original financial record retained');
check(str_contains(DocumentFinanceService::printable($receipt),'Not an official tax receipt'),'honest printable receipt');
$evil=$receipt;$evil['receipt_number']='<script>alert(1)</script>';
check(!str_contains(DocumentFinanceService::printable($evil),'<script>'),'print XSS escape');
$s->configureFee(1,'Certificate of Indigency',0,'SYNTHETIC-explicit-waiver','fee-0000000000003');
request($db,$s,12,'Certificate of Indigency');$authority->add('waiver-12',12,0,'waiver');
check($s->issueReceipt(1,12,'waiver-12','receipt000000003')['amount_centavos']===0,'explicit waived payment record');
request($db,$s,13,$type);$authority->add('payment-13',13,15000);
$before=(int)$db->query('SELECT COUNT(*) FROM document_receipts')->fetchColumn();
$db->exec($native?"CREATE TRIGGER synthetic_audit_failure BEFORE INSERT ON document_finance_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'":"CREATE TRIGGER synthetic_audit_failure BEFORE INSERT ON document_finance_audit BEGIN SELECT RAISE(ABORT,'synthetic audit failure'); END");
rejects(fn()=>$s->issueReceipt(1,13,'payment-13','receipt000000004'),'audit failure rolls back');
check((int)$db->query('SELECT COUNT(*) FROM document_receipts')->fetchColumn()===$before,'no unaudited financial commit');
$db->exec('DROP TRIGGER synthetic_audit_failure');
$db->beginTransaction();$s->issueReceipt(1,13,'payment-13','receipt000000004');$db->rollBack();
check((int)$db->query('SELECT COUNT(*) FROM document_receipts')->fetchColumn()===$before,'outer transaction rollback preserved');
request($db,$s,14,$type,false);rejects(fn()=>$s->assertRelease($db->query('SELECT * FROM document_requests WHERE id=14')->fetch(PDO::FETCH_ASSOC)),'historical fee cutover requires review',409);
check($s->summary(2,14)['fee_state']==='historical_unconfigured','historical requests not silently migrated');
rejects(fn()=>UnifiedDevelopment::validate([]),'development config default deny');
rejects(fn()=>UnifiedDevelopment::database(),'no default DB connection');
check((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()===6,'existing users preserved');
check((int)$db->query("SELECT COUNT(*) FROM users WHERE verification_status='pending'")->fetchColumn()===1,'no account activation');
echo json_encode(['status'=>'PASS','checks'=>$checks,'database'=>$native?'verified_disposable_MariaDB':'sqlite::memory:','production_network_calls'=>0,'genuine_data'=>false],JSON_THROW_ON_ERROR),PHP_EOL;

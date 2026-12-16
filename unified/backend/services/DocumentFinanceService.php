<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentWorkflowException.php';
require_once __DIR__.'/DocumentRequestCatalog.php';

/** Implemented by trusted server composition, not by an HTTP request DTO. */
interface DocumentFinanceAuthority
{
    public function permits(int $actor, string $capability): bool;
    public function policy(string $reference,string $capability): bool;
    /** Return a trusted payment/refund ledger fact; never accept a paid Boolean. */
    public function payment(string $reference): ?array;
}

/** Trusted configuration, never an applicant's paid flag. */
interface DocumentPhysicalCashierAuthority extends DocumentFinanceAuthority
{
    public function cashierPolicy(): ?string;
}

final class DeniedDocumentFinanceAuthority implements DocumentFinanceAuthority
{
    public function permits(int $actor,string $capability): bool { return false; }
    public function policy(string $reference,string $capability): bool { return false; }
    public function payment(string $reference): ?array { return null; }
}

/** Modules 02/03/04. Existing request/account IDs; integer PHP centavos only.
 * No fee, signatory, payment provider or reviewer authority is invented here.
 * Append-only revisions and events preserve financial and reviewer history.
 */
final class DocumentFinanceService
{
    public function __construct(private readonly PDO $db,
        private readonly DocumentFinanceAuthority $authority = new DeniedDocumentFinanceAuthority()) {}

    private function q(string $sql,array $args=[]): PDOStatement
    { $q=$this->db->prepare($sql);$q->execute($args);return $q; }
    private function lock(): string { return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''; }
    private function transaction(Closure $work): array
    {
        $own=!$this->db->inTransaction();
        if ($own) {if($this->db->beginTransaction()!==true)throw new RuntimeException('Finance transaction did not start.');}
        elseif($this->db->exec('SAVEPOINT oc_finance')===false)throw new RuntimeException('Finance savepoint did not start.');
        try { $v=$work();
            if ($own) {if($this->db->commit()!==true)throw new RuntimeException('Finance commit unconfirmed.');}
            elseif($this->db->exec('RELEASE SAVEPOINT oc_finance')===false)throw new RuntimeException('Finance savepoint unconfirmed.');
            return $v;
        } catch(Throwable $e) {
            if(!$this->db->inTransaction())throw new RuntimeException('Finance outcome requires read-only reconciliation.',0,$e);
            if($own){if($this->db->rollBack()!==true)throw new RuntimeException('Finance rollback unconfirmed.',0,$e);}
            elseif($this->db->exec('ROLLBACK TO SAVEPOINT oc_finance')===false||$this->db->exec('RELEASE SAVEPOINT oc_finance')===false)throw new RuntimeException('Finance rollback unconfirmed.',0,$e);
            throw $e;
        }
    }
    private function actor(int $id,?string $capability=null): array
    {
        $u=$this->q('SELECT id,role,verification_status FROM users WHERE id=?'.$this->lock(),[$id])->fetch(PDO::FETCH_ASSOC);
        if (!$u || $u['verification_status']!=='verified'
            || !in_array($u['role'],['admin','resident'],true)
            || ($capability!==null && ($u['role']!=='admin' || !$this->authority->permits($id,$capability)))) {
            throw new DocumentWorkflowException('Document action not authorized.',403);
        }
        return $u;
    }
    private function request(int $id): array
    {
        // Compliance hashes the authoritative request context, including purpose.
        // Receipt/summary responses below still use their explicit field lists.
        $r=$this->q('SELECT * FROM document_requests WHERE id=?'.$this->lock(),[$id])->fetch(PDO::FETCH_ASSOC);
        if (!$r) throw new DocumentWorkflowException('Document request not found.',404);
        return $r;
    }
    public static function amount(mixed $value): int
    {
        if (!is_int($value) || $value<0 || $value>2147483647) throw new DocumentWorkflowException('Use a nonnegative integer amount in centavos.');
        return $value;
    }
    private static function token(mixed $v): string
    {
        if (!is_string($v) || !preg_match('/^[A-Za-z0-9_-]{16,96}$/D',$v)) throw new DocumentWorkflowException('A valid operation identifier is required.');
        return $v;
    }
    private static function reference(mixed $v): string
    {
        if (!is_string($v) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,119}$/D',$v)) throw new DocumentWorkflowException('A policy or ledger reference is required.');
        return $v;
    }
    private static function now(): string { return gmdate('Y-m-d H:i:s'); }
    private static function currentLedgerFact(array $fact):void
    {
        if(array_key_exists('expires_at',$fact)&&(!is_int($fact['expires_at'])||$fact['expires_at']<=time()))
            throw new DocumentWorkflowException('Trusted ledger evidence expired before completion.',409);
    }
    private function event(int $actor,int $request,string $type,array $metadata): void
    {
        $this->q('INSERT INTO document_finance_audit(id,actor_id,request_id,event_type,metadata_json,created_at) VALUES(?,?,?,?,?,?)',
            [bin2hex(random_bytes(16)),$actor,$request,$type,json_encode($metadata,JSON_THROW_ON_ERROR),self::now()]);
    }
    public function configureFee(int $actor,string $type,mixed $centavos,string $policy,string $operation): array
    {
        $amount=self::amount($centavos);self::token($operation);
        // Price policy reference removed by request: setting a price no longer needs an
        // approved policy reference. The audit column is NOT NULL, so a fixed marker is
        // stored instead of the removed reference.
        $policy=is_string($policy)&&$policy!==''?$policy:'DIRECT-ENTRY';
        return $this->transaction(function()use($actor,$type,$amount,$policy,$operation) {
            $this->actor($actor,'fees.configure');
            // Same lock ordering as DocumentWorkflowService: actor, document type.
            if (!$this->q('SELECT name FROM document_types WHERE name=? AND is_active=1'.$this->lock(),[$type])->fetchColumn()
                || !array_key_exists($type,DocumentRequestCatalog::services())) throw new DocumentWorkflowException('Unsupported document service.');
            $hash=hash('sha256',json_encode([$actor,$type,$amount,$policy],JSON_THROW_ON_ERROR));
            $old=$this->q('SELECT * FROM document_fee_versions WHERE operation_key=?',[hash('sha256',$operation)])->fetch(PDO::FETCH_ASSOC);
            if ($old) {if ($old['payload_sha256']!==$hash) throw new DocumentWorkflowException('Operation identifier conflict.',409);return $old;}
            $id=bin2hex(random_bytes(16));
            $this->q('INSERT INTO document_fee_versions(id,document_type,amount_centavos,currency,policy_ref,actor_id,operation_key,payload_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?)',
                [$id,$type,$amount,'PHP',$policy,$actor,hash('sha256',$operation),$hash,self::now()]);
            return $this->q('SELECT * FROM document_fee_versions WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
        });
    }
    public function canConfigureFee(int $actor): bool
    {
        // A capability predicate must report false without denying the read of
        // configured/unknown fees. Mutation methods retain actor() and policy checks.
        $u=$this->q('SELECT id,role,verification_status FROM users WHERE id=?',[$actor])->fetch(PDO::FETCH_ASSOC);
        return $u&&$u['verification_status']==='verified'&&$u['role']==='admin'
            &&$this->authority->permits($actor,'fees.configure');
    }
    public function fee(string $type,bool $current=false): ?array
    {
        // A missing schedule is unknown, never an implied free service.
        $r=$this->q('SELECT id,document_type,amount_centavos,currency,policy_ref,created_at FROM document_fee_versions WHERE document_type=? ORDER BY sequence_id DESC LIMIT 1'.($current?$this->lock():''),[$type])->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;$r['amount_centavos']=(int)$r['amount_centavos'];return $r;
    }
    /** Called INSIDE existing request creation transaction after request insert. */
    public function snapshotCreatedRequest(int $request): void
    {
        if (!$this->db->inTransaction()) throw new LogicException('Request fee snapshot requires the creation transaction.');
        $r=$this->request($request);$fee=$this->fee($r['document_type'],true);
        $this->q('INSERT INTO document_request_fees(request_id,fee_version_id,amount_centavos,currency,created_at) VALUES(?,?,?,?,?)',
            [$request,$fee['id']??null,$fee['amount_centavos']??null,'PHP',self::now()]);
    }
    public function recordRequester(int $actor,int $request,string $outcome,string $reasonCode,string $policy,string $operation): array
    {
        if (!in_array($outcome,['verified','mismatch','manual_review'],true)
            || !in_array($reasonCode,['owner_matched','identity_mismatch','insufficient_evidence','policy_escalation'],true)
            || (($outcome==='verified')!==($reasonCode==='owner_matched'))) throw new DocumentWorkflowException('Use a consistent requester outcome and reason code.');
        self::reference($policy);self::token($operation);
        return $this->transaction(function()use($actor,$request,$outcome,$reasonCode,$policy,$operation) {
            $this->actor($actor,'requester.verify');$r=$this->request($request);
            if(!$this->authority->policy($policy,'requester.verify'))throw new DocumentWorkflowException('An approved requester policy reference is required.',403);
            if (in_array($r['status'],['rejected','released'],true)) throw new DocumentWorkflowException('This request is closed.',409);
            $payload=hash('sha256',json_encode([$actor,$request,$r['user_id'],$r['resident_id'],$outcome,$reasonCode,$policy],JSON_THROW_ON_ERROR));
            $key=hash('sha256',$operation);$old=$this->q('SELECT * FROM document_requester_checks WHERE operation_key=?',[$key])->fetch(PDO::FETCH_ASSOC);
            if ($old) {if ($old['payload_sha256']!==$payload) throw new DocumentWorkflowException('Operation identifier conflict.',409);return $old;}
            $id=bin2hex(random_bytes(16));
            $this->q('INSERT INTO document_requester_checks(id,request_id,owner_user_id,resident_id,actor_id,outcome,reason_code,policy_ref,operation_key,payload_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
                [$id,$request,$r['user_id'],$r['resident_id'],$actor,$outcome,$reasonCode,$policy,$key,$payload,self::now()]);
            $this->event($actor,$request,'requester_'.$outcome,['check_id'=>$id,'reason_code'=>$reasonCode]);
            return $this->q('SELECT * FROM document_requester_checks WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
        });
    }
    private function feeSnapshot(int $request): ?array
    { $r=$this->q('SELECT * FROM document_request_fees WHERE request_id=?',[$request])->fetch(PDO::FETCH_ASSOC);return $r?:null; }
    private function verifiedPayment(string $ref,array $r,int $amount,string $kind,?string $receipt=null): array
    {
        self::reference($ref);$p=$this->authority->payment($ref);
        if (!is_array($p) || ($p['reference']??null)!==$ref || ($p['kind']??null)!==$kind
            || ($p['request_id']??null)!==(int)$r['id'] || ($p['owner_user_id']??null)!==($r['user_id']===null?null:(int)$r['user_id'])
            || ($p['resident_id']??null)!==($r['resident_id']===null?null:(int)$r['resident_id'])
            || ($p['amount_centavos']??null)!==$amount || ($p['currency']??null)!=='PHP'
            || ($p['state']??null)!=='settled' || ($p['receipt_id']??null)!==$receipt
            || !is_string($p['evidence_sha256']??null) || !preg_match('/^[a-f0-9]{64}$/D',$p['evidence_sha256'])) {
            throw new DocumentWorkflowException('Trusted settled ledger evidence is required.',409);
        }
        return $p;
    }
    private function cashierPolicy(int $actor,string $capability): string
    {
        $this->actor($actor,$capability);
        $policy=$this->authority instanceof DocumentPhysicalCashierAuthority?$this->authority->cashierPolicy():null;
        if($policy===null||!$this->authority->policy($policy,'cashier.collect'))
            throw new DocumentWorkflowException('An approved internal cashier policy is required.',403);
        return $policy;
    }
    private function assertRequester(array $r): void
    {
        $v=$this->q('SELECT * FROM document_requester_checks WHERE request_id=? ORDER BY sequence_id DESC LIMIT 1',[$r['id']])->fetch(PDO::FETCH_ASSOC);
        if(!$v||$v['outcome']!=='verified'||$v['owner_user_id']!=$r['user_id']||$v['resident_id']!=$r['resident_id'])
            throw new DocumentWorkflowException('Current requester verification is required.',409);
    }
    private static function cashEvidence(array $r,string $policy): array
    {
        return ['contract'=>'document-physical-payment.v1','receipt_id'=>$r['id'],'request_id'=>(int)$r['request_id'],
            'owner_user_id'=>$r['owner_user_id']===null?null:(int)$r['owner_user_id'],
            'resident_id'=>$r['resident_id']===null?null:(int)$r['resident_id'],'amount_centavos'=>(int)$r['amount_centavos'],
            'currency'=>'PHP','actor_id'=>(int)$r['actor_id'],'payment_reference'=>$r['payment_ref'],
            'operation_key'=>$r['operation_key'],'recorded_at'=>$r['created_at'],'cash_received_confirmed'=>true,
            'payment_method'=>'Cash','payment_location'=>'Barangay Hall','policy_ref'=>$policy];
    }
    /** Collection and its receipt are ONE transaction in the existing cashier book.
     * The authenticated cashier records an actual physical collection; no gateway,
     * external export, applicant paid Boolean or request submission can do this. */
    public function recordPhysicalPayment(int $actor,int $request,mixed $received,mixed $confirmed,string $operation): array
    {
        $amount=self::amount($received);self::token($operation);
        if($confirmed!==true)throw new DocumentWorkflowException('Confirm cash was actually received at the Barangay Hall.');
        return $this->transaction(function()use($actor,$request,$amount,$operation):array{
            $policy=$this->cashierPolicy($actor,'cashier.collect');$this->actor($actor,'receipts.issue');
            $r=$this->request($request);$fee=$this->feeSnapshot($request);
            if(!$fee||$fee['amount_centavos']===null)throw new DocumentWorkflowException('Approved fee snapshot is unavailable.',409);
            if((int)$fee['amount_centavos']===0)throw new DocumentWorkflowException('This document is free. No payment confirmation is required.',409);
            if($amount!==(int)$fee['amount_centavos'])throw new DocumentWorkflowException('Cash received must equal this request\'s saved amount due.',409);
            $key=hash('sha256',$operation);$hash=hash('sha256',json_encode([$actor,$request,$amount,$policy,'physical_cash'],JSON_THROW_ON_ERROR));
            $old=$this->q('SELECT * FROM document_receipts WHERE request_id=?'.$this->lock(),[$request])->fetch(PDO::FETCH_ASSOC);
            if($old){
                if($old['operation_key']!==$key||$old['payload_sha256']!==$hash)throw new DocumentWorkflowException('A payment record already exists for this request.',409);
                $this->assertCashRecord($old);return $this->receiptView($old);
            }
            if($r['status']!=='ready_for_pickup')throw new DocumentWorkflowException('Cash is recorded when the document is ready for pickup.',409);
            require_once __DIR__.'/DocumentComplianceService.php';
            $compliance=DocumentComplianceService::forRuntime($this->db);
            $compliance?->assertStage($r,'processing');$compliance?->assertStage($r,'pickup');$this->assertRequester($r);
            $id=bin2hex(random_bytes(16));$at=self::now();$ref='CASH-'.$id;$number='OC-'.gmdate('Y').'-'.strtoupper($id);
            $row=['id'=>$id,'request_id'=>$request,'owner_user_id'=>$r['user_id'],'resident_id'=>$r['resident_id'],
                'amount_centavos'=>$amount,'actor_id'=>$actor,'payment_ref'=>$ref,'operation_key'=>$key,'created_at'=>$at];
            $evidence=self::cashEvidence($row,$policy);$digest=hash('sha256',json_encode($evidence,JSON_THROW_ON_ERROR));
            $this->q('INSERT INTO document_receipts(id,receipt_number,request_id,owner_user_id,resident_id,amount_centavos,currency,payment_ref,evidence_sha256,actor_id,operation_key,payload_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$id,$number,$request,$r['user_id'],$r['resident_id'],$amount,'PHP',$ref,$digest,$actor,$key,$hash,$at]);
            $this->event($actor,$request,'physical_cash_received',$evidence);
            $this->event($actor,$request,'receipt_issued',['receipt_id'=>$id,'amount_centavos'=>$amount]);
            // Recheck policy expiry before commit, just as external facts do.
            if($this->cashierPolicy($actor,'cashier.collect')!==$policy)throw new DocumentWorkflowException('Cashier policy changed.',409);
            return $this->receiptView($this->q('SELECT * FROM document_receipts WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC));
        });
    }
    /** The original signed staff collection audit is authoritative for this mode.
     * Do not derive a new external ledger assertion from the receipt itself. */
    private function assertCashRecord(array $r): void
    {
        $rows=$this->q("SELECT actor_id,metadata_json FROM document_finance_audit WHERE request_id=? AND event_type='physical_cash_received'",[$r['request_id']])->fetchAll(PDO::FETCH_ASSOC);
        $matches=0;
        foreach($rows as $audit){
            $v=json_decode($audit['metadata_json'],true,16,JSON_THROW_ON_ERROR);
            if(($v['receipt_id']??null)!==$r['id'])continue;
            if(!is_string($v['policy_ref']??null)||$v!==self::cashEvidence($r,$v['policy_ref'])
                ||(int)$audit['actor_id']!==(int)$r['actor_id']||$r['payment_ref']!=='CASH-'.$r['id']
                ||!hash_equals($r['evidence_sha256'],hash('sha256',json_encode($v,JSON_THROW_ON_ERROR))))
                throw new DocumentWorkflowException('Physical collection evidence is inconsistent.',409);
            $matches++;
        }
        if($matches!==1)throw new DocumentWorkflowException('A unique authorized physical collection record is required.',409);
    }
    public function issueReceipt(int $actor,int $request,string $paymentReference,string $operation): array
    {
        self::token($operation);
        return $this->transaction(function()use($actor,$request,$paymentReference,$operation) {
            $this->actor($actor,'receipts.issue');$r=$this->request($request);$fee=$this->feeSnapshot($request);
            if (!$fee || $fee['amount_centavos']===null) throw new DocumentWorkflowException('Approved fee snapshot is unavailable.',409);
            if ($r['status']==='rejected') throw new DocumentWorkflowException('Rejected requests cannot receive a new receipt.',409);
            require_once __DIR__.'/DocumentComplianceService.php';
            DocumentComplianceService::forRuntime($this->db)?->assertStage($r,'processing');
            $amount=(int)$fee['amount_centavos'];
            $key=hash('sha256',self::token($operation));
            $hash=hash('sha256',json_encode([$actor,$request,$paymentReference],JSON_THROW_ON_ERROR));
            $old=$this->q('SELECT * FROM document_receipts WHERE request_id=?'.$this->lock(),[$request])->fetch(PDO::FETCH_ASSOC);
            if ($old) {if ($old['operation_key']!==$key || $old['payload_sha256']!==$hash) throw new DocumentWorkflowException('A receipt already exists for this request.',409);return $this->receiptView($old);}
            $payment=$this->verifiedPayment($paymentReference,$r,$amount,$amount===0?'waiver':'payment');
            $id=bin2hex(random_bytes(16));$number='OC-'.gmdate('Y').'-'.strtoupper($id);
            $this->q('INSERT INTO document_receipts(id,receipt_number,request_id,owner_user_id,resident_id,amount_centavos,currency,payment_ref,evidence_sha256,actor_id,operation_key,payload_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$id,$number,$request,$r['user_id'],$r['resident_id'],$amount,'PHP',$paymentReference,$payment['evidence_sha256'],$actor,$key,$hash,self::now()]);
            $this->event($actor,$request,'receipt_issued',['receipt_id'=>$id,'amount_centavos'=>$amount]);
            self::currentLedgerFact($payment);
            return $this->receiptView($this->q('SELECT * FROM document_receipts WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC));
        });
    }
    public function changeReceipt(int $actor,string $receipt,string $kind,string $ledgerReference,string $reasonCode,string $operation): array
    {
        if (!in_array($kind,['refund','void'],true) || !in_array($reasonCode,['cancelled_request','duplicate_payment','clerical_error'],true)) throw new DocumentWorkflowException('Invalid receipt action.');
        self::token($operation);
        // Resolve request before the transaction, then lock actor -> request -> receipt.
        $request=$this->q('SELECT request_id FROM document_receipts WHERE id=?',[$receipt])->fetchColumn();
        if (!$request) throw new DocumentWorkflowException('Receipt not found.',404);
        return $this->transaction(function()use($actor,$receipt,$kind,$ledgerReference,$reasonCode,$operation,$request) {
            $this->actor($actor,'receipts.reconcile');$r=$this->request((int)$request);
            $original=$this->q('SELECT * FROM document_receipts WHERE id=?'.$this->lock(),[$receipt])->fetch(PDO::FETCH_ASSOC);
            $key=hash('sha256',$operation);$hash=hash('sha256',json_encode([$actor,$receipt,$kind,$ledgerReference,$reasonCode],JSON_THROW_ON_ERROR));
            $old=$this->q('SELECT * FROM document_receipt_events WHERE receipt_id=?',[$receipt])->fetch(PDO::FETCH_ASSOC);
            if ($old) {if ($old['operation_key']!==$key || $old['payload_sha256']!==$hash) throw new DocumentWorkflowException('Receipt already reconciled.',409);return $this->receiptView($original);}
            // Void requires a trusted reversal, too; it cannot erase a real payment.
            $originalBinding=array_replace($r,['user_id'=>$original['owner_user_id'],'resident_id'=>$original['resident_id']]);
            $p=$this->verifiedPayment($ledgerReference,$originalBinding,(int)$original['amount_centavos'],$kind,$receipt);
            $this->q('INSERT INTO document_receipt_events(id,receipt_id,kind,ledger_ref,evidence_sha256,actor_id,reason_code,operation_key,payload_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)',
                [bin2hex(random_bytes(16)),$receipt,$kind,$ledgerReference,$p['evidence_sha256'],$actor,$reasonCode,$key,$hash,self::now()]);
            $this->event($actor,(int)$request,'receipt_'.$kind,['receipt_id'=>$receipt,'reason_code'=>$reasonCode]);
            self::currentLedgerFact($p);
            return $this->receiptView($original);
        });
    }
    public function recordPhysicalReversal(int $actor,string $receipt,string $kind,string $reason,mixed $confirmed,string $operation): array
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$receipt)||!in_array($kind,['refund','void'],true)
            ||!in_array($reason,['cancelled_request','duplicate_payment','clerical_error'],true)||$confirmed!==true)
            throw new DocumentWorkflowException('Confirm the actual authorized full refund or void and its reason.');
        self::token($operation);$request=$this->q('SELECT request_id FROM document_receipts WHERE id=?',[$receipt])->fetchColumn();
        if(!$request)throw new DocumentWorkflowException('Receipt not found.',404);
        return $this->transaction(function()use($actor,$receipt,$kind,$reason,$operation,$request):array{
            $policy=$this->cashierPolicy($actor,'cashier.reconcile');$this->actor($actor,'receipts.reconcile');$this->request((int)$request);
            $r=$this->q('SELECT * FROM document_receipts WHERE id=?'.$this->lock(),[$receipt])->fetch(PDO::FETCH_ASSOC);$this->assertCashRecord($r);
            $key=hash('sha256',$operation);$hash=hash('sha256',json_encode([$actor,$receipt,$kind,$reason,$policy],JSON_THROW_ON_ERROR));
            $old=$this->q('SELECT * FROM document_receipt_events WHERE receipt_id=?',[$receipt])->fetch(PDO::FETCH_ASSOC);
            if($old){if($old['operation_key']!==$key||$old['payload_sha256']!==$hash)throw new DocumentWorkflowException('Receipt already reconciled.',409);return $this->receiptView($r);}
            $id=bin2hex(random_bytes(16));$ref='CASH-'.$kind.'-'.$id;
            $proof=['receipt_id'=>$receipt,'kind'=>$kind,'amount_centavos'=>(int)$r['amount_centavos'],'actor_id'=>$actor,
                'physical_action_confirmed'=>true,'policy_ref'=>$policy,'reason_code'=>$reason,'operation_key'=>$key];
            $this->q('INSERT INTO document_receipt_events(id,receipt_id,kind,ledger_ref,evidence_sha256,actor_id,reason_code,operation_key,payload_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)',
                [$id,$receipt,$kind,$ref,hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR)),$actor,$reason,$key,$hash,self::now()]);
            $this->event($actor,(int)$request,'physical_cash_'.$kind,$proof);
            $this->event($actor,(int)$request,'receipt_'.$kind,['receipt_id'=>$receipt,'reason_code'=>$reason]);
            if($this->cashierPolicy($actor,'cashier.reconcile')!==$policy)throw new DocumentWorkflowException('Cashier policy changed.',409);
            return $this->receiptView($r);
        });
    }
    private function receiptView(array $r): array
    {
        $event=$this->q('SELECT kind FROM document_receipt_events WHERE receipt_id=?',[$r['id']])->fetchColumn();
        return ['id'=>$r['id'],'receipt_number'=>$r['receipt_number'],'request_id'=>(int)$r['request_id'],
            'amount_centavos'=>(int)$r['amount_centavos'],'currency'=>'PHP','created_at'=>$r['created_at'],
            'payment_method'=>$r['payment_ref']==='CASH-'.$r['id']?'Cash':'Recorded payment',
            'payment_location'=>$r['payment_ref']==='CASH-'.$r['id']?'Barangay Hall':null,
            'status'=>$event===false?'issued':($event==='refund'?'refunded':'voided'),
            'reversal_history'=>$this->q('SELECT id,kind,reason_code,created_at FROM document_receipt_events WHERE receipt_id=? ORDER BY created_at,id',[$r['id']])->fetchAll(PDO::FETCH_ASSOC),
            'document_kind'=>'payment_record_not_an_official_tax_receipt'];
    }
    public function summary(int $actor,int $request): array
    {
        $u=$this->actor($actor);$r=$this->request($request);
        if ($u['role']!=='admin' && (int)($r['user_id']??0)!==$actor) throw new DocumentWorkflowException('Document request not found.',404);
        $fee=$this->feeSnapshot($request);$receipt=$this->q('SELECT * FROM document_receipts WHERE request_id=?',[$request])->fetch(PDO::FETCH_ASSOC);
        $check=$this->q('SELECT outcome,reason_code,created_at,owner_user_id,resident_id FROM document_requester_checks WHERE request_id=? ORDER BY sequence_id DESC LIMIT 1',[$request])->fetch(PDO::FETCH_ASSOC);
        if ($check && ($check['owner_user_id']!=$r['user_id'] || $check['resident_id']!=$r['resident_id'])) $check=null;
        $amount=$fee===null||$fee['amount_centavos']===null?null:(int)$fee['amount_centavos'];
        $cashierPolicy=$u['role']==='admin'&&$this->authority instanceof DocumentPhysicalCashierAuthority?$this->authority->cashierPolicy():null;
        $cashierEnabled=$cashierPolicy!==null&&$this->authority->policy($cashierPolicy,'cashier.collect');
        return ['request_id'=>$request,'request_status'=>$r['status'],'payment_method'=>'Pay upon pickup','payment_location'=>'Barangay Hall',
            'payment_required'=>$amount===null?null:$amount>0,'total_amount_due_centavos'=>$amount,
            'cashier_enabled'=>$cashierEnabled,
            'can_record_cash'=>$cashierEnabled&&$this->authority->permits($actor,'cashier.collect')&&$this->authority->permits($actor,'receipts.issue'),
            'fee_state'=>$fee===null?'historical_unconfigured':($fee['amount_centavos']===null?'unconfigured':'configured'),
            'amount_centavos'=>$fee===null||$fee['amount_centavos']===null?null:(int)$fee['amount_centavos'],'currency'=>'PHP',
            'requester_outcome'=>$check['outcome']??'not_checked','receipt'=>$receipt&&$receipt['owner_user_id']==$r['user_id']&&$receipt['resident_id']==$r['resident_id']?$this->receiptView($receipt):null];
    }
    public function receipts(int $actor): array
    {
        $u=$this->actor($actor);$rows=$this->q('SELECT r.* FROM document_receipts r JOIN document_requests d ON d.id=r.request_id'
            .($u['role']==='admin'?'':' WHERE r.owner_user_id=? AND d.user_id=? AND (r.resident_id=d.resident_id OR (r.resident_id IS NULL AND d.resident_id IS NULL))').' ORDER BY r.created_at DESC,r.id DESC LIMIT 200',
            $u['role']==='admin'?[]:[$actor,$actor])->fetchAll(PDO::FETCH_ASSOC);
        return array_map(fn($r)=>$this->receiptView($r),$rows);
    }
    public function ownedReceipt(int $actor,string $id): array
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new DocumentWorkflowException('Receipt not found.',404);
        $u=$this->actor($actor);$r=$this->q('SELECT r.* FROM document_receipts r JOIN document_requests d ON d.id=r.request_id WHERE r.id=?'
            .($u['role']==='admin'?'':' AND r.owner_user_id=? AND d.user_id=? AND (r.resident_id=d.resident_id OR (r.resident_id IS NULL AND d.resident_id IS NULL))'),$u['role']==='admin'?[$id]:[$id,$actor,$actor])->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new DocumentWorkflowException('Receipt not found.',404);return $this->receiptView($r);
    }
    /** Must run inside existing status transaction with request row locked. */
    public function assertRelease(array $r): void
    {
        $fee=$this->feeSnapshot((int)$r['id']);
        if ($fee===null) throw new DocumentWorkflowException('Historical request requires approved fee-cutover review before new issuance. No historical fee is inferred.',409);
        if ($fee['amount_centavos']===null) throw new DocumentWorkflowException('Approved fee snapshot is unavailable; escalate for review.',409);
        $this->assertRequester($r);
        // An approved zero-price snapshot requires no cash, waiver import or paid receipt.
        if((int)$fee['amount_centavos']===0)return;
        $receipt=$this->q('SELECT * FROM document_receipts WHERE request_id=?',[$r['id']])->fetch(PDO::FETCH_ASSOC);
        if (!$receipt || $receipt['owner_user_id']!=$r['user_id'] || $receipt['resident_id']!=$r['resident_id']
            || (int)$receipt['amount_centavos']!==(int)$fee['amount_centavos']
            || $this->receiptView($receipt)['status']!=='issued') throw new DocumentWorkflowException('An unreversed trusted payment or waiver record is required.',409);
        // A newer cashier snapshot may already reverse settlement before the
        // local reconciliation event arrives. Do not release against stale local
        // status alone. Historical record/PDF reads remain available unchanged.
        if($receipt['payment_ref']==='CASH-'.$receipt['id']){$this->assertCashRecord($receipt);return;}
        $amount=(int)$receipt['amount_centavos'];
        $current=$this->verifiedPayment($receipt['payment_ref'],$r,$amount,$amount===0?'waiver':'payment');
        self::currentLedgerFact($current);
    }
    public static function printable(array $view): string
    {
        $h=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        return '<!doctype html><meta charset="utf-8"><title>OroConnect payment record</title><h1>Payment record</h1><p>Not an official tax receipt.</p><dl><dt>Record</dt><dd>'.$h($view['receipt_number']).'</dd><dt>Request</dt><dd>'.$h($view['request_id']).'</dd><dt>Amount (PHP)</dt><dd>'.$h(number_format($view['amount_centavos']/100,2,'.','')).'</dd><dt>Status</dt><dd>'.$h($view['status']).'</dd></dl>'
            .(($view['payment_method']??null)==='Cash'?'<p>Cash received at Barangay Hall.</p>':'');
    }
}

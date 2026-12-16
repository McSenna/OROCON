<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentComplianceService.php';
require_once __DIR__.'/VerificationService.php';

/** Approved server-source port. No public endpoint, client score or override.
 * Source adapter and rules await the institution's actual verifiable-source spec.
 */
interface DocumentEligibilitySource { public function evaluate(array $boundContext):array; }
final class DocumentEligibilityService
{
    public function __construct(private readonly PDO $db,private readonly DocumentComplianceService $compliance,
        private readonly DocumentFinanceAuthority $authority,private readonly ?DocumentEligibilitySource $source=null){}
    public static function forSubmission(PDO $db,DocumentComplianceService $compliance):self
    {
        require_once __DIR__.'/DocumentPolicyEligibilitySource.php';
        // Ordinary approvals use explicit approved stored-fact predicates. The
        // existing signed external-source path remains available for exceptions.
        return new self($db,$compliance,new DeniedDocumentFinanceAuthority(),new DocumentPolicyEligibilitySource($compliance));
    }
    public function onSubmission(int $actor,int $id):array
    {
        return DocumentServiceTransaction::run($this->db,function()use($actor,$id):array{
            $r=$this->compliance->request($id);$ctx=$this->compliance->context($r);$p=$this->compliance->policy;
            $this->compliance->snapshot($r);
            if($r['status']!=='pending')throw new DocumentWorkflowException('Only a new pending request can be evaluated.',409);
            $s=$this->db->prepare('SELECT role,verification_status FROM users WHERE id=?');$s->execute([$actor]);$u=$s->fetch(PDO::FETCH_ASSOC);
            if(!$u||$u['verification_status']!=='verified'||!in_array($u['role'],['resident','admin'],true)
                ||($u['role']==='resident'&&(int)$r['user_id']!==$actor))throw new DocumentWorkflowException('Document ownership is required.',403);
            $fields=$ctx['data']['resident_fields'];
            $bound=['request_id'=>$id,'request_context_sha256'=>$ctx['sha256'],'policy_sha256'=>$p->sha256,'operation_sha256'=>hash('sha256','submission:'.$id)];
            $s=$this->db->prepare('SELECT role,verification_status FROM users WHERE id=?');$s->execute([$r['user_id']]);$owner=$s->fetch(PDO::FETCH_ASSOC);
            $eligibleProfile=$owner&&$owner['role']==='resident'&&$owner['verification_status']==='verified'
                &&($fields['verification_status']??null)==='verified'&&($fields['masterlist_status']??null)==='active'&&$ctx['missing_fields']===[];
            $v=$eligibleProfile&&$this->source!==null?$this->source->evaluate($bound):[
                'context'=>$bound,'outcome'=>'manual_review','reason_code'=>'verified_active_profile_required',
                'evidence_sha256'=>hash('sha256',json_encode($bound,JSON_THROW_ON_ERROR)),'expires_at'=>time()+30];
            self::validateResult($v,$bound);
            if($this->compliance->context($r)['sha256']!==$ctx['sha256'])throw new DocumentWorkflowException('Applicant context changed during verification.',409);
            $record=bin2hex(random_bytes(16));$payload=hash('sha256',json_encode([$actor,$id,$ctx['sha256'],$p->sha256],JSON_THROW_ON_ERROR));
            $s=$this->db->prepare('INSERT INTO document_eligibility_decisions(id,request_id,actor_id,request_context_sha256,policy_sha256,outcome,reason_code,source_evidence_sha256,operation_key,payload_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
            $s->execute([$record,$id,$actor,$ctx['sha256'],$p->sha256,$v['outcome'],$v['reason_code'],$v['evidence_sha256'],$bound['operation_sha256'],$payload,gmdate('Y-m-d H:i:s')]);
            $approved=$eligibleProfile&&$v['outcome']==='eligible'&&$p->service($r['document_type'])['automatic_approval_enabled'];
            if($approved){
                $this->approve($actor,$r,$record);
            }
            VerificationService::auditLogStrict($this->db,'document_automatic_eligibility',$actor,$r['user_id']===null?null:(int)$r['user_id'],
                ['request_id'=>$id,'decision_id'=>$record,'automatically_approved'=>$approved,'reason_code'=>$v['reason_code'],'policy_sha256'=>$p->sha256,'context_sha256'=>$ctx['sha256']]);
            if($v['expires_at']<=time())throw new DocumentWorkflowException('Eligibility evidence expired.',409);
            return ['id'=>$record,'automatically_approved'=>$approved,'outcome'=>$v['outcome'],'reason_code'=>$v['reason_code']];
        });
    }
    private static function validateResult(array $v,array $bound):void
    {
        if(array_diff(array_keys($v),['context','outcome','reason_code','evidence_sha256','expires_at'])!==[]||($v['context']??null)!==$bound
            ||!in_array($v['outcome']??null,['eligible','ineligible','manual_review'],true)
            ||!is_string($v['reason_code']??null)||!preg_match('/^[a-z][a-z0-9_]{0,59}$/D',$v['reason_code'])
            ||!is_string($v['evidence_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$v['evidence_sha256'])
            ||!is_int($v['expires_at']??null)||$v['expires_at']<=time())throw new DocumentWorkflowException('Trusted current eligibility evidence is required.',409);
    }
    private function approve(int $actor,array $r,string $record):void
    {
        // Reused by submission and the signed-source exception path. Even an
        // eligible source result cannot approve an inactive/unverified account.
        $ctx=$this->compliance->context($r);$s=$this->db->prepare('SELECT role,verification_status FROM users WHERE id=?');$s->execute([$r['user_id']]);$owner=$s->fetch(PDO::FETCH_ASSOC);
        if(!$owner||$owner['role']!=='resident'||$owner['verification_status']!=='verified'
            ||($ctx['data']['resident_fields']['verification_status']??null)!=='verified'||($ctx['data']['resident_fields']['masterlist_status']??null)!=='active'||$ctx['missing_fields']!==[])
            throw new DocumentWorkflowException('Current active verified resident ownership is required.',409);
        $s=$this->db->prepare("UPDATE document_requests SET status='approved',approved_by=NULL,processed_at=CURRENT_TIMESTAMP WHERE id=? AND status=?");$s->execute([$r['id'],$r['status']]);
        if($s->rowCount()!==1)throw new DocumentWorkflowException('Document request changed.',409);
        $this->db->prepare("INSERT INTO document_request_status_log(document_request_id,previous_status,new_status,actor_id) VALUES(?,?,'approved',?)")->execute([$r['id'],$r['status'],$actor]);
        VerificationService::auditLogStrict($this->db,'document_request_status_changed',$actor,$r['user_id']===null?null:(int)$r['user_id'],
            ['request_id'=>(int)$r['id'],'previous_status'=>$r['status'],'new_status'=>'approved','server_decision_id'=>$record,'approval_mode'=>'server_owned_eligibility']);
    }
    public function evaluate(int $actor,int $id,string $operation):array
    {
        if(!preg_match('/^[A-Za-z0-9_-]{16,96}$/D',$operation))throw new DocumentWorkflowException('Invalid eligibility operation.');
        return DocumentServiceTransaction::run($this->db,function()use($actor,$id,$operation):array{
            $lock=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            $s=$this->db->prepare('SELECT role,verification_status FROM users WHERE id=?'.$lock);$s->execute([$actor]);$u=$s->fetch(PDO::FETCH_ASSOC);
            if(!$u||$u['role']!=='admin'||$u['verification_status']!=='verified'||!$this->authority->permits($actor,'documents.eligibility'))throw new DocumentWorkflowException('Eligibility processing is not authorized.',403);
            $s=$this->db->prepare('SELECT * FROM document_requests WHERE id=?'.$lock);$s->execute([$id]);$r=$s->fetch(PDO::FETCH_ASSOC);
            if(!$r)throw new DocumentWorkflowException('Document request not found.',404);
            $policy=$this->compliance->policy;$ctx=$this->compliance->context($r);$hash=$ctx['sha256'];$key=hash('sha256',$operation);
            $payload=hash('sha256',json_encode([$actor,$id,$hash,$policy->sha256],JSON_THROW_ON_ERROR));
            $s=$this->db->prepare('SELECT id,outcome,reason_code,payload_sha256 FROM document_eligibility_decisions WHERE operation_key=?');$s->execute([$key]);$old=$s->fetch(PDO::FETCH_ASSOC);
            if($old){if($old['payload_sha256']!==$payload)throw new DocumentWorkflowException('Eligibility operation conflicts with retained context.',409);unset($old['payload_sha256']);return $old+['replayed'=>true];}
            if(!in_array($r['status'],['pending','in_progress'],true))throw new DocumentWorkflowException('Only unresolved requests can be evaluated.',409);
            $this->compliance->assertEligibilityReview($r);
            if($this->source===null)throw new DocumentWorkflowException('An approved eligibility source is not configured.',503);
            $bound=['request_id'=>$id,'request_context_sha256'=>$hash,'policy_sha256'=>$policy->sha256,'operation_sha256'=>$key];
            $v=$this->source->evaluate($bound);
            if(array_diff(array_keys($v),['context','outcome','reason_code','evidence_sha256','expires_at'])!==[]||($v['context']??null)!==$bound
                ||!in_array($v['outcome']??null,['eligible','ineligible','manual_review'],true)
                ||!is_string($v['reason_code']??null)||!preg_match('/^[a-z][a-z0-9_]{0,59}$/D',$v['reason_code'])
                ||!is_string($v['evidence_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$v['evidence_sha256'])
                ||!is_int($v['expires_at']??null)||$v['expires_at']<=time())throw new DocumentWorkflowException('Trusted current eligibility evidence is required.',409);
            // Recheck context after the trusted adapter. No source may mutate it.
            if($this->compliance->context($r)['sha256']!==$hash)throw new DocumentWorkflowException('Applicant context changed during verification.',409);
            $record=bin2hex(random_bytes(16));$s=$this->db->prepare('INSERT INTO document_eligibility_decisions(id,request_id,actor_id,request_context_sha256,policy_sha256,outcome,reason_code,source_evidence_sha256,operation_key,payload_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
            $s->execute([$record,$id,$actor,$hash,$policy->sha256,$v['outcome'],$v['reason_code'],$v['evidence_sha256'],$key,$payload,gmdate('Y-m-d H:i:s')]);
            $approved=$v['outcome']==='eligible'&&$policy->service($r['document_type'])['automatic_approval_enabled'];
            if($approved)$this->approve($actor,$r,$record);
            if($v['expires_at']<=time())throw new DocumentWorkflowException('Eligibility evidence expired before the decision completed.',409);
            return ['id'=>$record,'outcome'=>$v['outcome'],'reason_code'=>$v['reason_code'],'automatically_approved'=>$approved,'replayed'=>false];
        });
    }
}

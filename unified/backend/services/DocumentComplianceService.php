<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentServicePolicy.php';
require_once __DIR__.'/DocumentServiceTransaction.php';
require_once __DIR__.'/DocumentFinanceService.php';

/** Same requests, people, fee snapshots and immutable requester audit as before.
 * Staff attestations are not biometric/issuer verification. No extra ID photo.
 */
final class DocumentComplianceService
{
    public function __construct(private readonly PDO $db,public readonly DocumentServicePolicy $policy,
        private readonly DocumentFinanceAuthority $authority){}
    public static function forRuntime(PDO $db):?self
    {
        // Legacy pure-domain unit fixtures have no admitted HTTP runtime. EVERY
        // actual unified HTTP entry defines this flag before reaching controllers.
        if(!defined('OROCONNECT_UNIFIED_ACTIVE')||OROCONNECT_UNIFIED_ACTIVE!==true)return null;
        require_once __DIR__.'/../config/UnifiedDevelopment.php';require_once __DIR__.'/UnifiedServerAuthority.php';
        $c=UnifiedDevelopment::configuration();return new self($db,DocumentServicePolicy::fromConfiguration($c),UnifiedServerAuthority::fromConfiguration($c));
    }
    private function q(string $sql,array $args=[]):PDOStatement{$s=$this->db->prepare($sql);$s->execute($args);return $s;}
    private function lock():string{return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'&&$this->db->inTransaction()?' FOR UPDATE':'';}
    private static function json(mixed $v):string{return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
    private function actor(int $id,?string $capability=null):array
    {
        $u=$this->q('SELECT id,role,verification_status FROM users WHERE id=?'.$this->lock(),[$id])->fetch(PDO::FETCH_ASSOC);
        if(!$u||$u['verification_status']!=='verified'||!in_array($u['role'],['admin','resident'],true)
            ||($capability!==null&&($u['role']!=='admin'||!$this->authority->permits($id,$capability))))throw new DocumentWorkflowException('Document review is not authorized.',403);
        return $u;
    }
    public function request(int $id):array
    {$r=$this->q('SELECT * FROM document_requests WHERE id=?'.$this->lock(),[$id])->fetch(PDO::FETCH_ASSOC);if(!$r)throw new DocumentWorkflowException('Document request not found.',404);return $r;}
    /** Called after request+business+fee inserts in the SAME creation transaction. */
    public function bindCreatedRequest(int $id,mixed $expectedPolicy):void
    {
        if(!$this->db->inTransaction())throw new LogicException('Policy snapshot requires the creation transaction.');
        if(!is_string($expectedPolicy)||!hash_equals($this->policy->sha256,$expectedPolicy))throw new DocumentWorkflowException('Document requirements changed. Reload and review the approved policy.',409);
        $r=$this->request($id);$view=$this->policy->publicView($r['document_type']);$context=$this->context($r);
        if($context['missing_fields']!==[])throw new DocumentWorkflowException('Required applicant information is incomplete.',422,['missing_fields'=>$context['missing_fields']]);
        require_once __DIR__.'/DocumentResidentProfile.php';
        $view['snapshot_contract']='document-request-information.v1';$view['request_information']=$context['data'];
        $view['applicant_information']=DocumentResidentProfile::select($context['data']['resident_fields'],$r['document_type'],$view['required_resident_fields']);
        // Retain only the profile fields required by policy/template; the current
        // broader verification context is represented by its digest, not copied.
        $view['request_information']['resident_fields']=array_intersect_key($context['data']['resident_fields'],$view['applicant_information']);
        $view['request_information_sha256']=hash('sha256',self::json($view['request_information']));
        $this->q('INSERT INTO document_request_policy_snapshots(request_id,policy_version,policy_sha256,schema_json,created_at) VALUES(?,?,?,?,?)',
            [$id,$this->policy->version(),$this->policy->sha256,self::json($view),gmdate('Y-m-d H:i:s')]);
    }
    private function assertSnapshot(array $r):void
    {
        $snapshot=$this->q('SELECT policy_sha256 FROM document_request_policy_snapshots WHERE request_id=?',[$r['id']])->fetchColumn();
        if(!is_string($snapshot)||!hash_equals($this->policy->sha256,$snapshot))throw new DocumentWorkflowException('This request needs approved policy/cutover review. No historical policy is inferred.',409);
    }
    public function context(array $r):array
    {
        $s=$this->policy->service($r['document_type']);$resident=$this->q('SELECT * FROM residents WHERE id=?'.$this->lock(),[$r['resident_id']])->fetch(PDO::FETCH_ASSOC);
        if(!$resident||($r['user_id']!==null&&(int)($resident['user_id']??0)!==(int)$r['user_id']))throw new DocumentWorkflowException('Request and resident ownership do not agree.',409);
        $values=[];$missing=[];foreach(DocumentServicePolicy::RESIDENT_FIELDS as $field)$values[$field]=$resident[$field]??null;
        foreach($s['required_resident_fields']as $field)if(!is_scalar($values[$field])||trim((string)$values[$field])==='')$missing[]=$field;
        $business=$this->q('SELECT * FROM business_clearance_details WHERE document_request_id=?',[$r['id']])->fetch(PDO::FETCH_ASSOC)?:null;
        if($business!==null){unset($business['id'],$business['created_at'],$business['updated_at']);ksort($business);}
        $fee=$this->q('SELECT fee_version_id,amount_centavos,currency FROM document_request_fees WHERE request_id=?',[$r['id']])->fetch(PDO::FETCH_ASSOC);
        if(!is_string($r['purpose']??null)||trim($r['purpose'])==='')$missing[]='purpose';
        $value=['request_id'=>(int)$r['id'],'owner_user_id'=>$r['user_id']===null?null:(int)$r['user_id'],
            'resident_id'=>(int)$r['resident_id'],'document_type'=>$r['document_type'],'purpose'=>$r['purpose']??null,
            'resident_fields'=>$values,'business'=>$business,'fee'=>$fee,'policy_sha256'=>$this->policy->sha256];
        return ['sha256'=>hash('sha256',self::json($value)),'missing_fields'=>$missing,'data'=>$value];
    }
    public function snapshot(array $r):array
    {
        $this->assertSnapshot($r);$raw=$this->q('SELECT schema_json FROM document_request_policy_snapshots WHERE request_id=?',[$r['id']])->fetchColumn();
        $v=is_string($raw)?json_decode($raw,true,24,JSON_THROW_ON_ERROR):null;
        if(!is_array($v)||($v['snapshot_contract']??null)!=='document-request-information.v1'
            ||!is_array($v['applicant_information']??null)||!is_string($v['request_information_sha256']??null)
            ||!hash_equals($v['request_information_sha256'],hash('sha256',self::json($v['request_information']??null)))
            ||($v['request_information']['request_id']??null)!==(int)$r['id']
            ||($v['request_information']['resident_id']??null)!==(int)$r['resident_id']
            ||($v['request_information']['owner_user_id']??null)!==($r['user_id']===null?null:(int)$r['user_id']))
            throw new DocumentWorkflowException('A retained request-time information snapshot is required; historical values are not inferred.',409);
        return $v;
    }
    public function generationFields(int $id):array
    {
        $r=$this->request($id);$v=$this->snapshot($r);
        return array_replace($v['request_information']['resident_fields'],$v['request_information']['business']??[],['purpose'=>$v['request_information']['purpose']]);
    }
    private function latest(int $id,string $stage):array|false
    {return $this->q('SELECT c.*,x.stage,x.request_context_sha256,x.policy_sha256,x.review_payload_sha256 FROM document_requester_checks c JOIN document_requester_contexts x ON x.check_id=c.id WHERE c.request_id=? AND x.stage=? ORDER BY c.sequence_id DESC LIMIT 1',[$id,$stage])->fetch(PDO::FETCH_ASSOC);}
    public function recordRequester(int $actor,int $id,array $v):array
    {
        if(!in_array($v['stage']??null,['processing','pickup'],true)||!in_array($v['attendee_type']??null,['resident','representative'],true)
            ||!is_array($v['proof_codes']??null)||!array_is_list($v['proof_codes'])||count($v['proof_codes'])>12
            ||!is_array($v['requirements']??null)||!array_key_exists('expected_check_id',$v)
            ||($v['expected_check_id']!==null&&(!is_string($v['expected_check_id'])||!preg_match('/^[a-f0-9]{32}$/D',$v['expected_check_id'])))
            ||!is_string($v['operation_id']??null)||!preg_match('/^[A-Za-z0-9_-]{16,96}$/D',$v['operation_id']))throw new DocumentWorkflowException('Complete the documented requester review.');
        foreach($v['proof_codes']as $code)if(!is_string($code))throw new DocumentWorkflowException('Use the approved proof codes.');
        if(count(array_unique($v['proof_codes']))!==count($v['proof_codes']))throw new DocumentWorkflowException('Proof codes must not repeat.');
        sort($v['proof_codes']);ksort($v['requirements']);
        return DocumentServiceTransaction::run($this->db,function()use($actor,$id,$v):array{
            $this->actor($actor,'requester.verify');$r=$this->request($id);$this->assertSnapshot($r);$s=$this->policy->service($r['document_type']);$ctx=$this->context($r);
            if($v['attendee_type']==='representative'&&!$s['representatives_allowed'])throw new DocumentWorkflowException('Representative collection is not authorized by this policy.',403);
            if(array_diff($v['proof_codes'],$s['proof_codes'])!==[])throw new DocumentWorkflowException('Use the approved proof codes.');
            $required=array_column($s['supporting_requirements'],'id');$keys=array_keys($v['requirements']);sort($keys);sort($required);
            if($keys!==$required)throw new DocumentWorkflowException('Review every configured supporting requirement.');
            foreach($v['requirements']as $state)if(!in_array($state,['seen','missing','uncertain'],true))throw new DocumentWorkflowException('Use the documented requirement outcomes.');
            if(($v['outcome']??null)==='verified'&&($ctx['missing_fields']!==[]||array_diff($s['proof_codes'],$v['proof_codes'])!==[]||array_filter($v['requirements'],fn($x)=>$x!=='seen')!==[]))throw new DocumentWorkflowException('Incomplete applicant/proof/requirement checks cannot be verified.',409);
            $payload=hash('sha256',self::json([$actor,$id,$v,$ctx['sha256']]));
            $old=$this->q('SELECT c.*,x.review_payload_sha256 FROM document_requester_checks c JOIN document_requester_contexts x ON x.check_id=c.id WHERE c.operation_key=?',[hash('sha256',$v['operation_id'])])->fetch(PDO::FETCH_ASSOC);
            if($old){if(!hash_equals($old['review_payload_sha256'],$payload))throw new DocumentWorkflowException('Review operation conflicts with retained evidence.',409);return ['check'=>$old,'stage'=>$v['stage'],'replayed'=>true];}
            $latest=$this->latest($id,$v['stage']);if(($latest['id']??null)!==$v['expected_check_id'])throw new DocumentWorkflowException('Requester review changed. Reload before correcting it.',409);
            $check=(new DocumentFinanceService($this->db,$this->authority))->recordRequester($actor,$id,$v['outcome']??'',$v['reason_code']??'',$v['policy_ref']??'',$v['operation_id']);
            $this->q('INSERT INTO document_requester_contexts(check_id,stage,attendee_type,proof_codes_json,requirements_json,request_context_sha256,policy_sha256,review_payload_sha256,previous_check_id) VALUES(?,?,?,?,?,?,?,?,?)',
                [$check['id'],$v['stage'],$v['attendee_type'],self::json($v['proof_codes']),self::json($v['requirements']),$ctx['sha256'],$this->policy->sha256,$payload,$v['expected_check_id']]);
            return ['check'=>$check,'stage'=>$v['stage'],'replayed'=>false];
        });
    }
    public function assertStage(array $r,string $stage):void
    {
        $this->assertSnapshot($r);$s=$this->policy->service($r['document_type']);
        if(!in_array($stage,['processing','pickup'],true))throw new LogicException('Unknown review stage.');
        if($stage==='processing'&&$s['automatic_approval_enabled']){
            $this->assertAutomaticDecision($r);
            $latest=$this->latest((int)$r['id'],$stage);
            if($latest&&$latest['outcome']!=='verified')throw new DocumentWorkflowException('An unresolved requester issue requires exceptional review.',409);
        }
        if(!$s[$stage.'_required'])return;
        // Approval is automatic, but any separately REQUIRED processing proof
        // remains required. Configure ordinary service processing only through
        // the reviewed policy; never silently reinterpret its attendance flag.
        $latest=$this->latest((int)$r['id'],$stage);$ctx=$this->context($r);
        if(!$latest||$latest['outcome']!=='verified'||$latest['policy_sha256']!==$this->policy->sha256
            ||$latest['request_context_sha256']!==$ctx['sha256']||$ctx['missing_fields']!==[])
            throw new DocumentWorkflowException('Current '.$stage.' requester verification is required.',409);
    }
    public function assertAutomaticDecision(array $r):void
    {
        $ctx=$this->context($r);$decision=$this->q('SELECT outcome,request_context_sha256,policy_sha256 FROM document_eligibility_decisions WHERE request_id=? ORDER BY sequence_id DESC LIMIT 1',[$r['id']])->fetch(PDO::FETCH_ASSOC);
        $owner=$this->q('SELECT role,verification_status FROM users WHERE id=?',[$r['user_id']])->fetch(PDO::FETCH_ASSOC);
        if(!$owner||$owner['role']!=='resident'||$owner['verification_status']!=='verified'||($ctx['data']['resident_fields']['verification_status']??null)!=='verified'||($ctx['data']['resident_fields']['masterlist_status']??null)!=='active'
            ||!$decision||$decision['outcome']!=='eligible'||$decision['request_context_sha256']!==$ctx['sha256']||$decision['policy_sha256']!==$this->policy->sha256||$ctx['missing_fields']!==[])
            throw new DocumentWorkflowException('Current server-owned eligible decision is required before preparation or release.',409);
    }
    public function assertEligibilityReview(array $r):void
    {
        $this->assertSnapshot($r);$service=$this->policy->service($r['document_type']);
        if(!$service['processing_required'])return;
        $latest=$this->latest((int)$r['id'],'processing');$ctx=$this->context($r);
        if(!$latest||$latest['outcome']!=='verified'||$latest['policy_sha256']!==$this->policy->sha256||$latest['request_context_sha256']!==$ctx['sha256']||$ctx['missing_fields']!==[])
            throw new DocumentWorkflowException('Current processing requester verification is required.',409);
    }
    public function view(int $actor,int $id):array
    {
        $u=$this->actor($actor);$r=$this->request($id);if($u['role']!=='admin'&&(int)($r['user_id']??0)!==$actor)throw new DocumentWorkflowException('Document request not found.',404);
        $ctx=$this->context($r);$history=$this->q('SELECT c.id,c.outcome,c.reason_code,c.created_at,x.stage,x.attendee_type,x.request_context_sha256,x.policy_sha256 FROM document_requester_checks c JOIN document_requester_contexts x ON x.check_id=c.id WHERE c.request_id=? ORDER BY c.sequence_id ASC',[$id])->fetchAll(PDO::FETCH_ASSOC);
        foreach($history as &$h){$h['current_context']=$h['request_context_sha256']===$ctx['sha256']&&$h['policy_sha256']===$this->policy->sha256;unset($h['request_context_sha256'],$h['policy_sha256']);}unset($h);
        $latest=[];foreach($history as $h)$latest[$h['stage']]=$h;
        $eligibility=$this->q('SELECT id,outcome,reason_code,created_at,request_context_sha256,policy_sha256 FROM document_eligibility_decisions WHERE request_id=? ORDER BY sequence_id',[$id])->fetchAll(PDO::FETCH_ASSOC);
        foreach($eligibility as &$e){$e['current_context']=$e['request_context_sha256']===$ctx['sha256']&&$e['policy_sha256']===$this->policy->sha256;unset($e['request_context_sha256'],$e['policy_sha256']);}unset($e);
        $snapshot=$this->snapshot($r);
        $pickupStatus=['status'=>'not_queued'];
        if(defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true){require_once __DIR__.'/DocumentPickupNotification.php';$pickupStatus=DocumentPickupNotification::status($this->db,$id);}
        return ['request_id'=>$id,'policy'=>$this->policy->publicView($r['document_type']),'missing_fields'=>$ctx['missing_fields'],
            'applicant_information'=>$snapshot['applicant_information'],'document_information'=>$snapshot['request_information']['business'],
            'review_history'=>$history,'latest_checks'=>$latest,'eligibility_history'=>$eligibility,'pickup_notification'=>$pickupStatus,'evidence_upload_enabled'=>false];
    }
    public function authorizePrint(int $actor,int $id,string $template):void
    {
        DocumentServiceTransaction::run($this->db,function()use($actor,$id,$template):array{
            $this->actor($actor,'documents.print');$r=$this->request($id);$s=$this->policy->service($r['document_type']);
            if($s['template']!==$template||!in_array($r['status'],$s['printable_statuses'],true))throw new DocumentWorkflowException('This request is not authorized for this approved print template.',409);
            $this->assertStage($r,'processing');if($r['status']==='released')$this->assertStage($r,'pickup');
            // Preparation/preview/printing happens BEFORE physical payment at pickup.
            // A released copy still requires the existing release/payment evidence.
            if($r['status']==='released')(new DocumentFinanceService($this->db,$this->authority))->assertRelease($r);return [];
        });
    }
}

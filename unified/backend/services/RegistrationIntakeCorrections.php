<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeSubmissionService.php';

/** D06 over existing case/revision/operation/audit tables. Never a new account,
 * password reset, legacy approval or rejected-case reopening. All old evidence
 * remains immutable. Every new revision requires fresh evidence/OCR/OTP/KYC.
 */
final class RegistrationIntakeCorrections
{
    private readonly RegistrationIntakeRepository $repo;
    public function __construct(private readonly PDO $db,private readonly RegistrationIntakePersistenceData $codec,
        private readonly RegistrationIntakeSubmissionAuthorization $authority,private readonly ?Closure $reviewer=null)
    {$this->repo=new RegistrationIntakeRepository($db,$codec);}
    private function q(string $sql,array $a=[]):PDOStatement{$s=$this->db->prepare($sql);$s->execute($a);return $s;}
    private static function fail(string $code,int $status=409):never{throw new RegistrationIntakePersistenceException($code,$status);}
    public function request(int $actor,string $id,int $revision,string $request,array $fields,array $sides,string $instruction):array
    {
        $this->authority->assertBoundary($this->db);if(!$this->reviewer)self::fail('INTAKE_CORRECTION_REVIEW_DISABLED',503);
        ($this->reviewer)($actor);RegistrationIntakePersistenceData::hex($id,32);RegistrationIntakePersistenceData::hex($request,32);
        RegistrationIntakePersistenceData::text($instruction,500);
        if(!array_is_list($fields)||!array_is_list($sides)||count($fields)+count($sides)<1||count(array_unique($fields))!==count($fields)
            ||count(array_unique($sides))!==count($sides)||array_diff($fields,RegistrationIntakeJson::CORRECTION_FIELDS)!==[]||array_diff($sides,['front','back'])!==[])self::fail('INTAKE_CORRECTION_SCOPE_INVALID',422);
        sort($fields);sort($sides);$payload=hash('sha256',RegistrationIntakePersistenceData::json([$revision,$fields,$sides,$instruction]));
        return $this->repo->transaction(function()use($actor,$id,$revision,$request,$fields,$sides,$instruction,$payload):array{
            $u=$this->q('SELECT role,verification_status FROM users WHERE id=? FOR UPDATE',[$actor])->fetch(PDO::FETCH_ASSOC);
            if(!$u||$u['role']!=='admin'||$u['verification_status']!=='verified')self::fail('INTAKE_ADMIN_REQUIRED',403);
            ($this->reviewer)($actor);
            $i=$this->q('SELECT * FROM registration_intakes WHERE public_id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
            if(!$i||$i['user_id']===null)self::fail('INTAKE_NOT_FOUND',404);
            $old=$this->q("SELECT payload_hash,response_schema_json FROM registration_intake_operations WHERE intake_id=? AND action='correction_request' AND request_key_hash=UNHEX(?)",[$i['id'],hash('sha256',$request)])->fetch(PDO::FETCH_ASSOC);
            if($old){if(!hash_equals(bin2hex($old['payload_hash']),$payload))self::fail('INTAKE_IDEMPOTENCY_CONFLICT');return json_decode($old['response_schema_json'],true,16,JSON_THROW_ON_ERROR)+['replayed'=>true];}
            $account=$this->q('SELECT role,verification_status FROM users WHERE id=? FOR UPDATE',[$i['user_id']])->fetch(PDO::FETCH_ASSOC);
            $log=$this->q('SELECT user_id,verification_status FROM face_verification_logs WHERE id=? FOR UPDATE',[$i['verification_log_id']])->fetch(PDO::FETCH_ASSOC);
            if(!$account||$account['role']!=='resident'||$account['verification_status']!=='pending'||!$log||(int)$log['user_id']!==(int)$i['user_id']
                ||!in_array($log['verification_status'],['pending','under_review'],true)||!in_array($i['workflow_state'],['awaiting_biometrics','admin_review'],true)||(int)$i['current_revision']!==$revision)self::fail('INTAKE_CORRECTION_STATE_CHANGED');
            $rev=$this->q('SELECT * FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE',[$i['id'],$revision])->fetch(PDO::FETCH_ASSOC);
            if(!$rev||$rev['sealed_at']===null||array_diff($sides,$this->codec->profile($rev['profile_id'],$rev['id_type'])['sides'])!==[])self::fail('INTAKE_CORRECTION_SCOPE_INVALID',422);
            // Superseded KYC cannot approve: current state changes under SAME mutex.
            $body=['correction_request_id'=>bin2hex(random_bytes(16)),'scope'=>['target_fields'=>$fields,'target_sides'=>$sides],'instruction'=>$instruction];
            $json=RegistrationIntakePersistenceData::json($body);
            VerificationService::logReviewAuditStrict($this->db,(int)$i['verification_log_id'],$actor,'registration_intake_correction_requested','pending','pending',$json);
            $event=(int)$this->db->lastInsertId();
            $this->q("UPDATE registration_intakes SET workflow_state='correction_requested',correction_event_id=?,open_correction_json=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?",[$event,$json,$i['id']]);
            $result=['intake_id'=>$id,'revision'=>$revision,'registration_status'=>'pending','workflow_state'=>'correction_requested','correction'=>$body,'automatic_activation'=>false];
            $this->record((int)$i['id'],$revision,'correction_request',$request,$payload,$result);return $result;
        });
    }
    public function resume(int $user,string $id):array
    {return $this->resumeScope(['user_id'=>$user],$id);}
    public function resumeScope(array $scope,string $id):array
    {
        $this->authority->assertBoundary($this->db);
        return $this->repo->transaction(function()use($scope,$id):array{
            $i=$this->repo->owned($scope,$id);
            if($i['user_id']!==null){$u=$this->q('SELECT verification_status FROM users WHERE id=? FOR UPDATE',[$i['user_id']])->fetchColumn();if($u!=='pending')self::fail('INTAKE_PENDING_REQUIRED',403);}
            $r=$this->q('SELECT id,revision,parent_revision,profile_id,id_type,sealed_at,correction_scope_json,correction_request_id FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE',[$i['id'],$i['current_revision']])->fetch(PDO::FETCH_ASSOC);
            $ready=(int)$this->q("SELECT COUNT(*) FROM registration_intake_evidence WHERE revision_id=? AND processed_at IS NOT NULL AND retention_state='retained'",[$r['id']])->fetchColumn();
            return ['intake_id'=>$id,'revision'=>(int)$i['current_revision'],'profile_id'=>$r['profile_id'],'id_type'=>$r['id_type'],
                'parent_revision'=>$r['parent_revision']===null?null:(int)$r['parent_revision'],'correction_request_id'=>$r['correction_request_id'],
                'workflow_state'=>$i['workflow_state'],'registration_status'=>'pending','sealed'=>$r['sealed_at']!==null,
                'review_available'=>$r['sealed_at']===null&&$ready===count($this->codec->profile($r['profile_id'],$r['id_type'])['sides']),
                'correction'=>$i['open_correction_json']===null?null:json_decode($i['open_correction_json'],true,16,JSON_THROW_ON_ERROR),
                'all_sides_require_fresh_capture'=>true,'automatic_activation'=>false];
        });
    }
    public function retake(array $scope,string $id,int $expected,string $request,stdClass $upload):array
    {
        $this->authority->assertBoundary($this->db);RegistrationIntakePersistenceData::hex($request,32);$this->codec->checkNotice($upload,'upload_ocr');
        $payload=hash('sha256',RegistrationIntakePersistenceData::json([$expected,$upload]));
        return $this->repo->transaction(function()use($scope,$id,$expected,$request,$upload,$payload):array{
            $i=$this->repo->owned($scope,$id);
            $receipt=$this->q("SELECT payload_hash,response_schema_json FROM registration_intake_operations WHERE intake_id=? AND action='retake' AND request_key_hash=UNHEX(?)",[$i['id'],hash('sha256',$request)])->fetch(PDO::FETCH_ASSOC);
            if($receipt){if(!hash_equals(bin2hex($receipt['payload_hash']),$payload))self::fail('INTAKE_IDEMPOTENCY_CONFLICT');return json_decode($receipt['response_schema_json'],true,16,JSON_THROW_ON_ERROR)+['replayed'=>true];}
            if(!in_array($i['workflow_state'],['draft','needs_input'],true))self::fail('INTAKE_RETAKE_NOT_DRAFT');
            if($i['user_id']!==null&&$this->q('SELECT verification_status FROM users WHERE id=? FOR UPDATE',[$i['user_id']])->fetchColumn()!=='pending')self::fail('INTAKE_PENDING_REQUIRED',403);
            $old=$this->q('SELECT * FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE',[$i['id'],$expected])->fetch(PDO::FETCH_ASSOC);
            if(!$old||$old['sealed_at']!==null)self::fail('INTAKE_RETAKE_NOT_DRAFT');
            $active=(int)$this->q("SELECT COUNT(*) FROM registration_intake_operations WHERE intake_id=? AND revision=? AND status IN ('running','reserved','uncertain')",[$i['id'],$expected])->fetchColumn();
            if($active>0)self::fail('INTAKE_OPERATION_RECONCILIATION_REQUIRED');
            $next=$this->repo->appendRevision($scope,$id,$expected,$old['profile_id'],$old['id_type'],$upload);
            $result=['intake_id'=>$id,'revision'=>$next,'parent_revision'=>$expected,'correction_request_id'=>$old['correction_request_id'],'same_account'=>$i['user_id']!==null,'automatic_activation'=>false];
            $this->record((int)$i['id'],$next,'retake',$request,$payload,$result);return $result;
        });
    }
    public function begin(int $user,string $id,int $expected,string $request,stdClass $upload):array
    {
        $this->authority->assertBoundary($this->db);RegistrationIntakePersistenceData::hex($request,32);$this->codec->checkNotice($upload,'upload_ocr');
        $payload=hash('sha256',RegistrationIntakePersistenceData::json([$expected,$upload]));
        return $this->repo->transaction(function()use($user,$id,$expected,$request,$upload,$payload):array{
            $i=$this->repo->owned(['user_id'=>$user],$id);
            $old=$this->q("SELECT payload_hash,response_schema_json FROM registration_intake_operations WHERE intake_id=? AND action='correction_begin' AND request_key_hash=UNHEX(?)",[$i['id'],hash('sha256',$request)])->fetch(PDO::FETCH_ASSOC);
            if($old){if(!hash_equals(bin2hex($old['payload_hash']),$payload))self::fail('INTAKE_IDEMPOTENCY_CONFLICT');return json_decode($old['response_schema_json'],true,16,JSON_THROW_ON_ERROR)+['replayed'=>true];}
            $u=$this->q('SELECT verification_status FROM users WHERE id=? FOR UPDATE',[$user])->fetchColumn();
            $r=$this->q('SELECT profile_id,id_type FROM registration_intake_revisions WHERE intake_id=? AND revision=?',[$i['id'],$expected])->fetch(PDO::FETCH_ASSOC);
            if($u!=='pending'||!$r||$i['workflow_state']!=='correction_requested')self::fail('INTAKE_CORRECTION_NOT_OPEN');
            $next=$this->repo->appendRevision(['user_id'=>$user],$id,$expected,$r['profile_id'],$r['id_type'],$upload);
            $result=['intake_id'=>$id,'revision'=>$next,'profile_id'=>$r['profile_id'],'id_type'=>$r['id_type'],'workflow_state'=>'draft','registration_status'=>'pending','requires_fresh_evidence'=>true,'requires_fresh_otp'=>true,'requires_fresh_kyc'=>true,'automatic_activation'=>false];
            $this->record((int)$i['id'],$next,'correction_begin',$request,$payload,$result);return $result;
        });
    }
    private function record(int $id,int $revision,string $action,string $key,string $payload,array $body):void
    {$this->q("INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) VALUES(?,?,?,UNHEX(?),UNHEX(?),'succeeded',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),?,?)",[$id,$revision,$action,hash('sha256',$key),$payload,$action.'_recorded',RegistrationIntakePersistenceData::json($body)]);}
}

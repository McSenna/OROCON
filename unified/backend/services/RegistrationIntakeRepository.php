<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakePersistenceData.php';
require_once __DIR__.'/RegistrationTransaction.php';

final class RegistrationIntakePersistenceException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $httpStatus = 409)
    { parent::__construct($reason); }
}

/**
 * A2 persistence primitive, not a registration controller/workflow. Caller owns
 * transactions and supplies SERVER-owned scope/policy/validated storage metadata.
 * No credentials, real OCR, files, transports, account creation or activation.
 * No default policy: D02/D04-approved runtime adapters do not exist yet.
 */
final class RegistrationIntakeRepository
{
    public function __construct(private readonly PDO $db, private readonly RegistrationIntakePersistenceData $codec)
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $db->getAttribute(PDO::ATTR_EMULATE_PREPARES)) throw new LogicException('INTAKE_PDO_CONFIGURATION');
    }

    /** One short transaction. Ambiguous commit never authorizes a retry/cleanup. */
    public function transaction(callable $work): mixed
    {return RegistrationTransaction::guard($this->db,fn()=>$this->transactionBody($work));}
    private function transactionBody(callable $work): mixed
    {
        if ($this->db->inTransaction()) throw new LogicException('INTAKE_TRANSACTION_ALREADY_ACTIVE');
        try { if(!$this->db->beginTransaction())throw new RuntimeException(); }
        catch(Throwable) { throw new RegistrationIntakePersistenceException('INTAKE_TRANSACTION_UNAVAILABLE',503); }
        try { $result = $work($this); }
        catch (Throwable $error) {
            try {
                if (!$this->db->inTransaction() || !$this->db->rollBack()) throw new RuntimeException();
            } catch (Throwable) { RegistrationTransaction::uncertain($this->db);throw new RegistrationIntakePersistenceException('RECONCILIATION_REQUIRED',503); }
            if ($error instanceof PDOException) throw new RegistrationIntakePersistenceException('INTAKE_WRITE_CONFLICT',409);
            throw $error;
        }
        try { if (!$this->db->commit()) throw new RuntimeException(); }
        catch (Throwable) { RegistrationTransaction::uncertain($this->db);throw new RegistrationIntakePersistenceException('RECONCILIATION_REQUIRED',503); }
        return $result;
    }

    /** @param array{session_hash?:string,user_id?:int} $scope Trusted, never from JSON. */
    public function owned(#[SensitiveParameter] array $scope, string $publicId): array
    {
        $this->requireTransaction();
        RegistrationIntakePersistenceData::hex($publicId,32);
        if (array_keys($scope) === ['session_hash']) {
            RegistrationIntakePersistenceData::hex($scope['session_hash'],64);
            $row = $this->one('SELECT * FROM registration_intakes WHERE public_id=? AND owner_session_hash=UNHEX(?) AND user_id IS NULL FOR UPDATE',[$publicId,$scope['session_hash']]);
        } elseif (array_keys($scope) === ['user_id'] && is_int($scope['user_id']) && $scope['user_id'] > 0) {
            $row = $this->one('SELECT * FROM registration_intakes WHERE public_id=? AND user_id=? AND owner_session_hash IS NULL FOR UPDATE',[$publicId,$scope['user_id']]);
        } else throw new InvalidArgumentException('INTAKE_SCOPE_INVALID');
        if (!$row) throw new RegistrationIntakePersistenceException('INTAKE_NOT_FOUND',404);
        return $row; // Internal only: includes private owner/hash metadata.
    }

    public function createDraft(#[SensitiveParameter] string $ownerHash, #[SensitiveParameter] stdClass $request): array
    {
        $this->requireTransaction();
        RegistrationIntakePersistenceData::hex($ownerHash,64);
        if (!RegistrationIntakeFieldPolicy::validate($request,'intake')['valid']) throw new InvalidArgumentException('INTAKE_METADATA_INVALID');
        $this->codec->profile($request->profile_id,$request->id_type);
        $this->codec->checkNotice($request->upload_consent,'upload_ocr');
        // Closed bootstrap only: no password/OTP/PII ever enters these hashes.
        $requestHash = hash('sha256',$request->request_id);
        $payload = hash('sha256',RegistrationIntakePersistenceData::json([
            $request->schema_version,$request->id_type,$request->profile_id,
            $request->upload_consent->notice_version,$request->upload_consent->notice_sha256,
        ]));
        $rows = $this->query('SELECT *, HEX(create_payload_hash) AS payload FROM registration_intakes WHERE owner_session_hash=UNHEX(?) FOR UPDATE',[$ownerHash])->fetchAll(PDO::FETCH_ASSOC);
        $now = $this->now();
        foreach ($rows as $row) {
            if (hash_equals(bin2hex($row['create_request_key_hash']),$requestHash)) {
                if (!hash_equals(strtolower($row['payload']),$payload)) throw new RegistrationIntakePersistenceException('INTAKE_IDEMPOTENCY_CONFLICT');
                return ['intake_id'=>$row['public_id'],'revision'=>1,'replayed'=>true];
            }
            if (in_array($row['workflow_state'],['draft','needs_input'],true) && $row['initial_draft_expires_at'] > $now)
                throw new RegistrationIntakePersistenceException('INTAKE_ACTIVE_DRAFT_EXISTS');
        }
        $publicId = bin2hex(random_bytes(16));
        $expires = (new DateTimeImmutable($now,new DateTimeZone('UTC')))->modify('+1800 seconds')->format('Y-m-d H:i:s.u');
        $this->query('INSERT INTO registration_intakes(public_id,owner_session_hash,workflow_state,current_revision,created_at,updated_at,initial_draft_expires_at,field_policy_version,profile_policy_version,create_request_key_hash,create_payload_hash) VALUES(?,UNHEX(?),\'draft\',1,?,?,?,?,?,UNHEX(?),UNHEX(?))',
            [$publicId,$ownerHash,$now,$now,$expires,$this->codec->version('field_version'),$this->codec->version('profile_version'),$requestHash,$payload]);
        $id = (int)$this->db->lastInsertId();
        $this->insertRevision($id,1,null,$request->profile_id,$request->id_type,$expires,$now,null,null);
        $response = ['intake_id'=>$publicId,'revision'=>1,'replayed'=>false];
        $this->query('INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) VALUES(?,1,\'create\',UNHEX(?),UNHEX(?),\'succeeded\',?,?,\'draft_created\',?)',
            [$id,$requestHash,$payload,$now,$now,RegistrationIntakePersistenceData::json($response)]);
        return $response;
    }

    public function appendRevision(#[SensitiveParameter] array $scope, string $id, int $expected, string $profileId,
        string $idType, #[SensitiveParameter] stdClass $uploadAck): int
    {
        $case = $this->owned($scope,$id);
        $old = $this->current($case,$expected,false);
        $this->codec->profile($profileId,$idType);
        $this->codec->checkNotice($uploadAck,'upload_ocr');
        $correctionId = $old['correction_request_id']; $correctionScope = $old['correction_scope_json'];
        if ($old['sealed_at'] !== null) {
            // A later reviewer writes and audits the event in the SAME transaction.
            // No resident flag alone can open a correction. Rejected never reopens.
            if ($case['workflow_state'] !== 'correction_requested' || $case['user_id'] === null || $case['correction_event_id'] === null)
                throw new RegistrationIntakePersistenceException('INTAKE_CORRECTION_NOT_OPEN');
            $event = $this->one('SELECT e.*,u.role,l.user_id AS applicant_id,l.verification_status AS log_state FROM verification_review_logs e JOIN users u ON u.id=e.admin_id JOIN face_verification_logs l ON l.id=e.verification_log_id WHERE e.id=? FOR UPDATE',[$case['correction_event_id']]);
            $account = $this->one('SELECT verification_status FROM users WHERE id=?',[$case['user_id']]);
            $correction = json_decode($case['open_correction_json'] ?? 'null',true,16,JSON_THROW_ON_ERROR);
            if (!$event || $event['role'] !== 'admin' || (int)$event['verification_log_id'] !== (int)$case['verification_log_id']
                || (int)$event['applicant_id'] !== (int)$case['user_id'] || !in_array($event['log_state'],['pending','under_review'],true)
                || $event['action'] !== 'registration_intake_correction_requested' || ($account['verification_status'] ?? null) !== 'pending'
                || !is_array($correction) || $event['notes'] !== $case['open_correction_json'])
                throw new RegistrationIntakePersistenceException('INTAKE_CORRECTION_NOT_OPEN');
            RegistrationIntakePersistenceData::keys($correction,['correction_request_id','scope','instruction']);
            RegistrationIntakePersistenceData::hex($correction['correction_request_id'] ?? null,32);
            RegistrationIntakePersistenceData::text($correction['instruction'] ?? null,500);
            $targets=$correction['scope'] ?? null;
            if(!is_array($targets))throw new InvalidArgumentException('INTAKE_METADATA_INVALID');
            RegistrationIntakePersistenceData::keys($targets,['target_fields','target_sides']);
            if(!is_array($targets['target_fields']??null) || !array_is_list($targets['target_fields'])
                || array_diff($targets['target_fields'],RegistrationIntakeJson::CORRECTION_FIELDS)!==[])throw new InvalidArgumentException('INTAKE_METADATA_INVALID');
            if(isset($targets['target_sides']) && (!is_array($targets['target_sides']) || !array_is_list($targets['target_sides'])
                || array_diff($targets['target_sides'],$this->codec->profile($profileId,$idType)['sides'])!==[]))throw new InvalidArgumentException('INTAKE_METADATA_INVALID');
            if ($profileId !== $old['profile_id'] || $idType !== $old['id_type'])
                throw new RegistrationIntakePersistenceException('INTAKE_PROFILE_CORRECTION_ADAPTER_REQUIRED');
            $correctionId = $correction['correction_request_id'];
            $correctionScope = $case['open_correction_json'];
        } elseif (!in_array($case['workflow_state'],['draft','needs_input'],true)) throw new RegistrationIntakePersistenceException('INTAKE_STATE_CONFLICT');
        $next = $expected+1;
        if ($next > 10) throw new RegistrationIntakePersistenceException('INTAKE_REVISION_LIMIT');
        $now = $this->now();
        $expires=$old['sealed_at']===null ? $old['draft_expires_at'] : (new DateTimeImmutable($now,new DateTimeZone('UTC')))->modify('+1800 seconds')->format('Y-m-d H:i:s.u');
        $this->insertRevision((int)$case['id'],$next,$expected,$profileId,$idType,$expires,$now,$correctionId,$correctionScope);
        $this->query('UPDATE registration_intakes SET current_revision=?,workflow_state=\'draft\',updated_at=? WHERE id=?',[$next,$now,$case['id']]);
        return $next;
    }

    /** Trusted post-validation private storage metadata; creates no file. */
    public function attachEvidence(#[SensitiveParameter] array $scope,string $id,int $expected,#[SensitiveParameter] array $metadata): string
    {
        $case=$this->owned($scope,$id);$revision=$this->current($case,$expected);
        $metadata=RegistrationIntakePersistenceData::evidence($metadata);
        $profile=$this->codec->profile($revision['profile_id'],$revision['id_type']);
        if (!in_array($metadata['side'],$profile['sides'],true)) throw new InvalidArgumentException('INTAKE_SIDE_INVALID');
        $evidenceId=bin2hex(random_bytes(16));
        $this->query('INSERT INTO registration_intake_evidence(public_id,revision_id,side,storage_reference,mime,byte_count,content_sha256,declared_capture_source,created_at) VALUES(?,?,?,?,?,?,UNHEX(?),?,?)',
            [$evidenceId,$revision['id'],$metadata['side'],$metadata['storage_reference'],$metadata['mime'],$metadata['byte_count'],$metadata['content_sha256'],$metadata['declared_capture_source'],$this->now()]);
        return $evidenceId;
    }

    /** Only OCR reservations currently exist; no generic arbitrary payload hashing. */
    public function reserveExtraction(#[SensitiveParameter] array $scope,string $id,int $expected,string $evidenceId,string $requestId): array
    {
        $case=$this->owned($scope,$id);$revision=$this->current($case,$expected);
        RegistrationIntakePersistenceData::hex($evidenceId,32);RegistrationIntakePersistenceData::hex($requestId,32);
        $evidence=$this->one('SELECT * FROM registration_intake_evidence WHERE public_id=? AND revision_id=? FOR UPDATE',[$evidenceId,$revision['id']]);
        if (!$evidence) throw new RegistrationIntakePersistenceException('INTAKE_NOT_FOUND',404);
        $key=hash('sha256',$requestId);$payload=hash('sha256',$evidenceId.':'.bin2hex($evidence['content_sha256']));
        $old=$this->one('SELECT * FROM registration_intake_operations WHERE intake_id=? AND action=\'ocr\' AND request_key_hash=UNHEX(?) FOR UPDATE',[$case['id'],$key]);
        if ($old) {
            if (!hash_equals(bin2hex($old['payload_hash']),$payload) || (int)$old['revision']!==$expected)
                throw new RegistrationIntakePersistenceException('INTAKE_IDEMPOTENCY_CONFLICT');
            if ($old['status']==='succeeded') return ['replayed'=>true,'result'=>json_decode($old['response_schema_json'],true,16,JSON_THROW_ON_ERROR)];
            throw new RegistrationIntakePersistenceException('INTAKE_OPERATION_NOT_RETRYABLE');
        }
        if ($evidence['processed_at']!==null) throw new RegistrationIntakePersistenceException('INTAKE_EXTRACTION_IMMUTABLE');
        $busy=$this->one('SELECT id FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action=\'ocr\' AND payload_hash=UNHEX(?) AND status IN (\'reserved\',\'running\',\'uncertain\') LIMIT 1 FOR UPDATE',[$case['id'],$expected,$payload]);
        if($busy)throw new RegistrationIntakePersistenceException('INTAKE_OPERATION_NOT_RETRYABLE');
        $token=bin2hex(random_bytes(32));$now=$this->now();
        $lease=(new DateTimeImmutable($now,new DateTimeZone('UTC')))->modify('+30 seconds')->format('Y-m-d H:i:s.u');
        $this->query('INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,reservation_token_hash,lease_expires_at) VALUES(?,?,\'ocr\',UNHEX(?),UNHEX(?),\'running\',?,UNHEX(?),?)',
            [$case['id'],$expected,$key,$payload,$now,hash('sha256',$token),$lease]);
        return ['operation_id'=>(int)$this->db->lastInsertId(),'reservation_token'=>$token,'replayed'=>false];
    }

    public function recordExtraction(#[SensitiveParameter] array $scope,string $id,int $expected,string $evidenceId,
        int $operationId,#[SensitiveParameter] string $token,#[SensitiveParameter] array $result): string
    {
        $case=$this->owned($scope,$id);$revision=$this->current($case,$expected);
        RegistrationIntakePersistenceData::hex($token,64);RegistrationIntakePersistenceData::hex($evidenceId,32);
        $op=$this->one('SELECT * FROM registration_intake_operations WHERE id=? AND intake_id=? FOR UPDATE',[$operationId,$case['id']]);
        $e=$this->one('SELECT * FROM registration_intake_evidence WHERE public_id=? AND revision_id=? FOR UPDATE',[$evidenceId,$revision['id']]);
        $now=$this->now();
        if (!$op || !$e || $op['action']!=='ocr' || (int)$op['revision']!==$expected || $op['status']!=='running'
            || !hash_equals(bin2hex($op['reservation_token_hash']),hash('sha256',$token)) || $op['lease_expires_at']<=$now
            || !hash_equals(bin2hex($op['payload_hash']),hash('sha256',$evidenceId.':'.bin2hex($e['content_sha256']))) || $e['processed_at']!==null)
            throw new RegistrationIntakePersistenceException('INTAKE_RESERVATION_INVALID');
        $result=$this->codec->extraction($result,$evidenceId,$e['side'],$revision['id_type']);
        $extractionId=bin2hex(random_bytes(16));
        $this->query('UPDATE registration_intake_evidence SET extraction_id=?,extraction_outcome=?,observed_fields_json=?,recognized_type=?,issues_json=?,parser_version=?,completeness_label=?,processing_ms=?,processed_at=? WHERE id=?',
            [$extractionId,$result['outcome'],RegistrationIntakePersistenceData::json((object)$result['fields']),$result['recognized_type'],
                RegistrationIntakePersistenceData::json($result['issues']),$this->codec->version('parser_version'),$result['completeness_label'],$result['processing_ms'],$now,$e['id']]);
        $this->query('UPDATE registration_intake_operations SET status=\'succeeded\',completed_at=?,result_code=\'extraction_recorded\',response_schema_json=? WHERE id=?',
            [$now,RegistrationIntakePersistenceData::json(['evidence_id'=>$evidenceId,'extraction_id'=>$extractionId]),$operationId]);
        return $extractionId;
    }

    /**
     * Freeze validated synthetic persistence snapshot only. NOT account submission:
     * no OTP consumption/user creation/review decisions/session/notification here.
     * A future workflow must bind a pending account and strict audit in the same tx.
     */
    public function sealSnapshot(#[SensitiveParameter] array $scope,string $id,int $expected,
        #[SensitiveParameter] stdClass $details,#[SensitiveParameter] stdClass $ack,#[SensitiveParameter] stdClass $corrections): void
    {
        $case=$this->owned($scope,$id);$revision=$this->current($case,$expected);
        $this->codec->checkNotice($ack,'registration_submission');
        $validated=RegistrationIntakeFieldPolicy::validateDetails($details,null,$revision['id_type']);
        $dummy=(object)['corrections'=>$corrections];
        if (!$validated['valid'] || !RegistrationIntakeJson::validateShape($dummy,'submit')['valid']) throw new InvalidArgumentException('INTAKE_METADATA_INVALID');
        if($revision['correction_scope_json']!==null) {
            $targets=json_decode($revision['correction_scope_json'],true,16,JSON_THROW_ON_ERROR)['scope']['target_fields'];
            $parent=$this->one('SELECT submitted_details_json FROM registration_intake_revisions WHERE intake_id=? AND revision<=? AND sealed_at IS NOT NULL ORDER BY revision DESC LIMIT 1',[$case['id'],$revision['parent_revision']]);
            $original=json_decode($parent['submitted_details_json'],true,16,JSON_THROW_ON_ERROR);
            foreach($validated['data']['details'] as $field=>$value)if(!in_array($field,$targets,true) && ($original[$field]??null)!==$value)
                throw new RegistrationIntakePersistenceException('INTAKE_CORRECTION_SCOPE_CONFLICT');
        }
        foreach (get_object_vars($corrections) as $field=>$reason) {
            if (!is_string($reason->reason ?? null) || !in_array($reason->reason,['ocr_reading_error','information_changed','not_on_id','other'],true)) throw new InvalidArgumentException('INTAKE_METADATA_INVALID');
            if (isset($reason->note)) RegistrationIntakePersistenceData::text($reason->note,300);
        }
        $evidence=$this->query('SELECT * FROM registration_intake_evidence WHERE revision_id=? ORDER BY side FOR UPDATE',[$revision['id']])->fetchAll(PDO::FETCH_ASSOC);
        $sides=array_column($evidence,'side');sort($sides);$required=$this->codec->profile($revision['profile_id'],$revision['id_type'])['sides'];sort($required);
        if ($sides!==$required) throw new RegistrationIntakePersistenceException('INTAKE_EVIDENCE_INCOMPLETE');
        $summary=[];$set=[];
        foreach ($evidence as $e) {
            if ($e['processed_at']===null || $e['retention_state']!=='retained') throw new RegistrationIntakePersistenceException('INTAKE_EVIDENCE_INCOMPLETE');
            $summary[]=['evidence_id'=>$e['public_id'],'side'=>$e['side'],'extraction_id'=>$e['extraction_id'],
                'fields'=>json_decode($e['observed_fields_json'],true,16,JSON_THROW_ON_ERROR),'issues'=>json_decode($e['issues_json'],true,16,JSON_THROW_ON_ERROR)];
            $set[]=[$e['public_id'],$e['side'],bin2hex($e['content_sha256'])];
        }
        $now=$this->now();$summaryJson=RegistrationIntakePersistenceData::json($summary);
        $this->query('UPDATE registration_intake_revisions SET sealed_at=?,submitted_at=?,information_confirmed_at=?,submitted_details_json=?,extraction_summary_json=?,corrections_json=?,submission_consent_json=?,evidence_set_sha256=UNHEX(?),extraction_result_sha256=UNHEX(?) WHERE id=?',
            [$now,$now,$now,RegistrationIntakePersistenceData::json($validated['data']['details']),$summaryJson,
                RegistrationIntakePersistenceData::json($corrections),$this->codec->receipt('registration_submission',$expected,$now),
                hash('sha256',RegistrationIntakePersistenceData::json($set)),hash('sha256',$summaryJson),$revision['id']]);
        $this->query('UPDATE registration_intakes SET workflow_state=\'awaiting_biometrics\',updated_at=? WHERE id=?',[$now,$case['id']]);
    }

    private function insertRevision(int $case,int $revision,?int $parent,string $profile,string $type,string $expires,string $now,?string $correction,?string $scope): void
    {
        $this->query('INSERT INTO registration_intake_revisions(intake_id,revision,parent_revision,profile_id,id_type,draft_expires_at,created_at,parser_version,field_policy_version,upload_consent_json,correction_request_id,correction_scope_json) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',
            [$case,$revision,$parent,$profile,$type,$expires,$now,$this->codec->version('parser_version'),$this->codec->version('field_version'),$this->codec->receipt('upload_ocr',$revision,$now),$correction,$scope]);
    }
    private function current(array $case,int $expected,bool $unsealed=true): array
    {
        if ($expected<1 || (int)$case['current_revision']!==$expected || $case['workflow_state']==='rejected') throw new RegistrationIntakePersistenceException('INTAKE_STALE_REVISION');
        $row=$this->one('SELECT * FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE',[$case['id'],$expected]);
        if (!$row || ($unsealed && ($row['sealed_at']!==null || !in_array($case['workflow_state'],['draft','needs_input'],true)))) throw new RegistrationIntakePersistenceException('INTAKE_REVISION_IMMUTABLE');
        if ($row['sealed_at']===null && $row['draft_expires_at']<=$this->now()) throw new RegistrationIntakePersistenceException('INTAKE_DRAFT_EXPIRED',410);
        return $row;
    }
    private function now(): string { return (string)$this->db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(); }
    private function requireTransaction(): void { if (!$this->db->inTransaction()) throw new LogicException('INTAKE_TRANSACTION_REQUIRED'); }
    private function query(string $sql,#[SensitiveParameter] array $parameters): PDOStatement
    { $stmt=$this->db->prepare($sql);$stmt->execute($parameters);return $stmt; }
    private function one(string $sql,#[SensitiveParameter] array $parameters): ?array
    { $row=$this->query($sql,$parameters)->fetch(PDO::FETCH_ASSOC);return $row ?: null; }
}

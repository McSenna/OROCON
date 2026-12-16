<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeOcrParser.php';
require_once __DIR__.'/RegistrationIntakeRepository.php';
require_once __DIR__.'/RegistrationIntakeEvidenceAuthorization.php';
require_once __DIR__.'/IdentityUploadService.php';
require_once __DIR__.'/IdentityRequestLimits.php';
require_once __DIR__.'/DocumentImageQualityProcess.php';
require_once __DIR__.'/../helpers/paths.php';

/** B2 unwired infrastructure. Default DENY; no account, OCR or public endpoint.
 * Scope and authorization adapter are supplied by trusted server composition.
 * Existing A2 tables and IdentityUploadService remain the sole persistence/storage.
 */
final class RegistrationIntakeEvidenceService
{
    public const MAX_IMAGE_BYTES=4000000;
    private readonly RegistrationIntakeRepository $repository;
    public function __construct(private readonly PDO $db,
        private readonly RegistrationIntakePersistenceData $codec,
        private readonly ?RegistrationIntakeEvidenceAuthorization $authorization=null,
        private readonly ?IdentityEvidenceCipher $cipher=null)
    { $this->repository=new RegistrationIntakeRepository($db,$codec); }

    /** Actual PHP multipart upload only. Never accepts a client file path or owner.
     * Explicit B2 owner decision: even byte-identical replays are rejected (409),
     * unlike the earlier proposed P03 replay-success contract. No route is changed.
     */
    public function upload(#[SensitiveParameter] array $scope, #[SensitiveParameter] array $fields,
        #[SensitiveParameter] array $files, #[SensitiveParameter] array $server): array
    {
        $this->boundary();
        $input=self::input($fields);
        $length=$server['CONTENT_LENGTH']??null;
        if (!is_string($length) || preg_match('/^[1-9][0-9]{0,9}$/D',$length)!==1)
            self::fail('INTAKE_UPLOAD_LENGTH_REQUIRED',400);
        if ((int)$length>IdentityRequestLimits::MAX_MULTIPART_BYTES || IdentityRequestLimits::exceeded($server,(string)ini_get('post_max_size')))
            self::fail('INTAKE_UPLOAD_TOO_LARGE',413);
        if (array_keys($files)!==['image'] || !is_array($files['image'])) self::fail('INTAKE_IMAGE_REQUIRED',422);
        $file=$files['image'];
        if (array_diff(array_keys($file),['name','full_path','type','tmp_name','error','size'])!==[]
            || !is_int($file['error']??null) || !is_int($file['size']??null) || !is_string($file['type']??null))
            self::fail('INTAKE_IMAGE_INVALID',422);
        $stored=null;
        try {
            $response=$this->repository->transaction(function() use($scope,$input,$file,&$stored): array {
                [$case,$revision]=$this->context($scope,$input['intake_id'],$input['revision'],'upload');
                $key=hash('sha256',$input['request_id']);
                $q=$this->db->prepare("SELECT id FROM registration_intake_operations WHERE intake_id=? AND action='upload' AND request_key_hash=UNHEX(?) FOR UPDATE");
                $q->execute([$case['id'],$key]);
                if ($q->fetchColumn()!==false) self::fail('INTAKE_UPLOAD_REPLAY',409);
                $q=$this->db->prepare('SELECT id FROM registration_intake_evidence WHERE revision_id=? AND side=? FOR UPDATE');
                $q->execute([$revision['id'],$input['side']]);
                if ($q->fetchColumn()!==false) self::fail('INTAKE_EVIDENCE_ALREADY_PRESENT',409);
                $profile=$this->codec->profile($revision['profile_id'],$revision['id_type']);
                if (!in_array($input['side'],$profile['sides'],true)) self::fail('INTAKE_SIDE_INVALID',422);
                try { $image=IdentityUploadService::inspect($file,self::MAX_IMAGE_BYTES,false); }
                catch (IdentityUploadException $error) { self::fail('INTAKE_IMAGE_INVALID',$error->httpStatus); }
                if (!hash_equals($image['mime'],$file['type'])) self::fail('INTAKE_IMAGE_MIME_MISMATCH',422);
                $this->authorization->authorizeContent($image['hash']);
                // Closed multipart fields cannot supply scores or bypass policy.
                $qualityPolicy=($this->authorization instanceof RegistrationGenuineIntakeAuthorization||$this->authorization instanceof BasicRegistrationProductionRuntime)
                    ?$this->authorization->imageQualityPolicy($revision['profile_id'])
                    :DocumentImageQuality::developmentPolicy();
                try{$quality=DocumentImageQualityProcess::assess($image['bytes'],$qualityPolicy);}
                catch(Throwable){self::fail('INTAKE_QUALITY_UNAVAILABLE',503);}
                if($quality['decision']!=='measured_checks_pass')self::fail('INTAKE_QUALITY_'.strtoupper($quality['reasons'][0]??'invalid_image'),422);
                $payload=hash('sha256',RegistrationIntakePersistenceData::json([
                    $input['revision'],$input['side'],$input['capture_source'],$image['hash'],
                ]));
                $now=(string)$this->db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
                $q=$this->db->prepare("INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at) VALUES(?,?,'upload',UNHEX(?),UNHEX(?),'running',?)");
                $q->execute([$case['id'],$input['revision'],$key,$payload,$now]);
                $operation=(int)$this->db->lastInsertId();
                try { $stored=IdentityUploadService::store($image,'id_verify',$this->cipher,
                    ['intake_id'=>$input['intake_id'],'revision'=>$input['revision'],'side'=>$input['side']]); }
                catch (IdentityUploadException $error) { self::fail('INTAKE_IMAGE_INVALID',$error->httpStatus); }
                $evidenceId=$this->repository->attachEvidence($scope,$input['intake_id'],$input['revision'],[
                    'side'=>$input['side'],'storage_reference'=>$stored->reference,'mime'=>$image['mime'],
                    'byte_count'=>strlen($image['bytes']),'content_sha256'=>$image['hash'],
                    'declared_capture_source'=>$input['capture_source'],
                ]);
                $result=['intake_id'=>$input['intake_id'],'revision'=>$input['revision'],'evidence_id'=>$evidenceId,
                    'side'=>$input['side'],'mime'=>$image['mime'],'bytes'=>strlen($image['bytes']),
                    'content_sha256'=>$image['hash'],'upload_source'=>$input['capture_source'],
                    'extraction_state'=>'not_run','state'=>$case['workflow_state'],'image_quality'=>$quality];
                $q=$this->db->prepare("UPDATE registration_intake_operations SET status='succeeded',completed_at=UTC_TIMESTAMP(6),result_code='evidence_stored',response_schema_json=? WHERE id=? AND status='running'");
                $q->execute([RegistrationIntakePersistenceData::json($result),$operation]);
                if($q->rowCount()!==1) self::fail('RECONCILIATION_REQUIRED',503);
                return $result;
            });
            $stored->retain(); // Known successful commit ONLY.
            return $response;
        } catch(Throwable $error) {
            if ($stored!==null) {
                if ($error instanceof RegistrationIntakePersistenceException && $error->reason==='RECONCILIATION_REQUIRED') {
                    $stored->retain(); // Commit/rollback uncertainty: preserve bytes and records.
                } else {
                    // A2 confirmed rollback. Delete only this exclusive operation-owned file.
                    // The operation-owned handle checks the ciphertext digest and
                    // exact path itself. A plaintext MIME resolver rejects sealed files.
                    if(!$stored->discard())self::fail('RECONCILIATION_REQUIRED',503);
                }
            }
            if ($error instanceof RegistrationIntakePersistenceException) throw $error;
            self::fail('INTAKE_EVIDENCE_UNAVAILABLE',503);
        }
    }

    /** Internal authorized read, NOT a route/download URL. Never returns storage paths.
     * Current unsealed draft only; staff/historical evidence access is not enabled.
     */
    public function read(#[SensitiveParameter] array $scope,string $intakeId,int $revision,string $evidenceId): array
    {
        $this->boundary();
        try { RegistrationIntakePersistenceData::hex($evidenceId,32); }
        catch(Throwable) { self::fail('INTAKE_NOT_FOUND',404); }
        return $this->repository->transaction(function() use($scope,$intakeId,$revision,$evidenceId): array {
            [, $r]=$this->context($scope,$intakeId,$revision,'read');
            $q=$this->db->prepare("SELECT * FROM registration_intake_evidence WHERE public_id=? AND revision_id=? AND retention_state='retained' FOR UPDATE");
            $q->execute([$evidenceId,$r['id']]);$e=$q->fetch(PDO::FETCH_ASSOC);
            if (!$e) self::fail('INTAKE_NOT_FOUND',404);
            if($this->cipher!==null){
                $bytes=IdentityUploadService::readEncrypted($e['storage_reference'],$this->cipher,
                    ['intake_id'=>$intakeId,'revision'=>$revision,'side'=>$e['side']]);
            }else{
            $resolved=IdentityUploadService::resolve($e['storage_reference'],'id_verify');
            if (!$resolved || $resolved['mime']!==$e['mime']) self::fail('INTAKE_EVIDENCE_UNAVAILABLE',503);
            $handle=@fopen($resolved['path'],'rb');
            if (!$handle) self::fail('INTAKE_EVIDENCE_UNAVAILABLE',503);
            try { $bytes=stream_get_contents($handle,self::MAX_IMAGE_BYTES+1); } finally { fclose($handle); }
            }
            if (!is_string($bytes) || strlen($bytes)!==(int)$e['byte_count'] || !hash_equals(bin2hex($e['content_sha256']),hash('sha256',$bytes)))
                self::fail('INTAKE_EVIDENCE_UNAVAILABLE',503);
            $this->authorization->authorizeContent(hash('sha256',$bytes));
            return ['mime'=>$e['mime'],'bytes'=>$bytes,'evidence_id'=>$evidenceId];
        });
    }

    private function boundary(): void
    {
        if(defined('OROCONNECT_UNIFIED_ACTIVE') && OROCONNECT_UNIFIED_ACTIVE===true && $this->cipher===null)self::fail('INTAKE_ENCRYPTION_REQUIRED',503);
        if ($this->authorization===null) self::fail('INTAKE_EVIDENCE_DISABLED',503);
        $this->authorization->assertBoundary($this->db);
        // No fallback to the legacy web-visible local upload directory.
        $configured=oroconnect_uploads_root();$root=realpath($configured);
        $backend=realpath(dirname(__DIR__));$public=realpath($_SERVER['DOCUMENT_ROOT']??'');
        if (!$root || !$backend || !$public || is_link($configured)) self::fail('INTAKE_PRIVATE_STORAGE_REQUIRED',503);
        try { oroconnect_validate_production_upload_root(str_replace('\\','/',$configured),str_replace('\\','/',$root),str_replace('\\','/',$backend),str_replace('\\','/',$public)); }
        catch(Throwable) { self::fail('INTAKE_PRIVATE_STORAGE_REQUIRED',503); }
    }
    private function context(array $scope,string $id,int $expected,string $operation): array
    {
        $case=$this->repository->owned($scope,$id);
        if ($expected<1 || (int)$case['current_revision']!==$expected) self::fail('INTAKE_STALE_REVISION',409);
        $q=$this->db->prepare('SELECT *, draft_expires_at>UTC_TIMESTAMP(6) AS usable FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE');
        $q->execute([$case['id'],$expected]);$r=$q->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['sealed_at']!==null || !in_array($case['workflow_state'],['draft','needs_input'],true)) self::fail('INTAKE_REVISION_IMMUTABLE',409);
        if (!(bool)$r['usable']) self::fail('INTAKE_DRAFT_EXPIRED',410);
        if (!in_array($r['id_type'],RegistrationIntakeFieldPolicy::ID_TYPES,true)) self::fail('INTAKE_ID_TYPE_INVALID',422);
        // Postal has no approved side/layout definition. No assumed front/back.
        $localDemo=defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true
            &&(UnifiedDevelopment::configuration()['localhost_demo']??null)===true;
        if ($r['id_type']==='postal_id'&&!$localDemo&&$this->codec->version('parser_version')===RegistrationIntakeOcrParser::VERSION) self::fail('INTAKE_PROFILE_NOT_READY',503);
        $this->codec->profile($r['profile_id'],$r['id_type']);
        $this->authorization->authorize($this->db,$scope,$case,$r,$operation);
        return [$case,$r];
    }
    private static function input(array $fields): array
    {
        if (array_diff(array_keys($fields),['intake_id','revision','request_id','side','capture_source'])!==[])
            self::fail('INTAKE_UPLOAD_FIELDS_INVALID',422);
        foreach(['intake_id','request_id'] as $k) if(!is_string($fields[$k]??null) || preg_match('/^[a-f0-9]{32}$/D',$fields[$k])!==1) self::fail('INTAKE_UPLOAD_FIELDS_INVALID',422);
        $source=array_key_exists('capture_source',$fields)?$fields['capture_source']:'unverified';
        if (!is_string($fields['revision']??null) || preg_match('/^(?:[1-9]|10)$/D',$fields['revision'])!==1
            || !in_array($fields['side']??null,['front','back'],true)
            || (array_key_exists('capture_source',$fields) && !in_array($source,['camera','gallery'],true))) self::fail('INTAKE_UPLOAD_FIELDS_INVALID',422);
        $fields['revision']=(int)$fields['revision'];$fields['capture_source']=$source;
        return $fields;
    }
    private static function fail(string $reason,int $status): never
    { throw new RegistrationIntakePersistenceException($reason,$status); }
}

<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeEvidenceService.php';
require_once __DIR__.'/RegistrationIntakeOcrAuthorization.php';
require_once __DIR__.'/RegistrationIntakeOcrEngine.php';
require_once __DIR__.'/RegistrationIntakeOcrParser.php';
require_once __DIR__.'/RegistrationApprovedDocumentParser.php';

/** Default disabled, no route. Reserve -> unlock -> private OCR -> reauthorize.
 * Uses the original A2 operation ledger and immutable extraction persistence.
 */
final class RegistrationIntakeOcr
{
    private readonly RegistrationIntakeRepository $repository;
    public function __construct(private readonly PDO $db,private readonly RegistrationIntakePersistenceData $codec,
        private readonly ?RegistrationIntakeOcrAuthorization $authorization=null,
        private readonly ?RegistrationIntakeOcrEngine $engine=null,
        private readonly ?IdentityEvidenceCipher $cipher=null,
        private readonly ?RegistrationApprovedDocumentParser $parser=null)
    { $this->repository=new RegistrationIntakeRepository($db,$codec); }

    public function extract(#[SensitiveParameter] array $scope,#[SensitiveParameter] stdClass $request): array
    {
        if($this->authorization===null || $this->engine===null)self::fail('INTAKE_OCR_DISABLED',503);
        $this->authorization->assertBoundary($this->db);
        if(!RegistrationIntakeFieldPolicy::validate($request,'ocr')['valid'])self::fail('INTAKE_OCR_REQUEST_INVALID',422);
        if($this->codec->version('parser_version')!==($this->parser?RegistrationApprovedDocumentParser::VERSION:RegistrationIntakeOcrParser::VERSION))self::fail('INTAKE_OCR_POLICY_UNAVAILABLE',503);
        $start=microtime(true);$reservation=null;$snapshot=null;$digest=null;$snapshotDigest=null;
        $reserved=$this->repository->transaction(function() use($scope,$request):array {
            [$case,$revision,$evidence]=$this->context($scope,$request);
            $operation=$this->repository->reserveExtraction($scope,$request->intake_id,$request->revision,$request->evidence_id,$request->request_id);
            return [$operation,$case,$revision,$evidence];
        });
        [$reservation,,$revision,$evidence]=$reserved;
        try {
            // B2 repeats ownership/current/consent/hash checks in a SHORT read tx.
            $reader=new RegistrationIntakeEvidenceService($this->db,$this->codec,$this->authorization,$this->cipher);
            $image=$reader->read($scope,$request->intake_id,$request->revision,$request->evidence_id);
            $digest=hash('sha256',$image['bytes']);
            if(!hash_equals(bin2hex($evidence['content_sha256']),$digest))self::fail('INTAKE_OCR_EVIDENCE_CHANGED',409);
            if($reservation['replayed']) {
                return $this->repository->transaction(function() use($scope,$request):array {
                    [$case,,$row]=$this->context($scope,$request);
                    return $this->response($case,$request,$row);
                });
            }
            $directory=$this->scratch();
            $snapshotBytes=$image['bytes'];if($this->parser){require_once __DIR__.'/RegistrationDocumentImage.php';$snapshotBytes=RegistrationDocumentImage::upright($snapshotBytes);}
            $snapshotDigest=hash('sha256',$snapshotBytes);
            $snapshot=$directory.DIRECTORY_SEPARATOR.bin2hex(random_bytes(32)).($this->parser||$image['mime']==='image/png'?'.png':'.jpg');
            $file=@fopen($snapshot,'x+b');
            if(!$file)self::fail('INTAKE_OCR_SCRATCH_UNAVAILABLE',503);
            try {
                if(PHP_OS_FAMILY!=='Windows' && !chmod($snapshot,0600))self::fail('INTAKE_OCR_SCRATCH_UNAVAILABLE',503);
                $offset=0;while($offset<strlen($snapshotBytes)) {
                    $n=fwrite($file,substr($snapshotBytes,$offset));if(!$n)self::fail('INTAKE_OCR_SCRATCH_UNAVAILABLE',503);$offset+=$n;
                }
                if(!fflush($file))self::fail('INTAKE_OCR_SCRATCH_UNAVAILABLE',503);
            } finally { fclose($file); }
            if($this->db->inTransaction())throw new LogicException('OCR_TRANSACTION_MUST_BE_RELEASED');
            $deadline=$start+25.0;
            $sidePolicy=$this->parser?->profile($revision['profile_id'],$revision['id_type'],$evidence['side']);
            if(isset($sidePolicy['text_orientation'])){
                if(!$this->engine instanceof RegistrationOrientationAwareOcrEngine)self::fail('INTAKE_TEXT_ORIENTATION_UNAVAILABLE',503);
                $orientation=$this->engine->orientation($snapshot,$deadline,$sidePolicy['text_orientation']);
                if(($orientation['status']??null)!=='accepted')self::fail(($orientation['status']??null)==='retake_required'?'INTAKE_TEXT_ROTATION_RETAKE':'INTAKE_TEXT_ORIENTATION_UNRESOLVED',422);
            }
            $raw=$this->engine->extract($snapshot,$deadline);
            if(microtime(true)>=$deadline)throw new OCRRuntimeException('timeout');
            $result=$this->parser?$this->parser->parse($raw,$revision['profile_id'],$revision['id_type'],$request->evidence_id,$evidence['side']):RegistrationIntakeOcrParser::parse($raw,$revision['profile_id'],$revision['id_type'],$request->evidence_id,$evidence['side']);
            $result['processing_ms']=(int)ceil((microtime(true)-$start)*1000);
            if($result['processing_ms']>25000)throw new OCRRuntimeException('timeout');
            $this->authorization->preserveSyntheticText((string)$reservation['operation_id'],$digest,$raw);
            unset($raw);
            return $this->repository->transaction(function() use($scope,$request,$reservation,$result,$digest):array {
                [$case,,$current]=$this->context($scope,$request); // Consent/owner/state checked again.
                if(!hash_equals(bin2hex($current['content_sha256']),$digest))self::fail('INTAKE_OCR_EVIDENCE_CHANGED',409);
                $this->checkStoredImage($current,$digest,$request->intake_id,$request->revision);
                $this->repository->recordExtraction($scope,$request->intake_id,$request->revision,$request->evidence_id,
                    $reservation['operation_id'],$reservation['reservation_token'],$result);
                $state=$result['outcome']==='review_required'?'needs_input':'draft';
                $q=$this->db->prepare('UPDATE registration_intakes SET workflow_state=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?');
                $q->execute([$state,$case['id']]);
                [$case,,$saved]=$this->context($scope,$request);
                return $this->response($case,$request,$saved);
            });
        } catch(Throwable $error) {
            if($error instanceof RegistrationIntakePersistenceException && $error->reason==='RECONCILIATION_REQUIRED')throw $error;
            $code=$error instanceof OCRRuntimeException
                ?match($error->category){'timeout'=>'INTAKE_OCR_TIMEOUT','output_limit'=>'INTAKE_OCR_OUTPUT_INVALID',default=>'INTAKE_OCR_ENGINE_UNAVAILABLE'}
                :($error instanceof RegistrationIntakePersistenceException?$error->reason:'INTAKE_OCR_UNAVAILABLE');
            if(!$reservation['replayed'])$this->failed($reservation,$code);
            if($error instanceof RegistrationIntakePersistenceException)throw $error;
            self::fail($code,503);
        } finally {
            if($snapshot!==null && file_exists($snapshot)) {
                // Only this exclusive snapshot, never original evidence/archive.
                if(is_link($snapshot) || !hash_equals((string)$snapshotDigest,(string)hash_file('sha256',$snapshot)) || !@unlink($snapshot))
                    self::fail('INTAKE_OCR_SCRATCH_RECONCILIATION_REQUIRED',503);
            }
        }
    }
    private function context(array $scope,stdClass $request): array
    {
        $case=$this->repository->owned($scope,$request->intake_id);
        if((int)$case['current_revision']!==$request->revision)self::fail('INTAKE_STALE_REVISION',409);
        $q=$this->db->prepare('SELECT *,draft_expires_at>UTC_TIMESTAMP(6) AS usable FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE');
        $q->execute([$case['id'],$request->revision]);$revision=$q->fetch(PDO::FETCH_ASSOC);
        if(!$revision || $revision['sealed_at']!==null || !in_array($case['workflow_state'],['draft','needs_input'],true))self::fail('INTAKE_REVISION_IMMUTABLE',409);
        if(!$revision['usable'])self::fail('INTAKE_DRAFT_EXPIRED',410);
        $q=$this->db->prepare("SELECT * FROM registration_intake_evidence WHERE public_id=? AND revision_id=? AND retention_state='retained' FOR UPDATE");
        $q->execute([$request->evidence_id,$revision['id']]);$e=$q->fetch(PDO::FETCH_ASSOC);
        if(!$e)self::fail('INTAKE_NOT_FOUND',404);
        $this->codec->profile($revision['profile_id'],$revision['id_type']);
        if($this->parser)$this->parser->profile($revision['profile_id'],$revision['id_type'],$e['side']);
        else{RegistrationIntakeOcrParser::profile($revision['profile_id'],$revision['id_type'],$e['side']);
        $localDemo=defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true&&(UnifiedDevelopment::configuration()['localhost_demo']??null)===true;
        if($revision['id_type']==='postal_id'&&!$localDemo)self::fail('INTAKE_OCR_PROFILE_NOT_READY',503);}
        $this->authorization->authorize($this->db,$scope,$case,$revision,'ocr');
        return [$case,$revision,$e];
    }
    private function scratch(): string
    {
        $configured=$this->authorization->scratchDirectory();$root=realpath($configured);
        if(!$root || is_link($configured))self::fail('INTAKE_OCR_SCRATCH_UNAVAILABLE',503);
        try { oroconnect_validate_production_upload_root(str_replace('\\','/',$configured),str_replace('\\','/',$root),str_replace('\\','/',(string)realpath(dirname(__DIR__))),str_replace('\\','/',(string)realpath($_SERVER['DOCUMENT_ROOT']??''))); }
        catch(Throwable) { self::fail('INTAKE_OCR_SCRATCH_UNAVAILABLE',503); }
        return $root;
    }
    private function checkStoredImage(array $evidence,string $digest,string $intake,int $revision): void
    {
        try{$bytes=IdentityUploadService::verifiedEvidence($evidence,['intake_id'=>$intake,'revision'=>$revision,'side'=>$evidence['side']],$this->cipher);}
        catch(Throwable){self::fail('INTAKE_OCR_EVIDENCE_CHANGED',409);}
        if(!hash_equals($digest,hash('sha256',$bytes)))self::fail('INTAKE_OCR_EVIDENCE_CHANGED',409);
        $this->authorization->authorizeContent($digest);
    }
    private function failed(array $reservation,string $code): void
    {
        $this->repository->transaction(function()use($reservation,$code):void {
            $q=$this->db->prepare("SELECT *,lease_expires_at>UTC_TIMESTAMP(6) AS usable FROM registration_intake_operations WHERE id=? AND action='ocr' AND reservation_token_hash=UNHEX(?) FOR UPDATE");
            $q->execute([$reservation['operation_id'],hash('sha256',$reservation['reservation_token'])]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row || $row['status']!=='running')self::fail('RECONCILIATION_REQUIRED',503);
            $status=$row['usable']?'failed':'uncertain';
            $q=$this->db->prepare('UPDATE registration_intake_operations SET status=?,completed_at=UTC_TIMESTAMP(6),result_code=? WHERE id=?');
            $q->execute([$status,$code,$row['id']]);
        });
    }
    private function response(array $case,stdClass $request,array $e): array
    {
        if($e['processed_at']===null || $e['extraction_id']===null)self::fail('INTAKE_OCR_RESULT_UNAVAILABLE',503);
        $fields=json_decode($e['observed_fields_json'],true,16,JSON_THROW_ON_ERROR);
        if(!is_array($fields) || array_keys($fields)!==RegistrationIntakeOcrParser::FIELDS || $e['parser_version']!==$this->codec->version('parser_version'))
            self::fail('INTAKE_OCR_RESULT_UNAVAILABLE',503);
        return ['intake_id'=>$request->intake_id,'revision'=>$request->revision,'extraction_id'=>$e['extraction_id'],'evidence_id'=>$e['public_id'],
            'side'=>$e['side'],'outcome'=>$e['extraction_outcome'],'recognized_type'=>$e['recognized_type'],'authenticity_verified'=>false,
            'fields'=>$fields,
            'completeness'=>['label'=>$e['completeness_label'],'method'=>'field_completeness_v1','calibrated'=>false,'engine_confidence'=>null],
            'issues'=>json_decode($e['issues_json'],true,16,JSON_THROW_ON_ERROR),'parser_version'=>$e['parser_version'],
            'processing_time_ms'=>(int)$e['processing_ms'],'state'=>$case['workflow_state']];
    }
    private static function fail(string $code,int $status): never { throw new RegistrationIntakePersistenceException($code,$status); }
}

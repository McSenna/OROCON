<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeReviewAuthorization.php';
require_once __DIR__.'/RegistrationIntakeReviewPolicy.php';
require_once __DIR__.'/RegistrationIntakeAutofill.php';
require_once __DIR__.'/IdentityUploadService.php';

/** D preparation only. Uses A2 operations as immutable review snapshots, not a
 * second draft/application table. Never calls sealSnapshot, OTP or account creation.
 */
final class RegistrationIntakeReviewService
{
    private readonly RegistrationIntakeRepository $repository;
    public function __construct(private readonly PDO $db,private readonly RegistrationIntakePersistenceData $codec,
        private readonly ?RegistrationIntakeReviewAuthorization $authorization=null)
    {$this->repository=new RegistrationIntakeRepository($db,$codec);}
    public function view(#[SensitiveParameter] array $scope,string $id,int $revision):array
    {
        $notices=$this->boundary();
        return $this->repository->transaction(function()use($scope,$id,$revision,$notices):array{
            [$case,,$result]=$this->context($scope,$id,$revision);
            $latest=$this->latest((int)$case['id'],$revision);
            return ['autofill'=>RegistrationIntakeAutofill::prepare($result),'notices'=>$notices,
                'previous_review_id'=>$latest['body']['review_id']??null,'reviewed_details'=>$latest['body']['details']??null,
                'submission_enabled'=>false];
        });
    }
    /** Internal decoded DTO only; not a new public route/P06 or submission proof.
     * Password/confirmPassword/OTP/provenance/status/notice bodies are forbidden.
     */
    public function save(#[SensitiveParameter] array $scope,#[SensitiveParameter] stdClass $request):array
    {
        $this->boundary();
        $keys=['intake_id','revision','request_id','evidence_id','extraction_id','result_sha256','previous_review_id','details','corrections','information_confirmed','submission_consent'];
        if(array_diff(array_keys(get_object_vars($request)),$keys)!==[])self::fail('INTAKE_REVIEW_REQUEST_INVALID',422);
        try{
            foreach(['intake_id','request_id','evidence_id','extraction_id'] as $k)RegistrationIntakePersistenceData::hex($request->$k??null,32);
            RegistrationIntakePersistenceData::hex($request->result_sha256??null,64);
            if(!property_exists($request,'previous_review_id'))throw new InvalidArgumentException();
            if($request->previous_review_id!==null)RegistrationIntakePersistenceData::hex($request->previous_review_id,32);
        }catch(Throwable){self::fail('INTAKE_REVIEW_REQUEST_INVALID',422);}
        if(!is_int($request->revision??null) || $request->revision<1 || $request->revision>10 || ($request->information_confirmed??null)!==true)
            self::fail('INTAKE_REVIEW_CONFIRMATION_REQUIRED',422);
        return $this->repository->transaction(function()use($scope,$request):array{
            [$case,$revision,$result]=$this->context($scope,$request->intake_id,$request->revision);
            $autofill=RegistrationIntakeAutofill::prepare($result);
            if($request->evidence_id!==$result['evidence_id'] || $request->extraction_id!==$result['extraction_id']
                || !hash_equals($autofill['result_sha256'],$request->result_sha256))self::fail('INTAKE_REVIEW_SOURCE_STALE',409);
            $shape=RegistrationIntakeJson::validateShape((object)['submission_consent'=>$request->submission_consent??null],'submit');
            if(!$shape['valid'])self::fail('INTAKE_NOTICE_MISMATCH',422);
            try{$this->codec->checkNotice($request->submission_consent??null,'registration_submission');}
            catch(Throwable){self::fail('INTAKE_NOTICE_MISMATCH',422);}
            $validated=RegistrationIntakeReviewPolicy::validate($request->details??null,$request->corrections??null,$result['fields'],$revision['id_type']);
            if(!$validated['valid'])throw new RegistrationIntakeReviewValidationException($validated['errors']);
            $key=hash('sha256',$request->request_id);
            $q=$this->db->prepare("SELECT id FROM registration_intake_operations WHERE intake_id=? AND action='review' AND request_key_hash=UNHEX(?) FOR UPDATE");
            $q->execute([$case['id'],$key]);if($q->fetchColumn()!==false)self::fail('INTAKE_REVIEW_ALREADY_RECORDED',409);
            $latest=$this->latest((int)$case['id'],$request->revision);
            if(($latest['body']['review_id']??null)!==$request->previous_review_id)self::fail('INTAKE_REVIEW_HISTORY_STALE',409);
            $secret=$this->authorization->operationKey();if(strlen($secret)<32)self::fail('INTAKE_REVIEW_POLICY_UNAVAILABLE',503);
            // NO password/OTP or unkeyed global identity fingerprint.
            $payload=hash_hmac('sha256',RegistrationIntakePersistenceData::json([$request->result_sha256,
                $validated['details'],$validated['corrections'],$request->submission_consent->notice_version,$request->submission_consent->notice_sha256]),$secret);
            if($latest && hash_equals(bin2hex($latest['row']['payload_hash']),$payload))self::fail('INTAKE_REVIEW_ACK_DUPLICATE',409);
            $now=(string)$this->db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
            $prior=$latest['body']['details']??(array)$autofill['suggested_values'];
            $body=['review_id'=>bin2hex(random_bytes(16)),'previous_review_id'=>$request->previous_review_id,
                'intake_id'=>$request->intake_id,'revision'=>$request->revision,'source_result_sha256'=>$request->result_sha256,
                'details'=>$validated['details'],'corrections'=>$validated['corrections'],
                'changes'=>RegistrationIntakeReviewPolicy::changes($prior,$validated['details'],$result['fields']),
                'original_observations'=>$result['fields'],'review_reason_codes'=>$validated['review_reason_codes'],
                'information_confirmed_at'=>str_replace(' ','T',$now).'Z',
                'submission_acknowledgment'=>json_decode($this->codec->receipt('registration_submission',$request->revision,$now),true,16,JSON_THROW_ON_ERROR),
                'upload_consent_reference'=>json_decode($revision['upload_consent_json'],true,16,JSON_THROW_ON_ERROR),
                'review_only'=>true,'submission_recorded'=>false,'automatic_activation'=>false];
            $q=$this->db->prepare("INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) VALUES(?,?,'review',UNHEX(?),UNHEX(?),'succeeded',?,?,'review_prepared_not_submitted',?)");
            $q->execute([$case['id'],$request->revision,$key,$payload,$now,$now,RegistrationIntakePersistenceData::json($body)]);
            return ['review_id'=>$body['review_id'],'revision'=>$request->revision,'review_recorded'=>true,
                'submission_recorded'=>false,'automatic_activation'=>false,'code'=>'INTAKE_REVIEW_RECORDED_NOT_SUBMITTED'];
        });
    }
    private function boundary():array
    {
        if($this->authorization===null)self::fail('INTAKE_REVIEW_DISABLED',503);
        $this->authorization->assertBoundary($this->db);$notices=$this->authorization->notices();
        if(array_keys($notices)!==['upload_ocr','registration_submission'])self::fail('INTAKE_REVIEW_POLICY_UNAVAILABLE',503);
        foreach($notices as $purpose=>$notice) {
            if(!is_array($notice) || array_keys($notice)!==['version','sha256','body'] || !is_string($notice['version'])
                || !is_string($notice['sha256']) || preg_match('/^[a-f0-9]{64}$/D',$notice['sha256'])!==1
                || !is_string($notice['body']) || trim($notice['body'])==='' || !mb_check_encoding($notice['body'],'UTF-8') || strlen($notice['body'])>10000
                || !hash_equals(hash('sha256',$notice['body']),$notice['sha256']))self::fail('INTAKE_REVIEW_POLICY_UNAVAILABLE',503);
            try{$this->codec->checkNotice((object)['notice_version'=>$notice['version'],'notice_sha256'=>$notice['sha256'],'accepted'=>true],$purpose);}
            catch(Throwable){self::fail('INTAKE_REVIEW_POLICY_UNAVAILABLE',503);}
        }
        return $notices;
    }
    private function context(array $scope,string $id,int $expected):array
    {
        $case=$this->repository->owned($scope,$id);
        if((int)$case['current_revision']!==$expected)self::fail('INTAKE_STALE_REVISION',409);
        if($case['user_id']!==null || !in_array($case['workflow_state'],['draft','needs_input'],true))self::fail('INTAKE_REVIEW_NOT_DRAFT',409);
        $q=$this->db->prepare('SELECT *,draft_expires_at>UTC_TIMESTAMP(6) AS usable FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE');
        $q->execute([$case['id'],$expected]);$revision=$q->fetch(PDO::FETCH_ASSOC);
        if(!$revision || $revision['sealed_at']!==null)self::fail('INTAKE_REVIEW_NOT_DRAFT',409);
        if(!$revision['usable'])self::fail('INTAKE_DRAFT_EXPIRED',410);
        if($revision['id_type']==='postal_id')self::fail('INTAKE_REVIEW_PROFILE_NOT_READY',503);
        $profile=$this->codec->profile($revision['profile_id'],$revision['id_type']);$this->authorization->authorize($this->db,$scope,$case,$revision,'review');
        $q=$this->db->prepare("SELECT * FROM registration_intake_evidence WHERE revision_id=? AND retention_state='retained' ORDER BY id FOR UPDATE");$q->execute([$revision['id']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1)self::fail('INTAKE_REVIEW_OCR_REQUIRED',409);$e=$rows[0];
        if($profile['sides']!==['front'] || $e['side']!=='front' || $e['processed_at']===null || $e['parser_version']!==RegistrationIntakeOcrParser::VERSION || $e['recognized_type']!==$revision['id_type'])self::fail('INTAKE_REVIEW_OCR_REQUIRED',409);
        $file=IdentityUploadService::resolve($e['storage_reference'],'id_verify');
        if(!$file || $file['mime']!==$e['mime'] || filesize($file['path'])!==(int)$e['byte_count'] || !hash_equals(bin2hex($e['content_sha256']),(string)hash_file('sha256',$file['path'])))self::fail('INTAKE_REVIEW_SOURCE_STALE',409);
        $this->authorization->authorizeContent(bin2hex($e['content_sha256']));
        $fields=json_decode($e['observed_fields_json'],true,16,JSON_THROW_ON_ERROR);
        if(array_keys($fields)!==RegistrationIntakeOcrParser::FIELDS)self::fail('INTAKE_REVIEW_OCR_REQUIRED',409);
        $result=['intake_id'=>$id,'revision'=>$expected,'extraction_id'=>$e['extraction_id'],'evidence_id'=>$e['public_id'],'side'=>$e['side'],
            'outcome'=>$e['extraction_outcome'],'recognized_type'=>$e['recognized_type'],'authenticity_verified'=>false,'fields'=>$fields,
            'completeness'=>['label'=>$e['completeness_label'],'method'=>'field_completeness_v1','calibrated'=>false,'engine_confidence'=>null],
            'issues'=>json_decode($e['issues_json'],true,16,JSON_THROW_ON_ERROR),'parser_version'=>$e['parser_version'],
            'processing_time_ms'=>(int)$e['processing_ms'],'state'=>$case['workflow_state']];
        return [$case,$revision,$result];
    }
    private function latest(int $case,int $revision):?array
    {
        $q=$this->db->prepare("SELECT * FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='review' AND status='succeeded' ORDER BY id DESC LIMIT 1 FOR UPDATE");$q->execute([$case,$revision]);$row=$q->fetch(PDO::FETCH_ASSOC);
        return $row?['row'=>$row,'body'=>json_decode($row['response_schema_json'],true,16,JSON_THROW_ON_ERROR)]:null;
    }
    private static function fail(string $code,int $status):never{throw new RegistrationIntakePersistenceException($code,$status);}
}
final class RegistrationIntakeReviewValidationException extends RuntimeException
{
    public function __construct(public readonly array $errors){parent::__construct('INTAKE_REVIEW_VALIDATION_FAILED');}
}

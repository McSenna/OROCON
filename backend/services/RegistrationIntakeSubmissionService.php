<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeSubmissionAuthorization.php';
require_once __DIR__.'/RegistrationIntakeReviewService.php';
require_once __DIR__.'/RegistrationEmailOtpService.php';
require_once __DIR__.'/RegistrationSubmissionService.php';
require_once __DIR__.'/RegistrationMasterlistLock.php';
require_once __DIR__.'/VerificationService.php';

/** Unwired E orchestration over existing OTP/A2/legacy snapshot primitives.
 * No HTTP/session creation, production adapter, biometric claims or activation.
 */
final class RegistrationIntakeSubmissionService
{
    private readonly RegistrationIntakeRepository $repo;
    private readonly RegistrationIntakeReviewService $review;
    public function __construct(private readonly PDO $db,private readonly RegistrationIntakePersistenceData $codec,
        private readonly ?RegistrationIntakeSubmissionAuthorization $authorization=null)
    {$this->repo=new RegistrationIntakeRepository($db,$codec);$this->review=new RegistrationIntakeReviewService($db,$codec,$authorization);}

    /** P05 consolidated digest, distinct from Group C display digest. Internal read. */
    public function prepare(#[SensitiveParameter] array $scope,string $id,int $revision):array
    {
        $this->boundary();$view=$this->review->view($scope,$id,$revision);
        return $this->repo->transaction(function()use($scope,$id,$revision,$view):array{
            [$case,$rev,$confirmed]=$this->confirmed($scope,$id,$revision,$view);
            return ['intake_id'=>$id,'revision'=>$revision,'review_id'=>$confirmed['review_id'],
                'extraction_result_sha256'=>$this->extractionDigest((int)$rev['id']),
                'registration_status'=>'pending','automatic_activation'=>false];
        });
    }

    /** Internal arguments from a future strict transport; no request body/mail provider. */
    public function requestOtp(#[SensitiveParameter] array $scope,string $id,int $revision,string $requestId,
        #[SensitiveParameter] array $resendBinding=[]):array
    {
        $this->boundary();RegistrationIntakePersistenceData::hex($requestId,32);
        $view=$this->review->view($scope,$id,$revision);
        $email=$view['reviewed_details']['email']??null;
        if(!is_string($email))self::fail('INTAKE_CONFIRMATION_REQUIRED',409);
        $limit=RegistrationRateLimiter::check($this->db,$email,$this->authorization->rateKey(),'otp');
        if(!$limit['ok'])return ['ok'=>false,'status'=>$limit['status'],'code'=>'INTAKE_OTP_THROTTLED','retry_after'=>$limit['retry_after']];
        $mutex=RegistrationEmailOtpService::acquireIssueLock($this->db,$email);
        if($mutex===null)self::fail('INTAKE_OTP_UNAVAILABLE',503);
        try{return $this->repo->transaction(function()use($scope,$id,$revision,$requestId,$view,$email,$resendBinding):array{
            [$case,,$confirmed]=$this->confirmed($scope,$id,$revision,$view);
            if($this->operation((int)$case['id'],'email_otp',hash('sha256',$requestId)))self::fail('INTAKE_OTP_ISSUE_REPLAY',409);
            if($resendBinding!==[])$this->challenge($case,$confirmed,$resendBinding);
            $result=RegistrationEmailOtpService::requestOtp($this->db,$email,
                fn(#[SensitiveParameter] $to,#[SensitiveParameter] $code)=>$this->authorization->deliverSyntheticOtp($to,$code),$resendBinding);
            // Counters/failure retirement MUST commit, never throw a returned OTP failure.
            $safe=['review_id'=>$confirmed['review_id'],'challenge_id'=>$result['registration_challenge_id']??null];
            $this->record((int)$case['id'],$revision,'email_otp',$requestId,$this->challengePayload($confirmed),$result['ok']?'succeeded':'failed','otp_issue_'.($result['ok']?'recorded':'denied'),$safe);
            return $result;
        });}finally{RegistrationEmailOtpService::releaseIssueLock($this->db,$mutex);}
    }

    public function verifyOtp(#[SensitiveParameter] array $scope,string $id,int $revision,string $requestId,
        #[SensitiveParameter] array $binding,#[SensitiveParameter] string $code):array
    {
        $this->boundary();RegistrationIntakePersistenceData::hex($requestId,32);
        $view=$this->review->view($scope,$id,$revision);
        return $this->repo->transaction(function()use($scope,$id,$revision,$requestId,$binding,$code,$view):array{
            [$case,,$confirmed]=$this->confirmed($scope,$id,$revision,$view);
            if($this->operation((int)$case['id'],'otp_verify',hash('sha256',$requestId)))self::fail('INTAKE_OTP_VERIFY_REPLAY',409);
            $this->challenge($case,$confirmed,$binding);
            $q=$this->db->prepare('SELECT verified_at FROM registration_email_otps WHERE id=? FOR UPDATE');$q->execute([$binding['registration_challenge_id']]);
            if($q->fetchColumn()!==null)self::fail('INTAKE_OTP_ALREADY_VERIFIED',409);
            $result=RegistrationEmailOtpService::verifyOtp($this->db,$confirmed['details']['email'],$code,$binding);
            $this->record((int)$case['id'],$revision,'otp_verify',$requestId,$this->challengePayload($confirmed),$result['ok']?'succeeded':'failed',
                $result['ok']?'otp_verified':'otp_denied',['challenge_id'=>$binding['registration_challenge_id'],'verified'=>$result['ok']]);
            return $result;
        });
    }

    /** Strict existing P06 decoder; raw body is never logged or fingerprinted. */
    public function submit(#[SensitiveParameter] array $scope,#[SensitiveParameter] string $json):array
    {
        $this->boundary();$decoded=RegistrationIntakeJson::decode($json,'submit');
        if(!$decoded['valid'])throw new RegistrationIntakeReviewValidationException($decoded['errors']);
        $r=$decoded['data'];$checked=RegistrationIntakeFieldPolicy::validate($r,'submit');
        if(!$checked['valid'])throw new RegistrationIntakeReviewValidationException($checked['errors']);
        $payload=$this->submissionPayload($r,$checked['data']['details']);
        // Submitted replay requires current authenticated applicant ownership.
        // A retired anonymous capability is never retained as a read/replay grant.
        $replay=$this->repo->transaction(function()use($scope,$r,$payload):?array{
            $case=$this->repo->owned($scope,$r->intake_id);
            if($case['user_id']===null)return null;
            $this->authorization->authorize($this->db,$scope,$case,[],'submitted_replay');
            $q=$this->db->prepare('SELECT role,verification_status FROM users WHERE id=? FOR UPDATE');$q->execute([$case['user_id']]);$account=$q->fetch(PDO::FETCH_ASSOC);
            if(!$account || $account['role']!=='resident' || $account['verification_status']!=='pending'
                || !in_array($case['workflow_state'],['awaiting_biometrics','admin_review'],true))self::fail('INTAKE_SUBMITTED_STATE_CHANGED',409);
            $op=$this->operation((int)$case['id'],'submit',hash('sha256',$r->request_id));
            if(!$op || (int)$op['revision']!==$r->revision)self::fail('INTAKE_ALREADY_SUBMITTED',409);
            if(!hash_equals(bin2hex($op['payload_hash']),$payload))self::fail('INTAKE_IDEMPOTENCY_CONFLICT',409);
            $value=json_decode($op['response_schema_json'],true,16,JSON_THROW_ON_ERROR);$value['replayed']=true;return $value;
        });
        if($replay!==null)return $replay;
        $view=$this->review->view($scope,$r->intake_id,$r->revision);
        $details=$checked['data']['details'];
        try{$this->codec->checkNotice($r->submission_consent,'registration_submission');}catch(InvalidArgumentException){self::fail('INTAKE_NOTICE_MISMATCH',422);}
        $limit=RegistrationRateLimiter::check($this->db,$details['email'],$this->authorization->rateKey(),'submit');
        if(!$limit['ok'])self::fail('INTAKE_SUBMISSION_THROTTLED',$limit['status']);
        $hash=password_hash($r->password,PASSWORD_BCRYPT,['cost'=>12]); // A1 enforces72-byte ceiling; admitted, outside locks.
        $database=$this->db->query('SELECT DATABASE()')->fetchColumn();
        $locks=RegistrationMasterlistLock::acquire($this->db,$database,$details);
        try{return $this->repo->transaction(function()use($scope,$r,$view,$details,$hash,$payload):array{
            [$case,$rev,$confirmed]=$this->confirmed($scope,$r->intake_id,$r->revision,$view);
            $valid=RegistrationIntakeReviewPolicy::validate($r->details,$r->corrections,$view['autofill']['observations'],$rev['id_type']);
            if(!$valid['valid'])throw new RegistrationIntakeReviewValidationException($valid['errors']);
            if($valid['details']!==$confirmed['details'] || RegistrationIntakePersistenceData::json($valid['corrections'])!==RegistrationIntakePersistenceData::json((object)$confirmed['corrections']))self::fail('INTAKE_CONFIRMATION_STALE',409);
            if(!hash_equals($this->extractionDigest((int)$rev['id']),$r->extraction_result_sha256))self::fail('INTAKE_EXTRACTION_STALE',409);
            if($this->operation((int)$case['id'],'submit',hash('sha256',$r->request_id)))self::fail('INTAKE_SUBMISSION_CONFLICT',409);
            $binding=['registration_challenge_id'=>$r->registration_challenge_id,'registration_attempt_id'=>$r->registration_attempt_id];
            $this->challenge($case,$confirmed,$binding);
            try{RegistrationEmailOtpService::consumeVerified($this->db,$details['email'],$binding);}catch(RuntimeException $e){if($e instanceof PDOException)throw $e;self::fail('INTAKE_EMAIL_PROOF_REQUIRED',422);}
            $q=$this->db->prepare('SELECT id FROM users WHERE email=? FOR UPDATE');$q->execute([$details['email']]);
            if($q->fetchColumn()!==false)self::fail('INTAKE_ACCOUNT_CONFLICT',409);
            $match=ResidentMatchingService::classifyForRegistration($this->db,$details);
            $names=array_filter(array_map(fn($k)=>$details[$k]??null,['first_name','middle_name','last_name','suffix']),fn($v)=>$v!==null && $v!=='');$name=implode(' ',$names);
            $q=$this->db->prepare("INSERT INTO users(name,email,phone_number,password,role,verification_status) VALUES(?,?,?,?,'resident','pending')");$q->execute([$name,$details['email'],$details['phone_number'],$hash]);$user=(int)$this->db->lastInsertId();
            if($match['classification']===ResidentMatchingService::NO_MATCH){
                $keys=['first_name','middle_name','last_name','suffix','birthdate','place_of_birth','gender','house_no','address','purok'];
                $q=$this->db->prepare("INSERT INTO residents(user_id,".implode(',',$keys).",contact_number,record_source,verification_status) VALUES(".implode(',',array_fill(0,12,'?')).",'online_registration','pending')");
                $q->execute([$user,...array_map(fn($k)=>$details[$k]??null,$keys),$details['phone_number']]);
            }
            $q=$this->db->prepare('SELECT storage_reference FROM registration_intake_evidence WHERE revision_id=? ORDER BY side');$q->execute([$rev['id']]);$reference=$q->fetchColumn();
            $q=$this->db->prepare("INSERT INTO face_verification_logs(user_id,government_id_type,government_id_path,selfie_path,liveness_passed,face_detected,match_confidence,verification_status,masterlist_match_status,risk_level) VALUES(?,?,?,NULL,0,0,0,'pending',?,'medium_risk')");
            $q->execute([$user,$rev['id_type'],$reference,$match['classification']]);$log=(int)$this->db->lastInsertId();
            RegistrationSubmissionService::create($this->db,$user,$log,['submitted_name'=>$name]+$details);
            $this->repo->sealSnapshot($scope,$r->intake_id,$r->revision,(object)$details,$r->submission_consent,$r->corrections);
            $q=$this->db->prepare("UPDATE registration_intakes SET user_id=?,verification_log_id=?,owner_session_hash=NULL,workflow_state='awaiting_biometrics',updated_at=UTC_TIMESTAMP(6) WHERE id=?");$q->execute([$user,$log,$case['id']]);
            VerificationService::logReviewAuditStrict($this->db,$log,null,'registration_intake_submitted',null,'pending','KYC and eligibility pending.');
            VerificationService::logTimelineEventStrict($this->db,$user,$log,'registration_intake_submitted','Registration received','KYC and eligibility verification pending.');
            VerificationService::auditLogStrict($this->db,'registration_intake_submitted',$user,$user,['intake_id'=>$r->intake_id,'revision'=>$r->revision]);
            $result=['schema_version'=>'registration-intake.v1','intake_id'=>$r->intake_id,'revision'=>$r->revision,'registration_status'=>'pending','workflow_state'=>'awaiting_biometrics','status_only'=>true,'automatic_activation'=>false,
                'biometric_status'=>'pending','eligibility_status'=>'not_evaluated','submission_recorded'=>true,'information_confirmation_recorded'=>true,'submission_consent_recorded'=>true,'review_reason_codes'=>$confirmed['review_reason_codes'],
                'next_action'=>'view_registration_status','requires_fresh_login'=>true,'replayed'=>false];
            $this->record((int)$case['id'],$r->revision,'submit',$r->request_id,$payload,'succeeded','pending_submission_recorded',$result);
            return $result;
        });}finally{if(!RegistrationMasterlistLock::release($this->db,$locks))self::fail('RECONCILIATION_REQUIRED',503);}
    }

    private function boundary():void
    {
        if($this->authorization===null)self::fail('INTAKE_SUBMISSION_DISABLED',503);
        $this->authorization->assertBoundary($this->db);
        if(strlen($this->authorization->operationKey())<32)self::fail('INTAKE_POLICY_UNAVAILABLE',503);
    }
    private function confirmed(#[SensitiveParameter] array $scope,string $id,int $revision,#[SensitiveParameter] array $view):array
    {
        $case=$this->repo->owned($scope,$id);
        if((int)$case['current_revision']!==$revision)self::fail('INTAKE_STALE_REVISION',409);
        if($case['user_id']!==null || !in_array($case['workflow_state'],['draft','needs_input'],true))self::fail('INTAKE_ALREADY_SUBMITTED',409);
        $q=$this->db->prepare('SELECT *,draft_expires_at>UTC_TIMESTAMP(6) AS usable FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE');$q->execute([$case['id'],$revision]);$rev=$q->fetch(PDO::FETCH_ASSOC);
        if(!$rev || !$rev['usable'] || $rev['sealed_at']!==null)self::fail('INTAKE_DRAFT_NOT_USABLE',409);
        $this->authorization->authorize($this->db,$scope,$case,$rev,'submit_prepare');
        $q=$this->db->prepare("SELECT response_schema_json FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='review' AND status='succeeded' ORDER BY id DESC LIMIT 1 FOR UPDATE");$q->execute([$case['id'],$revision]);$body=$q->fetchColumn();
        if(!$body)self::fail('INTAKE_CONFIRMATION_REQUIRED',409);$confirmed=json_decode($body,true,16,JSON_THROW_ON_ERROR);
        if(($confirmed['review_id']??null)!==$view['previous_review_id'] || ($confirmed['source_result_sha256']??null)!==$view['autofill']['result_sha256'] || ($confirmed['review_only']??null)!==true || empty($confirmed['information_confirmed_at']))self::fail('INTAKE_CONFIRMATION_STALE',409);
        $n=$this->authorization->notices()['registration_submission'];$receipt=$confirmed['submission_acknowledgment'];
        if($receipt['notice_version']!==$n['version'] || $receipt['notice_sha256']!==$n['sha256'] || $receipt['purpose']!=='registration_submission' || $receipt['affirmative_action']!==true || $receipt['revision']!==$revision)self::fail('INTAKE_NOTICE_MISMATCH',422);
        return [$case,$rev,$confirmed];
    }
    private function challenge(#[SensitiveParameter] array $case,#[SensitiveParameter] array $confirmed,#[SensitiveParameter] array $binding):void
    {
        if(array_keys($binding)!==['registration_challenge_id','registration_attempt_id'] || !is_string($binding['registration_challenge_id']) || !preg_match('/^[1-9][0-9]{0,19}$/D',$binding['registration_challenge_id']) || !is_string($binding['registration_attempt_id']) || !preg_match('/^[a-f0-9]{64}$/D',$binding['registration_attempt_id']))self::fail('INTAKE_OTP_BINDING_INVALID',422);
        $q=$this->db->prepare("SELECT payload_hash,response_schema_json FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='email_otp' AND status='succeeded' ORDER BY id DESC LIMIT 1 FOR UPDATE");$q->execute([$case['id'],$case['current_revision']]);$op=$q->fetch(PDO::FETCH_ASSOC);
        if(!$op || !hash_equals(bin2hex($op['payload_hash']),$this->challengePayload($confirmed)) || json_decode($op['response_schema_json'],true,16,JSON_THROW_ON_ERROR)['challenge_id']!==$binding['registration_challenge_id'])self::fail('INTAKE_OTP_DRAFT_MISMATCH',422);
    }
    private function challengePayload(#[SensitiveParameter] array $confirmed):string{return hash_hmac('sha256',RegistrationIntakePersistenceData::json([$confirmed['review_id'],$confirmed['revision'],$confirmed['details']['email']]),$this->authorization->operationKey());}
    private function submissionPayload(#[SensitiveParameter] stdClass $r,#[SensitiveParameter] array $details):string
    {
        $corrections=[];foreach(RegistrationIntakeJson::CORRECTION_FIELDS as $k)if(property_exists($r->corrections,$k)){$v=$r->corrections->$k;$corrections[$k]=['reason'=>$v->reason]+(property_exists($v,'note')?['note'=>$v->note]:[]);}
        return hash_hmac('sha256',RegistrationIntakePersistenceData::json([$r->revision,$r->extraction_result_sha256,$details,(object)$corrections,$r->submission_consent->notice_version,$r->submission_consent->notice_sha256]),$this->authorization->operationKey());
    }
    private function extractionDigest(int $revision):string
    {
        $q=$this->db->prepare('SELECT * FROM registration_intake_evidence WHERE revision_id=? ORDER BY side FOR UPDATE');$q->execute([$revision]);$summary=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $e){
            $file=IdentityUploadService::resolve($e['storage_reference'],'id_verify');
            if($e['retention_state']!=='retained' || $e['processed_at']===null || !$file || $file['mime']!==$e['mime']
                || filesize($file['path'])!==(int)$e['byte_count'] || !hash_equals(bin2hex($e['content_sha256']),(string)hash_file('sha256',$file['path'])))self::fail('INTAKE_EVIDENCE_CHANGED',409);
            $this->authorization->authorizeContent(bin2hex($e['content_sha256']));
            $summary[]=['evidence_id'=>$e['public_id'],'side'=>$e['side'],'extraction_id'=>$e['extraction_id'],'fields'=>json_decode($e['observed_fields_json'],true,16,JSON_THROW_ON_ERROR),'issues'=>json_decode($e['issues_json'],true,16,JSON_THROW_ON_ERROR)];
        }
        return hash('sha256',RegistrationIntakePersistenceData::json($summary));
    }
    private function operation(int $case,string $action,string $key):array|false
    {$q=$this->db->prepare('SELECT * FROM registration_intake_operations WHERE intake_id=? AND action=? AND request_key_hash=UNHEX(?) FOR UPDATE');$q->execute([$case,$action,$key]);return $q->fetch(PDO::FETCH_ASSOC);}
    private function record(int $case,int $revision,string $action,string $request,string $payload,string $status,string $code,array $result):void
    {$q=$this->db->prepare('INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) VALUES(?,?,?,UNHEX(?),UNHEX(?),?,?,?, ?,?)');$now=$this->db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();$q->execute([$case,$revision,$action,hash('sha256',$request),$payload,$status,$now,$now,$code,RegistrationIntakePersistenceData::json($result)]);}
    private static function fail(string $code,int $status):never{throw new RegistrationIntakePersistenceException($code,$status);}
}

<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeSubmissionAuthorization.php';
require_once __DIR__.'/RegistrationIntakeReviewService.php';
require_once __DIR__.'/RegistrationEmailOtpService.php';
require_once __DIR__.'/RegistrationSubmissionService.php';
require_once __DIR__.'/RegistrationMasterlistLock.php';
require_once __DIR__.'/VerificationService.php';
require_once __DIR__.'/ResidentNotificationService.php';

/** Unwired E orchestration over existing OTP/A2/legacy snapshot primitives.
 * No HTTP/session creation, production adapter, biometric claims or activation.
 */
final class RegistrationIntakeSubmissionService
{
    private readonly RegistrationIntakeRepository $repo;
    private readonly RegistrationIntakeReviewService $review;
    public function __construct(private readonly PDO $db,private readonly RegistrationIntakePersistenceData $codec,
        private readonly ?RegistrationIntakeSubmissionAuthorization $authorization=null,
        private readonly ?IdentityEvidenceCipher $cipher=null)
    {$this->repo=new RegistrationIntakeRepository($db,$codec);$this->review=new RegistrationIntakeReviewService($db,$codec,$authorization,$cipher);}
    private function pendingState():string
    {return $this->authorization instanceof RegistrationIntakeManualMode&&$this->authorization->basicManualReviewEnabled($this->db)?'admin_review':'awaiting_biometrics';}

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

    /** Step 2 email ownership. The proof binds to (draft, revision, normalized
     * email) — not to a later review — so it can precede final consent/photo.
     * $email===null keeps the original review-first order for existing callers.
     * Changing the email after verification makes the proof unusable at submit. */
    public function requestOtp(#[SensitiveParameter] array $scope,string $id,int $revision,string $requestId,
        #[SensitiveParameter] array $resendBinding=[],#[SensitiveParameter] ?string $email=null):array
    {$this->boundary();return RegistrationTransaction::guard($this->db,fn()=>$this->requestOtpBody($scope,$id,$revision,$requestId,$resendBinding,$email));}
    private function requestOtpBody(array $scope,string $id,int $revision,string $requestId,array $resendBinding,?string $email):array
    {
        $this->boundary();RegistrationIntakePersistenceData::hex($requestId,32);
        [$view,$email]=$this->otpDestination($scope,$id,$revision,$email);
        $limit=RegistrationRateLimiter::check($this->db,$email,$this->authorization->rateKey(),'otp');
        if(!$limit['ok'])return ['ok'=>false,'status'=>$limit['status'],'code'=>'INTAKE_OTP_THROTTLED','retry_after'=>$limit['retry_after']];
        $mutex=RegistrationEmailOtpService::acquireIssueLock($this->db,$email);
        if($mutex===null)self::fail('INTAKE_OTP_UNAVAILABLE',503);
        try{return $this->repo->transaction(function()use($scope,$id,$revision,$requestId,$view,$email,$resendBinding):array{
            $case=$view===null?$this->emailDraft($scope,$id,$revision):$this->confirmed($scope,$id,$revision,$view)[0];
            if($this->operation((int)$case['id'],'email_otp',hash('sha256',$requestId)))self::fail('INTAKE_OTP_ISSUE_REPLAY',409);
            if($resendBinding!==[])$this->challenge($case,$email,$resendBinding);
            $previous=$this->issuedChallenges((int)$case['id'],$revision);
            $result=RegistrationEmailOtpService::requestOtp($this->db,$email,
                fn(#[SensitiveParameter] $to,#[SensitiveParameter] $code)=>$this->authorization instanceof RegistrationIntakeBoundOtpDelivery
                    ?$this->authorization->deliverForRequest($this->db,$requestId,$to,$code)
                    :$this->authorization->deliverSyntheticOtp($to,$code),$resendBinding);
            // A new challenge retires every earlier one for this draft (e.g. after an email change).
            if($result['ok'])foreach($previous as $old)if($old!==($result['registration_challenge_id']??null)){
                $u=$this->db->prepare('UPDATE registration_email_otps SET consumed_at=CURRENT_TIMESTAMP WHERE id=? AND consumed_at IS NULL');$u->execute([$old]);}
            // Counters/failure retirement MUST commit, never throw a returned OTP failure.
            $safe=['challenge_id'=>$result['registration_challenge_id']??null,'binding'=>'draft-email-v2'];
            $this->record((int)$case['id'],$revision,'email_otp',$requestId,$this->emailPayload($case,$revision,$email),$result['ok']?'succeeded':'failed','otp_issue_'.($result['ok']?'recorded':'denied'),$safe);
            return $result;
        });}finally{RegistrationEmailOtpService::releaseIssueLock($this->db,$mutex);}
    }

    public function verifyOtp(#[SensitiveParameter] array $scope,string $id,int $revision,string $requestId,
        #[SensitiveParameter] array $binding,#[SensitiveParameter] string $code,#[SensitiveParameter] ?string $email=null):array
    {
        $this->boundary();RegistrationIntakePersistenceData::hex($requestId,32);
        [$view,$email]=$this->otpDestination($scope,$id,$revision,$email);
        return $this->repo->transaction(function()use($scope,$id,$revision,$requestId,$binding,$code,$view,$email):array{
            $case=$view===null?$this->emailDraft($scope,$id,$revision):$this->confirmed($scope,$id,$revision,$view)[0];
            if($this->operation((int)$case['id'],'otp_verify',hash('sha256',$requestId)))self::fail('INTAKE_OTP_VERIFY_REPLAY',409);
            $this->challenge($case,$email,$binding);
            $q=$this->db->prepare('SELECT verified_at FROM registration_email_otps WHERE id=? FOR UPDATE');$q->execute([$binding['registration_challenge_id']]);
            if($q->fetchColumn()!==null)self::fail('INTAKE_OTP_ALREADY_VERIFIED',409);
            $result=RegistrationEmailOtpService::verifyOtp($this->db,$email,$code,$binding);
            $this->record((int)$case['id'],$revision,'otp_verify',$requestId,$this->emailPayload($case,$revision,$email),$result['ok']?'succeeded':'failed',
                $result['ok']?'otp_verified':'otp_denied',['challenge_id'=>$binding['registration_challenge_id'],'verified'=>$result['ok']]);
            return $result;
        });
    }
    /** @return array{0:?array,1:string} review view (legacy order) or null (Step 2 draft order), normalized email */
    private function otpDestination(array $scope,string $id,int $revision,?string $email):array
    {
        if($email===null){
            $view=$this->review->view($scope,$id,$revision);$email=$view['reviewed_details']['email']??null;
            if(!is_string($email))self::fail('INTAKE_CONFIRMATION_REQUIRED',409);
            return [$view,$email];
        }
        $email=RegistrationEmailOtpService::normalizeEmail($email);
        if($email===''||filter_var($email,FILTER_VALIDATE_EMAIL)===false||strlen($email)>191)self::fail('INTAKE_OTP_DESTINATION_INVALID',422);
        return [null,$email];
    }
    /** Step 2 precondition: owned, current, unsealed draft whose Step 1 ID extraction is complete. */
    private function emailDraft(array $scope,string $id,int $revision):array
    {
        $case=$this->repo->owned($scope,$id);
        if((int)$case['current_revision']!==$revision)self::fail('INTAKE_STALE_REVISION',409);
        if(!in_array($case['workflow_state'],['draft','needs_input'],true))self::fail('INTAKE_ALREADY_SUBMITTED',409);
        $q=$this->db->prepare('SELECT *,draft_expires_at>UTC_TIMESTAMP(6) AS usable FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE');$q->execute([$case['id'],$revision]);$rev=$q->fetch(PDO::FETCH_ASSOC);
        if(!$rev||!$rev['usable']||$rev['sealed_at']!==null)self::fail('INTAKE_DRAFT_NOT_USABLE',409);
        if($case['user_id']!==null&&($rev['correction_request_id']===null||$case['open_correction_json']===null))self::fail('INTAKE_CORRECTION_NOT_OPEN',409);
        $this->authorization->authorize($this->db,$scope,$case,$rev,'review');
        $q=$this->db->prepare("SELECT COUNT(*) FROM registration_intake_evidence WHERE revision_id=? AND processed_at IS NOT NULL AND retention_state='retained'");$q->execute([$rev['id']]);
        if((int)$q->fetchColumn()<1)self::fail('INTAKE_EXTRACTION_REQUIRED',409);
        return $case;
    }
    /** @return list<string> */
    private function issuedChallenges(int $case,int $revision):array
    {
        $q=$this->db->prepare("SELECT response_schema_json FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='email_otp' AND status='succeeded' FOR UPDATE");$q->execute([$case,$revision]);$ids=[];
        foreach($q->fetchAll(PDO::FETCH_COLUMN)as $body){$c=json_decode($body,true,16,JSON_THROW_ON_ERROR)['challenge_id']??null;if(is_string($c)&&preg_match('/^[1-9][0-9]{0,19}$/D',$c))$ids[]=$c;}
        return $ids;
    }

    /** Explicit owner cancellation only. Same parent lock serializes with submit;
     * submitted accounts are NEVER cancelled/deleted here. Existing expired state
     * retires the draft without inventing a new account/status enum or erasing ID
     * evidence. OTP IDs come only from this owned intake's operation ledger.
     */
    public function cancelDraft(array $scope,string $id,int $revision,string $requestId):array
    {
        $this->boundary();RegistrationIntakePersistenceData::hex($requestId,32);
        return $this->repo->transaction(function()use($scope,$id,$revision,$requestId):array{
            $case=$this->repo->owned($scope,$id);
            if($case['user_id']!==null||!in_array($case['workflow_state'],['draft','needs_input'],true))self::fail('INTAKE_CANCEL_NOT_DRAFT',409);
            if((int)$case['current_revision']!==$revision)self::fail('INTAKE_STALE_REVISION',409);
            $q=$this->db->prepare("SELECT response_schema_json FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='email_otp' AND status='succeeded' FOR UPDATE");$q->execute([$case['id'],$revision]);
            foreach($q->fetchAll(PDO::FETCH_COLUMN)as $body){$v=json_decode($body,true,16,JSON_THROW_ON_ERROR);$challenge=$v['challenge_id']??null;
                if(!is_string($challenge)||!preg_match('/^[1-9][0-9]{0,19}$/D',$challenge))self::fail('INTAKE_OTP_BINDING_INVALID',503);
                $u=$this->db->prepare('UPDATE registration_email_otps SET consumed_at=CURRENT_TIMESTAMP WHERE id=? AND consumed_at IS NULL');$u->execute([$challenge]);
            }
            $q=$this->db->prepare("UPDATE registration_intakes SET workflow_state='expired',updated_at=UTC_TIMESTAMP(6) WHERE id=? AND user_id IS NULL AND workflow_state IN ('draft','needs_input')");$q->execute([$case['id']]);
            if($q->rowCount()!==1)self::fail('RECONCILIATION_REQUIRED',503);
            $result=['intake_id'=>$id,'revision'=>$revision,'cancelled'=>true,'state'=>'expired','account_created'=>false,'evidence_deleted'=>false];
            $this->record((int)$case['id'],$revision,'cancel_draft',$requestId,hash('sha256',$id.':'.$revision),'succeeded','owner_cancelled_draft',$result);
            return $result;
        });
    }

    /** Strict existing P06 decoder; raw body is never logged or fingerprinted. */
    public function submit(#[SensitiveParameter] array $scope,#[SensitiveParameter] string $json):array
    {$this->boundary();return RegistrationTransaction::guard($this->db,fn()=>$this->submitBody($scope,$json));}
    private function submitBody(array $scope,#[SensitiveParameter]string $json):array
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
            if(!$account || $account['role']!=='resident'
                || !(($account['verification_status']==='pending' && in_array($case['workflow_state'],['awaiting_biometrics','admin_review'],true))
                    || ($account['verification_status']==='verified' && in_array($case['workflow_state'],['auto_approved','admin_review'],true))))self::fail('INTAKE_SUBMITTED_STATE_CHANGED',409);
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
            $this->challenge($case,$details['email'],$binding);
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
            $matchedResidentId = null;
            if ($match['classification'] === ResidentMatchingService::POSSIBLE_MATCH && count($match['candidates']) === 1) {
                $matchedResidentId = (int) ($match['candidates'][0]['id'] ?? 0) ?: null;
            }
            $q=$this->db->prepare("INSERT INTO face_verification_logs(user_id,government_id_type,government_id_path,selfie_path,liveness_passed,face_detected,match_confidence,verification_status,masterlist_match_status,matched_resident_id,risk_level) VALUES(?,?,?,NULL,0,0,0,'pending',?,?, 'medium_risk')");
            $q->execute([$user,$rev['id_type'],$reference,$match['classification'],$matchedResidentId]);$log=(int)$this->db->lastInsertId();
            RegistrationSubmissionService::create($this->db,$user,$log,['submitted_name'=>$name]+$details);
            $this->repo->sealSnapshot($scope,$r->intake_id,$r->revision,(object)$details,$r->submission_consent,$r->corrections);

            // Associate while the account is still pending (A2 trigger contract),
            // THEN apply any automatic decision inside the same transaction.
            $pending=$this->pendingState();
            $q=$this->db->prepare("UPDATE registration_intakes SET user_id=?,verification_log_id=?,owner_session_hash=NULL,workflow_state=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?");$q->execute([$user,$log,$pending,$case['id']]);
            $autoApproved=$this->applyAutomaticApproval($match,$details,$user,$log,$rev['id_type'],$reference,$r->intake_id,$r->revision,
                $this->reviewEvidence($view,$valid['corrections'],$valid['review_reason_codes']));
            $state=$autoApproved?'auto_approved':$pending;
            // Stored like a manual approval (decided case + verified account);
            // the A2 state constraint has no separate automatic state.
            if($autoApproved){$q=$this->db->prepare("UPDATE registration_intakes SET workflow_state='admin_review',updated_at=UTC_TIMESTAMP(6) WHERE id=?");$q->execute([$case['id']]);}
            if(!$autoApproved){
                VerificationService::logReviewAuditStrict($this->db,$log,null,'registration_intake_submitted',null,'pending','KYC and eligibility pending.');
                VerificationService::logTimelineEventStrict($this->db,$user,$log,'registration_intake_submitted','Registration received','KYC and eligibility verification pending.');
                VerificationService::auditLogStrict($this->db,'registration_intake_submitted',$user,$user,['intake_id'=>$r->intake_id,'revision'=>$r->revision]);
            }
            $result=['schema_version'=>'registration-intake.v1','intake_id'=>$r->intake_id,'revision'=>$r->revision,'registration_status'=>$autoApproved?'verified':'pending','workflow_state'=>$state,'status_only'=>true,'automatic_activation'=>$autoApproved,
                'submission_recorded'=>true,'information_confirmation_recorded'=>true,'submission_consent_recorded'=>true,'review_reason_codes'=>$confirmed['review_reason_codes'],
                'next_action'=>'view_registration_status','requires_fresh_login'=>true,'replayed'=>false,
                'biometric_status'=>$autoApproved?'not_required':($state==='admin_review'?'not_required':'pending'),
                'eligibility_status'=>$autoApproved?'approved':'not_evaluated'];
            $this->record((int)$case['id'],$r->revision,'submit',$r->request_id,$payload,'succeeded',$autoApproved?'automatic_submission_approved':'pending_submission_recorded',$result);
            ResidentNotificationService::queueRegistration($this->db,$r->intake_id,$r->revision,$autoApproved?'automatically_approved':'submitted');
            return $result;
        });}finally{if(!RegistrationMasterlistLock::release($this->db,$locks))self::fail('RECONCILIATION_REQUIRED',503);}
    }

    /** D06 v2 transport adds fresh OTP proofs to the existing password-free
     * resubmit DTO. Original user/hash/resident/snapshot/log IDs are preserved.
     */
    public function resubmit(array $scope,#[SensitiveParameter]string $json):array
    {
        $this->boundary();$decoded=RegistrationIntakeJson::decode($json,'resubmit_verified');
        if(!$decoded['valid'])throw new RegistrationIntakeReviewValidationException($decoded['errors']);$r=$decoded['data'];
        $fields=clone $r;unset($fields->registration_challenge_id,$fields->registration_attempt_id);
        $valid=RegistrationIntakeFieldPolicy::validate($fields,'resubmit');if(!$valid['valid'])throw new RegistrationIntakeReviewValidationException($valid['errors']);
        if(!isset($scope['user_id'])||!is_int($scope['user_id']))self::fail('INTAKE_AUTHENTICATED_OWNER_REQUIRED',403);
        if(!is_string($r->registration_challenge_id??null)||!preg_match('/^[1-9][0-9]{0,19}$/D',$r->registration_challenge_id)
            ||!is_string($r->registration_attempt_id??null)||!preg_match('/^[a-f0-9]{64}$/D',$r->registration_attempt_id))self::fail('INTAKE_EMAIL_PROOF_REQUIRED',422);
        $payload=hash_hmac('sha256',RegistrationIntakePersistenceData::json($r),$this->authorization->operationKey());
        return RegistrationTransaction::guard($this->db,function()use($scope,$r,$valid,$payload):array{
            $old=$this->repo->transaction(function()use($scope,$r,$payload):?array{
                $i=$this->repo->owned($scope,$r->intake_id);$op=$this->operation((int)$i['id'],'submit',hash('sha256',$r->request_id));
                if(!$op)return null;
                if((int)$op['revision']!==$r->revision||!hash_equals(bin2hex($op['payload_hash']),$payload))self::fail('INTAKE_IDEMPOTENCY_CONFLICT');
                return array_replace(json_decode($op['response_schema_json'],true,16,JSON_THROW_ON_ERROR),['replayed'=>true]);
            });if($old!==null)return $old;
            $view=$this->review->view($scope,$r->intake_id,$r->revision);$details=$valid['data']['details'];
            $locks=RegistrationMasterlistLock::acquire($this->db,(string)$this->db->query('SELECT DATABASE()')->fetchColumn(),$details);
            try{return $this->repo->transaction(function()use($scope,$r,$details,$view,$payload):array{
                [$i,$rev,$confirmed]=$this->confirmed($scope,$r->intake_id,$r->revision,$view);
                $u=$this->db->prepare('SELECT email,phone_number,verification_status FROM users WHERE id=? FOR UPDATE');$u->execute([$i['user_id']]);$account=$u->fetch(PDO::FETCH_ASSOC);
                if(!$account||$account['verification_status']!=='pending'||$account['email']!==$details['email']||$account['phone_number']!==$details['phone_number'])self::fail('INTAKE_CORRECTION_ACCOUNT_CHANGED');
                if($rev['correction_request_id']!==$r->correction_request_id||(int)$rev['parent_revision']!==$r->expected_parent_revision)self::fail('INTAKE_CORRECTION_SCOPE_CONFLICT');
                $checked=RegistrationIntakeReviewPolicy::validate($r->details,$r->corrections,$view['autofill']['observations'],$rev['id_type']);
                if(!$checked['valid']||$checked['details']!==$confirmed['details']||RegistrationIntakePersistenceData::json($checked['corrections'])!==RegistrationIntakePersistenceData::json((object)$confirmed['corrections'])
                    ||!hash_equals($this->extractionDigest((int)$rev['id']),$r->extraction_result_sha256))self::fail('INTAKE_CONFIRMATION_STALE');
                $binding=['registration_challenge_id'=>$r->registration_challenge_id,'registration_attempt_id'=>$r->registration_attempt_id];$this->challenge($i,$details['email'],$binding);
                RegistrationEmailOtpService::consumeVerified($this->db,$details['email'],$binding);
                $this->repo->sealSnapshot($scope,$r->intake_id,$r->revision,(object)$details,$r->submission_consent,$r->corrections);
                $match=ResidentMatchingService::classifyForRegistration($this->db,$details);
                $q=$this->db->prepare('SELECT storage_reference FROM registration_intake_evidence WHERE revision_id=? ORDER BY side');$q->execute([$rev['id']]);$reference=$q->fetchColumn();
                $autoApproved=$this->applyAutomaticApproval($match,$details,(int)$i['user_id'],(int)$i['verification_log_id'],$rev['id_type'],is_string($reference)?$reference:'',$r->intake_id,$r->revision,
                    $this->reviewEvidence($view,$checked['corrections'],$checked['review_reason_codes']));
                $state=$autoApproved?'auto_approved':$this->pendingState();
                $q=$this->db->prepare("UPDATE registration_intakes SET workflow_state=?,open_correction_json=NULL,correction_event_id=NULL,updated_at=UTC_TIMESTAMP(6) WHERE id=?");$q->execute([$autoApproved?'admin_review':$state,$i['id']]);
                if(!$autoApproved){
                    VerificationService::logReviewAuditStrict($this->db,(int)$i['verification_log_id'],null,'registration_intake_resubmitted','pending','pending','New immutable revision; fresh KYC required.');
                    VerificationService::auditLogStrict($this->db,'registration_intake_resubmitted',(int)$i['user_id'],(int)$i['user_id'],['intake_id'=>$r->intake_id,'revision'=>$r->revision]);
                }
                $result=['schema_version'=>'registration-intake.v1','intake_id'=>$r->intake_id,'revision'=>$r->revision,'registration_status'=>$autoApproved?'verified':'pending','workflow_state'=>$state,
                    'automatic_activation'=>$autoApproved,
                    'biometric_status'=>$autoApproved?'not_required':($state==='admin_review'?'not_required':'pending'),
                    'resubmitted'=>true,'same_account'=>true,'submission_recorded'=>true,'requires_fresh_kyc'=>$autoApproved?false:$state!=='admin_review','requires_fresh_login'=>true,'replayed'=>false];
                $this->record((int)$i['id'],$r->revision,'submit',$r->request_id,$payload,'succeeded',$autoApproved?'same_account_auto_approved':'same_account_resubmitted',$result);
                ResidentNotificationService::queueRegistration($this->db,$r->intake_id,$r->revision,$autoApproved?'automatically_approved':'resubmitted');return $result;
            });}finally{if(!RegistrationMasterlistLock::release($this->db,$locks))self::fail('RECONCILIATION_REQUIRED',503);}
        });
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
        if(!in_array($case['workflow_state'],['draft','needs_input'],true))self::fail('INTAKE_ALREADY_SUBMITTED',409);
        $q=$this->db->prepare('SELECT *,draft_expires_at>UTC_TIMESTAMP(6) AS usable FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE');$q->execute([$case['id'],$revision]);$rev=$q->fetch(PDO::FETCH_ASSOC);
        if(!$rev || !$rev['usable'] || $rev['sealed_at']!==null)self::fail('INTAKE_DRAFT_NOT_USABLE',409);
        if($case['user_id']!==null&&($rev['correction_request_id']===null||$case['open_correction_json']===null))self::fail('INTAKE_CORRECTION_NOT_OPEN',409);
        $this->authorization->authorize($this->db,$scope,$case,$rev,'submit_prepare');
        $q=$this->db->prepare("SELECT response_schema_json FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='review' AND status='succeeded' ORDER BY id DESC LIMIT 1 FOR UPDATE");$q->execute([$case['id'],$revision]);$body=$q->fetchColumn();
        if(!$body)self::fail('INTAKE_CONFIRMATION_REQUIRED',409);$confirmed=json_decode($body,true,16,JSON_THROW_ON_ERROR);
        if(($confirmed['review_id']??null)!==$view['previous_review_id'] || ($confirmed['source_result_sha256']??null)!==$view['autofill']['result_sha256'] || ($confirmed['review_only']??null)!==true || empty($confirmed['information_confirmed_at']))self::fail('INTAKE_CONFIRMATION_STALE',409);
        $photo=RegistrationManualPhoto::snapshot($this->db,$rev,$id);
        if(($confirmed['manual_photo']??null)!==$photo)self::fail('MANUAL_PHOTO_REVIEW_CHANGED');
        $n=$this->authorization->notices()['registration_submission'];$receipt=$confirmed['submission_acknowledgment'];
        if($receipt['notice_version']!==$n['version'] || $receipt['notice_sha256']!==$n['sha256'] || $receipt['purpose']!=='registration_submission' || $receipt['affirmative_action']!==true || $receipt['revision']!==$revision)self::fail('INTAKE_NOTICE_MISMATCH',422);
        return [$case,$rev,$confirmed];
    }
    /** The binding must be the LATEST successful challenge of this draft revision
     * and was issued for exactly this normalized email. */
    private function challenge(#[SensitiveParameter] array $case,#[SensitiveParameter] string $email,#[SensitiveParameter] array $binding):void
    {
        if(array_keys($binding)!==['registration_challenge_id','registration_attempt_id'] || !is_string($binding['registration_challenge_id']) || !preg_match('/^[1-9][0-9]{0,19}$/D',$binding['registration_challenge_id']) || !is_string($binding['registration_attempt_id']) || !preg_match('/^[a-f0-9]{64}$/D',$binding['registration_attempt_id']))self::fail('INTAKE_OTP_BINDING_INVALID',422);
        $q=$this->db->prepare("SELECT payload_hash,response_schema_json FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='email_otp' AND status='succeeded' ORDER BY id DESC LIMIT 1 FOR UPDATE");$q->execute([$case['id'],$case['current_revision']]);$op=$q->fetch(PDO::FETCH_ASSOC);
        if(!$op || !hash_equals(bin2hex($op['payload_hash']),$this->emailPayload($case,(int)$case['current_revision'],$email)) || json_decode($op['response_schema_json'],true,16,JSON_THROW_ON_ERROR)['challenge_id']!==$binding['registration_challenge_id'])self::fail('INTAKE_OTP_DRAFT_MISMATCH',422);
    }
    private function emailPayload(#[SensitiveParameter] array $case,int $revision,#[SensitiveParameter] string $email):string
    {return hash_hmac('sha256',RegistrationIntakePersistenceData::json(['draft-email-v2',$case['public_id'],$revision,RegistrationEmailOtpService::normalizeEmail($email)]),$this->authorization->operationKey());}
    private function submissionPayload(#[SensitiveParameter] stdClass $r,#[SensitiveParameter] array $details):string
    {
        $corrections=[];foreach(RegistrationIntakeJson::CORRECTION_FIELDS as $k)if(property_exists($r->corrections,$k)){$v=$r->corrections->$k;$corrections[$k]=['reason'=>$v->reason]+(property_exists($v,'note')?['note'=>$v->note]:[]);}
        return hash_hmac('sha256',RegistrationIntakePersistenceData::json([$r->revision,$r->extraction_result_sha256,$details,(object)$corrections,$r->submission_consent->notice_version,$r->submission_consent->notice_sha256]),$this->authorization->operationKey());
    }
    private function extractionDigest(int $revision):string
    {
        $q=$this->db->prepare('SELECT e.*,i.public_id AS intake_public,r.revision AS revision_number FROM registration_intake_evidence e JOIN registration_intake_revisions r ON r.id=e.revision_id JOIN registration_intakes i ON i.id=r.intake_id WHERE e.revision_id=? ORDER BY e.side FOR UPDATE');$q->execute([$revision]);$summary=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $e){
            if($e['retention_state']!=='retained' || $e['processed_at']===null)self::fail('INTAKE_EVIDENCE_CHANGED',409);
            try{IdentityUploadService::verifiedEvidence($e,['intake_id'=>$e['intake_public'],'revision'=>(int)$e['revision_number'],'side'=>$e['side']],$this->cipher);}
            catch(Throwable){self::fail('INTAKE_EVIDENCE_CHANGED',409);}
            $this->authorization->authorizeContent(bin2hex($e['content_sha256']));
            $summary[]=['evidence_id'=>$e['public_id'],'side'=>$e['side'],'extraction_id'=>$e['extraction_id'],'fields'=>json_decode($e['observed_fields_json'],true,16,JSON_THROW_ON_ERROR),'issues'=>json_decode($e['issues_json'],true,16,JSON_THROW_ON_ERROR)];
        }
        return hash('sha256',RegistrationIntakePersistenceData::json($summary));
    }
    private function operation(int $case,string $action,string $key):array|false
    {$q=$this->db->prepare('SELECT * FROM registration_intake_operations WHERE intake_id=? AND action=? AND request_key_hash=UNHEX(?) FOR UPDATE');$q->execute([$case,$action,$key]);return $q->fetch(PDO::FETCH_ASSOC);}
    /** Server-owned OCR provenance for the hybrid decision: trusted observations,
     * the resident's confirmed corrections and review reason codes. */
    private function reviewEvidence(array $view,mixed $corrections,mixed $codes):array
    {
        $observations=$view['autofill']['observations']??null;
        return ['observations'=>is_array($observations)?$observations:null,
            'corrections'=>$corrections instanceof stdClass?get_object_vars($corrections):(is_array($corrections)?$corrections:null),
            'review_reason_codes'=>is_array($codes)?array_values($codes):null];
    }
    private function applyAutomaticApproval(array $match,array $details,int $user,int $log,string $idType,string $reference,string $intakeId,int $revision,array $review=[]):bool
    {
        if(!($this->authorization instanceof RegistrationIntakeAutomaticApproval)
            ||!$this->authorization->automaticApprovalEnabled($this->db))return false;
        $unique=($match['classification']??null)===ResidentMatchingService::POSSIBLE_MATCH
            &&(int)($match['candidate_count']??0)===1&&count($match['candidates']??[])===1;
        $evaluation=$this->authorization->evaluateAutomaticApproval($this->db,$match,$details,[
            'user_id'=>$user,'verification_log_id'=>$log,'government_id_type'=>$idType,
            'government_id_path'=>$reference,'email_ownership_verified'=>true,
        ]+$review);
        $candidate=$unique?(int)$match['candidates'][0]['id']:0;
        if(!$unique||($evaluation['eligible']??false)!==true||$candidate<1){
            // Routing record for reviewers: reason codes only, no personal data.
            $reasons=array_values(array_filter(is_array($evaluation['reasons']??null)?$evaluation['reasons']:[],fn($v)=>is_string($v)&&preg_match('/^[a-z0-9_]{1,64}$/D',$v)===1));
            VerificationService::auditLogStrict($this->db,'registration_automatic_approval_declined',$user,$user,[
                'intake_id'=>$intakeId,'revision'=>$revision,'routed_to'=>'manual_review','reasons'=>$reasons?:['not_eligible']]);
            return false;
        }

        $candidateRow=$this->db->prepare('SELECT id,user_id,masterlist_status,record_source FROM residents WHERE id=? FOR UPDATE');
        $candidateRow->execute([$candidate]);$resident=$candidateRow->fetch(PDO::FETCH_ASSOC);
        $owned=$this->db->prepare('SELECT id FROM residents WHERE user_id=? LIMIT 1 FOR UPDATE');$owned->execute([$user]);
        if(!$resident||$resident['user_id']!==null||$owned->fetchColumn()!==false||!ResidentMatchingService::isEligibleOfficialRecord($resident))
            self::fail('INTAKE_AUTO_APPROVAL_LINK_UNSAFE',409);

        $link=$this->db->prepare('UPDATE residents SET user_id=?,verification_status=\'verified\' WHERE id=? AND user_id IS NULL AND masterlist_status=\'active\' LIMIT 1');
        $link->execute([$user,$candidate]);if($link->rowCount()!==1)self::fail('INTAKE_AUTO_APPROVAL_LINK_CHANGED',409);

        $note='Automatic masterlist approval: unique sufficiently corroborated official match with verified email and accepted ID evidence.';
        $logUpdate=$this->db->prepare("UPDATE face_verification_logs SET verification_status='auto_approved',matched_resident_id=?,review_notes=?,reviewed_at=CURRENT_TIMESTAMP,reviewed_by=NULL,failure_reason=NULL WHERE id=? LIMIT 1");
        $logUpdate->execute([$candidate,$note,$log]);if($logUpdate->rowCount()!==1)self::fail('INTAKE_AUTO_APPROVAL_FINALIZE_FAILED',503);

        $account=$this->db->prepare("UPDATE users SET verification_status='verified',verification_updated_at=CURRENT_TIMESTAMP,verification_notes=? WHERE id=? AND role='resident' AND verification_status='pending' LIMIT 1");
        $account->execute([$note,$user]);if($account->rowCount()!==1)self::fail('INTAKE_AUTO_APPROVAL_ACCOUNT_FAILED',503);

        VerificationService::logReviewAuditStrict($this->db,$log,null,'auto_approved','pending','auto_approved',$note);
        VerificationService::logTimelineEventStrict($this->db,$user,$log,'masterlist_auto_approved','Registration automatically approved','A unique official Masterlist match was verified and your account was activated.');
        VerificationService::auditLogStrict($this->db,'registration_intake_auto_approved',$user,$user,[
            'intake_id'=>$intakeId,'revision'=>$revision,'resident_id'=>$candidate,
            'method'=>'unique_masterlist_and_otp','identity_assurance'=>'name_and_corroboration_only','biometric_verification_performed'=>false,
        ]+(is_string($evaluation['policy_reference']??null)&&$evaluation['policy_reference']!==''?['policy_reference'=>$evaluation['policy_reference'],'policy_version'=>(string)($evaluation['policy_version']??'')]:[]));
        return true;
    }

    private function record(int $case,int $revision,string $action,string $request,string $payload,string $status,string $code,array $result):void
    {$q=$this->db->prepare('INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) VALUES(?,?,?,UNHEX(?),UNHEX(?),?,?,?, ?,?)');$now=$this->db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();$q->execute([$case,$revision,$action,hash('sha256',$request),$payload,$status,$now,$now,$code,RegistrationIntakePersistenceData::json($result)]);}
    private static function fail(string $code,int $status):never{throw new RegistrationIntakePersistenceException($code,$status);}
}

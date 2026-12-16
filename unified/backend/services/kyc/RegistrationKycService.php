<?php
declare(strict_types=1);
require_once __DIR__.'/../RegistrationIntakePersistenceData.php';
require_once __DIR__.'/RegistrationKycBoundary.php';
require_once __DIR__.'/RegistrationKycStore.php';

final class RegistrationKycException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $httpStatus=409)
    { parent::__construct($reason); }
}

/** Unwired, synthetic-only foundation. NO camera/PAD/matching/activation claim.
 * Challenge gestures are capture guidance only. All completed synthetic captures
 * go to manual review with biometric results NOT PERFORMED, scores NULL.
 * The public face/verify controller and legacy account statuses are untouched.
 */
final class RegistrationKycService
{
    public const SCHEMA='registration-kyc-foundation.v1';
    public const PURPOSES=['facial_capture','facial_processing'];
    public function __construct(
        private readonly ?RegistrationKycBoundary $boundary=null,
        private readonly ?RegistrationKycStore $store=null,
        private readonly int $challengeSeconds=180,
        private readonly bool $genuineDevelopment=false,
        private readonly ?RegistrationKycVerificationPolicy $policy=null,
        private readonly bool $localAdvisory=false
    ) {
        // Engineering timeout, NOT a biometric threshold or evidence-retention rule.
        if($challengeSeconds<1||$challengeSeconds>900)throw new InvalidArgumentException('KYC_CHALLENGE_BOUND');
        if($localAdvisory&&($genuineDevelopment||!$boundary instanceof RegistrationKycLocalAdvisoryBoundary))
            throw new InvalidArgumentException('KYC_LOCAL_AUTHORITY_REQUIRED');
    }

    public function begin(int $userId, #[SensitiveParameter] array $request): array
    {
        $this->enabled();
        self::shape($request,['intake_id','request_id','consents']);
        $intake=self::hex($request['intake_id']??null,32);
        $requestId=self::hex($request['request_id']??null,32);
        return $this->transaction(function()use($userId,$intake,$requestId,$request):array{
            $context=$this->context($userId,$intake);$now=$this->clock();
            $consents=$this->consents($request['consents']??null,$now);
            if($this->store->findForIntake($context['intake_id'])!==null)self::stop('KYC_ATTEMPT_ALREADY_EXISTS');
            $nonce=bin2hex(random_bytes(32));$id=bin2hex(random_bytes(16));
            $steps=['look_left','look_right','blink'];
            for($i=count($steps)-1;$i>0;$i--){$j=random_int(0,$i);[$steps[$i],$steps[$j]]=[$steps[$j],$steps[$i]];}
            $attempt=['attempt_id'=>$id,'user_id'=>$userId,'context'=>$context,'version'=>1,
                'state'=>'capture_pending','created_at'=>$now,'expires_at'=>$now+$this->challengeSeconds,
                'nonce_sha256'=>hash('sha256',$nonce),'request_hashes'=>[hash('sha256',$requestId)],
                'steps'=>$this->genuineDevelopment?[]:array_merge(['face_front'],$steps),'consents'=>$consents,'capture'=>null,
                'events'=>[['type'=>$this->localAdvisory?'local_advisory_attempt_created':($this->genuineDevelopment?'genuine_development_attempt_created':'synthetic_challenge_created'),'actor_id'=>$userId,'recorded_at'=>$now]],
                'review'=>null];
            $this->store->insert($attempt);
            return $this->view($attempt)+['challenge_nonce'=>$nonce];
        });
    }

    /** DTO contains IDs/nonce only. Raw images, scores, booleans and paths refused. */
    public function submitCapture(int $userId, #[SensitiveParameter] array $request): array
    {
        $this->enabled();
        if($this->genuineDevelopment||$this->localAdvisory)self::stop('KYC_NATIVE_PROVIDER_REQUIRED',403);
        self::shape($request,['attempt_id','request_id','challenge_nonce','capture_evidence_id']);
        $id=self::hex($request['attempt_id']??null,32);
        $key=self::hex($request['request_id']??null,32);
        $nonce=self::hex($request['challenge_nonce']??null,64);
        $evidenceId=self::hex($request['capture_evidence_id']??null,32);
        return $this->transaction(function()use($userId,$id,$key,$nonce,$evidenceId):array{
            $row=$this->owned($userId,$id);$now=$this->clock();
            if(in_array(hash('sha256',$key),$row['request_hashes'],true))self::stop('KYC_REQUEST_REPLAY');
            if($row['state']!=='capture_pending')self::stop('KYC_CAPTURE_ALREADY_CONSUMED');
            if($now>=$row['expires_at'])self::stop('KYC_CHALLENGE_EXPIRED');
            if(!hash_equals($row['nonce_sha256'],hash('sha256',$nonce)))self::stop('KYC_CHALLENGE_MISMATCH',403);
            $capture=$this->boundary->ownedCapture($userId,$id,$evidenceId);
            // Metadata MUST be returned by a server-side evidence owner, not HTTP.
            self::shape($capture,['evidence_id','attempt_id','user_id','sha256','mime','byte_count','synthetic_only']);
            if(($capture['evidence_id']??null)!==$evidenceId||($capture['attempt_id']??null)!==$id
                ||($capture['user_id']??null)!==$userId||($capture['synthetic_only']??null)!==true)self::stop('KYC_CAPTURE_OWNERSHIP',404);
            self::hex($capture['sha256']??null,64);
            if(!in_array($capture['mime']??null,['image/jpeg','image/png'],true)
                ||!is_int($capture['byte_count']??null)||$capture['byte_count']<1||$capture['byte_count']>4000000)self::stop('KYC_CAPTURE_METADATA');
            $version=$row['version'];$row['version']++;
            $row['capture']=$capture;$row['nonce_sha256']=null;
            $row['request_hashes'][]=hash('sha256',$key);
            $row['state']='manual_review_required';
            $row['events'][]=['type'=>'synthetic_capture_referred_for_manual_review','actor_id'=>$userId,'recorded_at'=>$now];
            $this->store->replace($row,$version);
            return $this->view($row);
        });
    }

    public function status(int $userId,string $attemptId):array
    {
        $this->enabled();self::hex($attemptId,32);
        return $this->transaction(fn():array=>$this->view($this->owned($userId,$attemptId)));
    }
    /** Read-only reconciliation after lost responses. Never creates a session,
     * discloses a nonce or permits a retired attempt to be restarted. */
    public function current(int $userId,string $intakeId):?array
    {
        $this->enabled();self::hex($intakeId,32);
        return $this->transaction(function()use($userId,$intakeId){
            $this->context($userId,$intakeId);$r=$this->store->findForIntake($intakeId);
            return $r===null?null:$this->view($r);
        });
    }

    /** Manual fallback records a task outcome, NEVER identity approval/activation. */
    public function recordManualReview(int $reviewerId, #[SensitiveParameter] array $request):array
    {
        $this->enabled();$this->boundary->requireReviewer($reviewerId);
        self::shape($request,['attempt_id','expected_version','outcome','reason']);
        $id=self::hex($request['attempt_id']??null,32);
        if(!is_int($request['expected_version']??null)||$request['expected_version']<1)self::stop('KYC_REVIEW_VERSION');
        if(!in_array($request['outcome']??null,['in_person_review_pending','additional_evidence_required','unable_to_assess'],true)
            ||!in_array($request['reason']??null,['provider_not_configured','uncertain_evidence','accessibility_assistance','profile_not_approved'],true))self::stop('KYC_MANUAL_OUTCOME');
        return $this->transaction(function()use($reviewerId,$request,$id):array{
            $row=$this->store->find($id);if($row===null)self::stop('KYC_ATTEMPT_NOT_FOUND',404);
            $this->context($row['user_id'],$row['context']['intake_id'],$row['context'],true);
            if($row['state']!=='manual_review_required'||$row['version']!==$request['expected_version'])self::stop('KYC_STALE_REVIEW');
            $version=$row['version'];$row['version']++;
            $row['state']='manual_review_pending';
            $row['review']=['reviewer_id'=>$reviewerId,'outcome'=>$request['outcome'],'reason'=>$request['reason'],'recorded_at'=>$this->clock()];
            $row['events'][]=['type'=>'manual_review_recorded_not_identity_approval','actor_id'=>$reviewerId,'recorded_at'=>$row['review']['recorded_at']];
            $this->store->replace($row,$version);
            return $this->view($row);
        });
    }

    private function enabled():void
    {
        if($this->boundary===null||$this->store===null)self::stop('KYC_INTEGRATION_DISABLED',503);
        if($this->localAdvisory){$this->boundary->assertLocalProcessingAuthorized();return;}
        if(!$this->genuineDevelopment){$this->boundary->assertSyntheticDevelopment();return;}
        if(!$this->boundary instanceof RegistrationKycGenuineDevelopmentBoundary||$this->policy===null)self::stop('KYC_GENUINE_ADAPTER_REQUIRED',503);
        $this->boundary->assertGenuineDevelopmentAuthorized();$this->policy->assertGenuineProcessingApproved();
    }
    private function clock():int
    { $now=$this->boundary->now();if($now<1)self::stop('KYC_CLOCK_UNAVAILABLE',503);return $now; }
    private function transaction(callable $work):mixed
    {
        try{return $this->store->transaction($work);}
        catch(RegistrationKycException $e){throw $e;}
        catch(Throwable){self::stop('KYC_STORAGE_UNCONFIRMED',503);}
    }
    private function context(int $userId,string $id,?array $previous=null,bool $forReview=false):array
    {
        if($userId<1)self::stop('KYC_AUTH_REQUIRED',401);
        $c=$forReview&&$this->boundary instanceof RegistrationKycReviewBoundary
            ? $this->boundary->reviewPendingIntake($userId,$id) : $this->boundary->ownedPendingIntake($userId,$id);
        self::shape($c,['intake_id','user_id','revision','id_type','profile_id','id_evidence_id','id_evidence_sha256','registration_status','workflow_state','synthetic_only']);
        if(($c['user_id']??null)!==$userId||($c['intake_id']??null)!==$id)self::stop('KYC_INTAKE_NOT_FOUND',404);
        if(($c['synthetic_only']??null)!==(!$this->genuineDevelopment&&!$this->localAdvisory))self::stop('KYC_REAL_DATA_DISABLED',503);
        if(($c['registration_status']??null)!=='pending'||($c['workflow_state']??null)!=='awaiting_biometrics')self::stop('KYC_PENDING_INTAKE_REQUIRED');
        if(!is_int($c['revision']??null)||$c['revision']<1)self::stop('KYC_REVISION_REQUIRED');
        $profiles=['national_id'=>'synthetic-national-front','drivers_license'=>'synthetic-driver-front'];
        $approved=$this->localAdvisory?$this->boundary->localProfileApproved($c['id_type']??'',$c['profile_id']??''):($this->genuineDevelopment?$this->boundary->genuineProfileApproved($c['id_type']??'',$c['profile_id']??'')
            : isset($profiles[$c['id_type']??''])&&$profiles[$c['id_type']]===($c['profile_id']??null));
        if(!$approved)self::stop('KYC_PROFILE_NOT_APPROVED',503);
        self::hex($c['id_evidence_id']??null,32);self::hex($c['id_evidence_sha256']??null,64);
        if($previous!==null&&$previous!==$c)self::stop('KYC_STALE_INTAKE');
        return $c;
    }
    private function owned(int $userId,string $id):array
    {
        $row=$this->store->find($id);
        if($row===null||$row['user_id']!==$userId)self::stop('KYC_ATTEMPT_NOT_FOUND',404);
        $this->context($userId,$row['context']['intake_id'],$row['context']);
        if($this->clock()<$row['created_at'])self::stop('KYC_CLOCK_UNCERTAIN',503);
        foreach(self::PURPOSES as $purpose){
            $current=$this->boundary->notice($purpose);$receipt=$row['consents'][$purpose];
            if(($current['version']??null)!==$receipt['notice_version']||($current['sha256']??null)!==$receipt['notice_sha256'])self::stop('KYC_NOTICE_CHANGED',403);
        }
        return $row;
    }
    private function consents(mixed $values,int $now):array
    {
        if(!is_array($values))self::stop('KYC_CONSENT_REQUIRED',403);
        self::shape($values,self::PURPOSES);$out=[];
        foreach(self::PURPOSES as $purpose){
            $ack=$values[$purpose]??null;$notice=$this->boundary->notice($purpose);
            if(!is_array($ack))self::stop('KYC_CONSENT_REQUIRED',403);
            self::shape($ack,['notice_version','notice_sha256','accepted']);
            if(!is_string($notice['version']??null)||$notice['version']===''||strlen($notice['version'])>64)self::stop('KYC_NOTICE_UNAVAILABLE',503);
            self::hex($notice['sha256']??null,64);
            if(($ack['accepted']??null)!==true||($ack['notice_version']??null)!==$notice['version']||($ack['notice_sha256']??null)!==$notice['sha256'])self::stop('KYC_CONSENT_REQUIRED',403);
            $out[$purpose]=['purpose'=>$purpose,'notice_version'=>$notice['version'],'notice_sha256'=>$notice['sha256'],'affirmative_action'=>true,'recorded_at'=>$now];
        }
        return $out;
    }
    private function view(array $row):array
    {
        $state=$row['state'];$now=$this->clock();if(in_array($state,['capture_pending','provider_creating','provider_capture_pending','provider_processing'],true)&&$now>=$row['expires_at'])$state='expired';
        $a=$row['assessment']??[];$verified=$this->genuineDevelopment&&($a['source']??null)==='aws_server_api'&&($a['synthetic_only']??null)===false&&($a['biometric_verified']??null)===true
            &&($a['policy_version']??null)===$this->policy?->version()&&($a['expires_at']??0)>$now&&($a['verified_at']??PHP_INT_MAX)<=$now;
        if($verified){
            $verified=$this->policy->comparisonPasses($a['liveness_confidence'],$a['face_similarity']);
            foreach(self::PURPOSES as $p){$n=$this->boundary->notice($p);$r=$row['consents'][$p];
                $verified=$verified&&$n['version']===$r['notice_version']&&$n['sha256']===$r['notice_sha256'];}
        }
        $performed=$this->genuineDevelopment&&($a['source']??null)==='aws_server_api'&&($a['synthetic_only']??null)===false
            &&is_int($a['verified_at']??null)&&$a['verified_at']<=$now;
        return ['schema_version'=>$this->genuineDevelopment?'registration-kyc-enrollment.v1':self::SCHEMA,'attempt_id'=>$row['attempt_id'],'intake_id'=>$row['context']['intake_id'],
            'revision'=>$row['context']['revision'],'attempt_version'=>$row['version'],'state'=>$state,
            'synthetic_only'=>!$this->genuineDevelopment&&!$this->localAdvisory,'expires_at'=>$row['expires_at'],'capture_steps'=>$row['steps'],
            'capture_guidance_only'=>!$this->genuineDevelopment,'capture_enabled'=>false,'provider_status'=>$this->genuineDevelopment?'server_coordinated':'not_configured',
            'biometric_assessment'=>$performed?(($a['expires_at']??0)>$now?'server_assessed':'server_assessed_expired'):'not_performed',
            'liveness_assessed'=>$performed,'face_match_assessed'=>$performed||($this->localAdvisory&&isset($a['comparison'])),
            'liveness_score'=>null,'face_match_score'=>null,'biometric_verified'=>$verified,
            'registration_status'=>'pending','automatic_activation'=>false,'manual_outcome'=>$row['review']['outcome']??null];
    }
    private static function shape(array $value,array $allowed):void
    { try{RegistrationIntakePersistenceData::keys($value,$allowed);}catch(Throwable){self::stop('KYC_REQUEST_FIELDS',422);} }
    private static function hex(mixed $v,int $size):string
    { if(!is_string($v)||!preg_match('/^[a-f0-9]{'.$size.'}$/D',$v))self::stop('KYC_IDENTIFIER_INVALID',422);return $v; }
    private static function stop(string $reason,int $status=409):never
    { throw new RegistrationKycException($reason,$status); }
}

<?php
declare(strict_types=1);
require_once __DIR__.'/../kyc/RegistrationKycService.php';
require_once __DIR__.'/LocalAiJobGuard.php';

/** Additive local strategy over the existing encrypted KYC store. Currently
 * synthetic-only: no accepted real profile/consent/deployment authority is supplied.
 * ownedInputs/worker are trusted server ports, never request callbacks. */
final class LocalKycAssessment
{
    public function __construct(private readonly RegistrationKycBoundary $boundary,private readonly RegistrationKycStore $store,
        private readonly Closure $ownedInputs,private readonly Closure $worker,private readonly LocalAiJobGuard $guard,
        private readonly bool $syntheticOnly=true){}
    private function authorize():void
    {
        if($this->syntheticOnly){$this->boundary->assertSyntheticDevelopment();return;}
        if(!$this->boundary instanceof RegistrationKycLocalAdvisoryBoundary)throw new RegistrationKycException('LOCAL_PROCESSING_AUTHORITY_REQUIRED',503);
        $this->boundary->assertLocalProcessingAuthorized();
    }
    public function assess(int $user,array $request):array
    {return $this->complete($user,$this->reserve($user,$request,null));}
    /** Called ONLY by the server multipart coordinator with freshly inspected
     * metadata, never with client-supplied evidence/ownership/scores. Reservation
     * commits before the exclusive encrypted write; an uncertain write is not retried. */
    public function assessUpload(int $user,array $request,array $serverCapture,Closure $persist):array
    {return $this->complete($user,$this->reserve($user,$request,$serverCapture),$persist);}
    private function reserve(int $user,array $request,?array $serverCapture):array
    {
        $this->authorize();
        RegistrationIntakePersistenceData::keys($request,['attempt_id','request_id','challenge_nonce','capture_evidence_id','expected_version']);
        foreach(['attempt_id'=>32,'request_id'=>32,'challenge_nonce'=>64,'capture_evidence_id'=>32]as $k=>$n)RegistrationIntakePersistenceData::hex($request[$k]??null,$n);
        if(!is_int($request['expected_version']??null)||$request['expected_version']<1)throw new RegistrationKycException('LOCAL_VERSION_REQUIRED');
        return $this->store->transaction(function()use($user,$request,$serverCapture):array{
            $r=$this->owned($user,$request['attempt_id']);
            if($r['state']!=='capture_pending'||$r['version']!==$request['expected_version']||$this->boundary->now()>=$r['expires_at'])throw new RegistrationKycException('LOCAL_ATTEMPT_CONSUMED_OR_STALE');
            if(!hash_equals($r['nonce_sha256']??'',hash('sha256',$request['challenge_nonce']))||in_array(hash('sha256',$request['request_id']),$r['request_hashes'],true))throw new RegistrationKycException('LOCAL_REQUEST_REPLAY_OR_NONCE');
            $capture=$serverCapture??$this->boundary->ownedCapture($user,$r['attempt_id'],$request['capture_evidence_id']);
            RegistrationIntakePersistenceData::keys($capture,['evidence_id','attempt_id','user_id','sha256','mime','byte_count','synthetic_only']);
            if(($capture['user_id']??null)!==$user||($capture['attempt_id']??null)!==$r['attempt_id']||($capture['evidence_id']??null)!==$request['capture_evidence_id']||($capture['synthetic_only']??null)!==$this->syntheticOnly)throw new RegistrationKycException('LOCAL_CAPTURE_OWNERSHIP');
            if(!in_array($capture['mime']??null,['image/jpeg','image/png'],true)||!is_int($capture['byte_count']??null)||$capture['byte_count']<1||$capture['byte_count']>4000000)throw new RegistrationKycException('LOCAL_CAPTURE_METADATA');
            RegistrationIntakePersistenceData::hex($capture['sha256']??null,64);
            $v=$r['version'];$r['version']++;$r['state']='provider_creating'; // Existing reserved-work state; no AWS session fabricated.
            $r['nonce_sha256']=null;$r['capture']=$capture;$r['request_hashes'][]=hash('sha256',$request['request_id']);
            $r['events'][]=['type'=>'local_assessment_reserved','actor_id'=>$user,'recorded_at'=>$this->boundary->now()];$this->store->replace($r,$v);return $r;
        });
    }
    private function complete(int $user,array $reserved,?Closure $persist=null):array
    {
        $result=null;$reason='LOCAL_ASSESSMENT_UNCONFIRMED';
        try{
            if($persist!==null)$persist($reserved);
            $result=$this->guard->run($this->syntheticOnly?512:4096,function()use($user,$reserved):array{
                $owned=($this->ownedInputs)($user,$reserved);
                $this->authorize();
                if(!is_array($owned)||($owned['synthetic_only']??null)!==$this->syntheticOnly||($owned['original_document_sha256']??null)!==$reserved['context']['id_evidence_sha256']
                    ||!is_string($owned['document_bytes']??null)||!is_string($owned['selfie_bytes']??null)
                    ||!is_string($owned['normalized_document_sha256']??$owned['original_document_sha256']??null)
                    ||!hash_equals($owned['normalized_document_sha256']??$owned['original_document_sha256'],hash('sha256',$owned['document_bytes']))
                    ||!hash_equals($reserved['capture']['sha256'],hash('sha256',$owned['selfie_bytes']))
                    ||strlen($owned['document_bytes'])<1||strlen($owned['document_bytes'])>4000000||strlen($owned['selfie_bytes'])<1||strlen($owned['selfie_bytes'])>4000000)
                    throw new RegistrationKycException('LOCAL_EVIDENCE_OWNERSHIP');
                $job=['job_id'=>$reserved['attempt_id'],'context_sha256'=>hash('sha256',RegistrationIntakePersistenceData::json($reserved['context'])),
                    'document_sha256'=>hash('sha256',$owned['document_bytes']),'selfie_sha256'=>$reserved['capture']['sha256'],
                    'document_b64'=>base64_encode($owned['document_bytes']),'selfie_b64'=>base64_encode($owned['selfie_bytes']),
                    'portrait_box'=>$owned['portrait_box']??null,'synthetic_only'=>$this->syntheticOnly];
                $v=($this->worker)($job);self::validateResult($v,$job);return $v;
            });$reason='LOCAL_ADVISORY_STAFF_REVIEW_REQUIRED';
        }catch(Throwable){/* No raw errors, bytes, model paths or fabricated score. */}
        return $this->store->transaction(function()use($user,$reserved,$result,$reason):array{
            $r=$this->owned($user,$reserved['attempt_id']);
            if($r['version']!==$reserved['version']||$r['state']!=='provider_creating')throw new RegistrationKycException('LOCAL_ASSESSMENT_RECONCILIATION_REQUIRED');
            $v=$r['version'];$r['version']++;$r['state']='manual_review_required';$r['assessment']=$result;$r['manual_reason']=$reason;
            $r['events'][]=['type'=>'local_assessment_referred_to_staff','actor_id'=>$user,'recorded_at'=>$this->boundary->now()];$this->store->replace($r,$v);
            return ['attempt_id'=>$r['attempt_id'],'version'=>$r['version'],'state'=>$r['state'],'registration_status'=>'pending',
                'automatic_activation'=>false,'biometric_verified'=>false,'comparison_recorded'=>$result!==null,'reason'=>$reason,'synthetic_only'=>$this->syntheticOnly];
        });
    }
    public function cancel(int $user,string $id):array
    {
        RegistrationIntakePersistenceData::hex($id,32);
        return $this->store->transaction(function()use($user,$id):array{
            $r=$this->owned($user,$id);
            if($r['state']!=='capture_pending')throw new RegistrationKycException('LOCAL_RECONCILIATION_REQUIRED');
            $version=$r['version'];$r['version']++;$r['state']='cancelled';$r['nonce_sha256']=null;
            $r['events'][]=['type'=>'local_capture_cancelled','actor_id'=>$user,'recorded_at'=>$this->boundary->now()];
            $this->store->replace($r,$version);
            return ['attempt_id'=>$id,'state'=>'cancelled','registration_status'=>'pending','automatic_activation'=>false,'biometric_verified'=>false,'synthetic_only'=>$this->syntheticOnly];
        });
    }
    private function owned(int $user,string $id):array
    {
        $this->authorize();$r=$this->store->find($id);
        if(!$r||$user<1||$r['user_id']!==$user)throw new RegistrationKycException('LOCAL_ATTEMPT_NOT_FOUND',404);
        $c=$this->boundary->ownedPendingIntake($user,$r['context']['intake_id']);
        if($c!==$r['context']||($c['synthetic_only']??null)!==$this->syntheticOnly||($c['registration_status']??null)!=='pending')throw new RegistrationKycException('LOCAL_CONTEXT_CHANGED');
        foreach(RegistrationKycService::PURPOSES as $p){$n=$this->boundary->notice($p);$ack=$r['consents'][$p]??[];
            if(($ack['affirmative_action']??null)!==true||($ack['notice_version']??null)!==($n['version']??null)||($ack['notice_sha256']??null)!==($n['sha256']??null))throw new RegistrationKycException('LOCAL_CONSENT_CHANGED');}
        return $r;
    }
    public static function validateResult(mixed $v,array $job):void
    {
        if(!is_array($v))throw new RuntimeException('LOCAL_RESULT_INVALID');
        RegistrationIntakePersistenceData::keys($v,['schema','job_id','context_sha256','document_sha256','selfie_sha256','engine','model_hashes','comparison','pad','biometric_verified','automatic_activation','registration_status','synthetic_only']);
        foreach(['job_id','context_sha256','document_sha256','selfie_sha256']as $k)if(($v[$k]??null)!==$job[$k])throw new RuntimeException('LOCAL_RESULT_BINDING');
        if(!is_bool($job['synthetic_only']??null)||($v['schema']??null)!=='oroconnect.local-assessment.v1'||($v['engine']??null)!=='opencv-yunet-sface'||($v['synthetic_only']??null)!==$job['synthetic_only']||($v['biometric_verified']??null)!==false||($v['automatic_activation']??null)!==false||($v['registration_status']??null)!=='pending')throw new RuntimeException('LOCAL_RESULT_PRIVILEGED');
        $c=$v['comparison']??[];RegistrationIntakePersistenceData::keys($c,['metric','value','calibrated']);
        if(($c['metric']??null)!=='cosine_similarity'||($c['calibrated']??null)!==false||(!is_int($c['value']??null)&&!is_float($c['value']??null))||!is_finite((float)$c['value'])||$c['value']< -1||$c['value']>1)throw new RuntimeException('LOCAL_RESULT_SCORE');
        RegistrationIntakePersistenceData::keys($v['model_hashes']??[],['yunet','sface']);foreach(['yunet','sface']as $k)RegistrationIntakePersistenceData::hex($v['model_hashes'][$k]??null,64);
        if(($v['pad']??null)!==['status'=>'not_performed','reason'=>'validated_pad_model_not_configured'])throw new RuntimeException('LOCAL_PAD_NOT_VALIDATED');
    }
}

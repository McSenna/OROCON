<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycProvider.php';
require_once __DIR__.'/RegistrationKycVerificationPolicy.php';

/** New server adapter MUST resolve the ID portrait through B2 and the extractor,
 * not request bytes. Current implementation is synthetic tests only. */
interface RegistrationKycAssessmentBoundary extends RegistrationKycBoundary
{
    public function ownedPortrait(int $userId,array $context):array;
    public function authorizeProviderProcessing(int $userId,array $context):void;
}
interface RegistrationKycGenuineDevelopmentBoundary extends RegistrationKycAssessmentBoundary
{
    /** Separate recorded approval of REAL biometric development/provider charges.
     * No implementation or approval is supplied by this package. */
    public function assertGenuineDevelopmentAuthorized():void;
    public function genuineProfileApproved(string $idType,string $profileId):bool;
}

/** Unwired coordinator; defaults to synthetic-only and reuses existing store/CAS.
 * Reserves each external operation BEFORE dispatch, outside DB transactions.
 * Failure/unknown dispatch is terminal manual review, never retry/activation.
 * Production policy thresholds are deliberately unset. Scores are private and
 * never returned to mobile or used as proof of identity in this development lab. */
final class RegistrationKycAssessment
{
    public function __construct(private readonly ?RegistrationKycAssessmentBoundary $boundary=null,
        private readonly ?RegistrationKycStore $store=null,private readonly ?RegistrationKycProvider $provider=null,
        private readonly bool $genuineDevelopment=false,private readonly ?RegistrationKycVerificationPolicy $policy=null){}

    public function start(int $userId,string $attemptId):array
    {
        $this->enabled();
        $row=$this->tx(function()use($userId,$attemptId){
            $r=$this->owned($userId,$attemptId);
            if($r['state']!=='capture_pending')throw new RegistrationKycException('KYC_PROVIDER_ATTEMPT_CONSUMED');
            $this->boundary->authorizeProviderProcessing($userId,$r['context']);
            return $this->save($r,'provider_creating','provider_create_reserved');
        });
        try{
            $result=$this->provider->create(hash('sha256','kyc-session:'.$row['attempt_id']));
            $session=$result['SessionId']??null;
            if(!is_string($session)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$session))
                throw new RegistrationKycException('KYC_PROVIDER_SESSION_INVALID');
            return $this->tx(function()use($userId,$attemptId,$row,$session){
                $r=$this->owned($userId,$attemptId);
                if($r['version']!==$row['version']||$r['state']!=='provider_creating')throw new RegistrationKycException('KYC_STALE_ATTEMPT');
                $r['provider_session_id']=$session;$r['nonce_sha256']=null;
                $r=$this->save($r,'provider_capture_pending','provider_session_bound');
                return $this->view($r)+['provider_session_id'=>$session,
                    'provider_region'=>$this->provider instanceof AwsRekognitionKycProvider?$this->provider->region():null];
            });
        }catch(Throwable $e){return $this->manual($attemptId,$row['version'],$e);}
    }

    public function assess(int $userId,string $attemptId):array
    {
        $this->enabled();
        $row=$this->tx(function()use($userId,$attemptId){
            $r=$this->owned($userId,$attemptId);
            if($r['state']!=='provider_capture_pending')throw new RegistrationKycException('KYC_PROVIDER_ATTEMPT_CONSUMED');
            $this->boundary->authorizeProviderProcessing($userId,$r['context']);
            return $this->save($r,'provider_processing','provider_assessment_reserved');
        });
        try{
            $portrait=$this->boundary->ownedPortrait($userId,$row['context']);
            if(($portrait['source_evidence_id']??null)!==$row['context']['id_evidence_id']
                ||($portrait['source_sha256']??null)!==$row['context']['id_evidence_sha256']
                ||($portrait['synthetic_only']??null)!==!$this->genuineDevelopment)
                throw new RegistrationKycException('KYC_PORTRAIT_OWNERSHIP',404);
            $id=self::image($portrait['bytes']??null);
            if(($portrait['sha256']??null)!==hash('sha256',$id))throw new RegistrationKycException('KYC_PORTRAIT_DIGEST');
            // Two single-face checks prevent CompareFaces silently picking the largest.
            $this->assertProcessing($userId,$attemptId,$row['version']);
            $result=$this->provider->results($row['provider_session_id']);
            if(($result['SessionId']??null)!==$row['provider_session_id'])throw new RegistrationKycException('KYC_PROVIDER_SESSION_MISMATCH');
            if(($result['Status']??null)!=='SUCCEEDED')throw new RegistrationKycException('KYC_PROVIDER_NOT_SUCCEEDED');
            $live=self::score($result['Confidence']??null);
            $ref=self::image($result['ReferenceImage']['Bytes']??null);
            foreach([$id,$ref] as $image){
                $this->assertProcessing($userId,$attemptId,$row['version']);
                $detected=$this->provider->faces($image)['FaceDetails']??null;
                if(!is_array($detected)||count($detected)!==1||!is_array($detected[0]??null))
                    throw new RegistrationKycException('KYC_SINGLE_FACE_REQUIRED');
                self::score($detected[0]['Confidence']??null);
            }
            $this->assertProcessing($userId,$attemptId,$row['version']);
            $comparison=$this->provider->compare($id,$ref);$matches=$comparison['FaceMatches']??null;
            if(!is_array($matches)||count($matches)!==1||($comparison['UnmatchedFaces']??null)!==[])
                throw new RegistrationKycException('KYC_COMPARISON_UNCERTAIN');
            $similarity=self::score($matches[0]['Similarity']??null);
            // Recheck current ownership/revision/consents/expiry AFTER slow provider work.
            return $this->tx(function()use($userId,$attemptId,$row,$live,$similarity){
                $r=$this->owned($userId,$attemptId);
                $this->boundary->authorizeProviderProcessing($userId,$r['context']);
                if($r['version']!==$row['version']||$r['state']!=='provider_processing')throw new RegistrationKycException('KYC_STALE_ATTEMPT');
                $passed=$this->genuineDevelopment&&$this->policy->comparisonPasses($live,$similarity);
                $r['assessment']=['source'=>$this->genuineDevelopment?'aws_server_api':'mocked_test_transport',
                    'session_sha256'=>hash('sha256',$r['provider_session_id']),
                    'liveness_confidence'=>$live,'face_similarity'=>$similarity,'synthetic_only'=>!$this->genuineDevelopment,
                    'policy_version'=>$this->policy?->version(),'thresholds_validated'=>$passed,'biometric_verified'=>$passed,
                    'verified_at'=>$this->boundary->now(),'expires_at'=>$r['expires_at']];
                $r['manual_reason']=$passed?'KYC_OTHER_ELIGIBILITY_REQUIREMENTS_PENDING':'KYC_POLICY_UNVALIDATED_OR_COMPARISON_UNCERTAIN';
                // Even a genuine calibrated result does NOT activate the account.
                return $this->view($this->save($r,$passed?'assessment_complete':'manual_review_required','provider_response_evaluated_not_identity_approval'));
            });
        }catch(Throwable $e){return $this->manual($attemptId,$row['version'],$e);}
    }

    private function enabled():void
    {
        if($this->boundary===null||$this->store===null||$this->provider===null)
            throw new RegistrationKycException('KYC_PROVIDER_INTEGRATION_DISABLED',503);
        if(!$this->genuineDevelopment){$this->boundary->assertSyntheticDevelopment();return;}
        if(!$this->boundary instanceof RegistrationKycGenuineDevelopmentBoundary
            ||!$this->provider instanceof AwsRekognitionKycProvider||$this->policy===null)
            throw new RegistrationKycException('KYC_GENUINE_ADAPTER_REQUIRED',503);
        $this->boundary->assertGenuineDevelopmentAuthorized();$this->policy->assertGenuineProcessingApproved();
        if($this->policy->approvedRegion()!==$this->provider->region())throw new RegistrationKycException('KYC_PROVIDER_REGION_NOT_APPROVED',503);
    }
    private function tx(callable $work):mixed
    {try{return $this->store->transaction($work);}catch(RegistrationKycException $e){throw $e;}
        catch(Throwable){throw new RegistrationKycException('KYC_STORAGE_UNCONFIRMED',503);}}
    private function assertProcessing(int $userId,string $id,int $version):void
    {
        $this->tx(function()use($userId,$id,$version){
            $r=$this->owned($userId,$id);
            if($r['version']!==$version||$r['state']!=='provider_processing')throw new RegistrationKycException('KYC_STALE_ATTEMPT');
            $this->boundary->authorizeProviderProcessing($userId,$r['context']);
        });
    }
    private function owned(int $userId,string $id):array
    {
        if($userId<1||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new RegistrationKycException('KYC_ATTEMPT_NOT_FOUND',404);
        $r=$this->store->find($id);
        if($r===null||$r['user_id']!==$userId)throw new RegistrationKycException('KYC_ATTEMPT_NOT_FOUND',404);
        $c=$this->boundary->ownedPendingIntake($userId,$r['context']['intake_id']);
        if($c!==$r['context']||($c['synthetic_only']??null)!==!$this->genuineDevelopment||($c['registration_status']??null)!=='pending'
            ||($c['workflow_state']??null)!=='awaiting_biometrics')throw new RegistrationKycException('KYC_STALE_INTAKE');
        $profileApproved=$this->genuineDevelopment
            ? $this->boundary->genuineProfileApproved($c['id_type'],$c['profile_id'])
            : in_array([$c['id_type'],$c['profile_id']],[['national_id','synthetic-national-front'],['drivers_license','synthetic-driver-front']],true);
        if(!$profileApproved)
            throw new RegistrationKycException('KYC_PROFILE_NOT_APPROVED',503);
        $now=$this->boundary->now();
        if($now<$r['created_at']||$now>=$r['expires_at'])throw new RegistrationKycException('KYC_CHALLENGE_EXPIRED');
        foreach(RegistrationKycService::PURPOSES as $p){$n=$this->boundary->notice($p);$receipt=$r['consents'][$p];
            if(($receipt['affirmative_action']??null)!==true||($n['version']??null)!==$receipt['notice_version']
                ||($n['sha256']??null)!==$receipt['notice_sha256'])throw new RegistrationKycException('KYC_NOTICE_CHANGED',403);}
        return $r;
    }
    private function save(array $r,string $state,string $event):array
    {
        $version=$r['version'];$r['version']++;$r['state']=$state;
        $r['events'][]=['type'=>$event,'actor_id'=>$r['user_id'],'recorded_at'=>$this->boundary->now()];
        $this->store->replace($r,$version);return $r;
    }
    private function manual(string $id,int $version,Throwable $error):array
    {
        // Never leak provider response/exception messages, paths, bytes or credentials.
        $safe=['KYC_PROVIDER_UNAVAILABLE','KYC_PROVIDER_SESSION_INVALID','KYC_PROVIDER_SESSION_MISMATCH',
            'KYC_PROVIDER_NOT_SUCCEEDED','KYC_SINGLE_FACE_REQUIRED','KYC_COMPARISON_UNCERTAIN',
            'KYC_PROVIDER_SCORE_INVALID','KYC_PROVIDER_IMAGE_INVALID','KYC_PORTRAIT_OWNERSHIP',
            'KYC_PORTRAIT_DIGEST','KYC_CHALLENGE_EXPIRED','KYC_STALE_INTAKE','KYC_NOTICE_CHANGED'];
        $reason=$error instanceof RegistrationKycException&&in_array($error->reason,$safe,true)?$error->reason:'KYC_PROVIDER_UNCONFIRMED';
        return $this->tx(function()use($id,$version,$reason){
            $r=$this->store->find($id);
            if($r===null||$r['version']!==$version)throw new RegistrationKycException('KYC_STORAGE_UNCONFIRMED',503);
            $r['manual_reason']=$reason;$r['nonce_sha256']=null;
            return $this->view($this->save($r,'manual_review_required','provider_failure_manual_review'));
        });
    }
    private static function score(mixed $value):float
    {if((!is_int($value)&&!is_float($value))||!is_finite((float)$value)||$value<0||$value>100)
        throw new RegistrationKycException('KYC_PROVIDER_SCORE_INVALID');return (float)$value;}
    private static function image(#[SensitiveParameter] mixed $bytes):string
    {
        if(!is_string($bytes)||strlen($bytes)<1||strlen($bytes)>4000000||!class_exists('finfo')||!function_exists('imagecreatefromstring'))
            throw new RegistrationKycException('KYC_PROVIDER_IMAGE_INVALID');
        $i=@getimagesizefromstring($bytes);
        if($i===false||$i[0]<1||$i[1]<1||$i[0]>2400||$i[1]>2400
            ||!in_array((new finfo(FILEINFO_MIME_TYPE))->buffer($bytes),['image/png','image/jpeg'],true))
            throw new RegistrationKycException('KYC_PROVIDER_IMAGE_INVALID');
        $decoded=@imagecreatefromstring($bytes);
        if($decoded===false)throw new RegistrationKycException('KYC_PROVIDER_IMAGE_INVALID');
        imagedestroy($decoded);return $bytes;
    }
    private function view(array $r):array
    {return ['schema_version'=>'registration-kyc-provider-development.v1','attempt_id'=>$r['attempt_id'],
        'intake_id'=>$r['context']['intake_id'],'revision'=>$r['context']['revision'],'attempt_version'=>$r['version'],
        'state'=>$r['state'],'reason'=>$r['manual_reason']??null,'expires_at'=>$r['expires_at'],
        'synthetic_only'=>!$this->genuineDevelopment,'biometric_verified'=>$r['assessment']['biometric_verified']??false,
        'automatic_activation'=>false,'registration_status'=>'pending'];}

    /** Cancellation is a terminal server-owned transition, never a success flag.
     * A running/ambiguous dispatch requires manual reconciliation, not replay. */
    public function cancel(int $userId,string $attemptId):array
    {
        $this->enabled();return $this->tx(function()use($userId,$attemptId){
            $r=$this->owned($userId,$attemptId);
            if(!in_array($r['state'],['capture_pending','provider_capture_pending'],true))throw new RegistrationKycException('KYC_PROVIDER_ATTEMPT_CONSUMED');
            $r['nonce_sha256']=null;$r['manual_reason']='KYC_CAPTURE_CANCELLED';
            return $this->view($this->save($r,'cancelled','capture_cancelled_not_verified'));
        });
    }
}

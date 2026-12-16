<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycAssessment.php';

/** Optional REAL STS adapter. No constructor/factory called by public routes.
 * Secrets returned transiently to the native caller, never persisted in attempts,
 * logs, Intent extras or evidence. Long-lived signing credentials stay on server.
 */
final class AwsKycTemporaryCredentials
{
    private function __construct(private readonly object $client,private readonly string $roleArn,private readonly ?Closure $beforeDispatch=null){}
    public static function forApprovedRole(string $region,string $roleArn,?Closure $beforeDispatch=null):self
    {
        if(!class_exists('Aws\\Sts\\StsClient')||!preg_match('/^[a-z]{2}-[a-z]+-[1-9]$/D',$region)
            ||!preg_match('~^arn:aws:iam::[0-9]{12}:role/[A-Za-z0-9_/+=,.@-]{1,128}$~D',$roleArn))
            throw new RegistrationKycException('KYC_TEMPORARY_CREDENTIALS_DISABLED',503);
        $class='Aws\\Sts\\StsClient';return new self(new $class(['version'=>'2011-06-15','region'=>$region,
            'retries'=>0,'http'=>['verify'=>true,'connect_timeout'=>3,'timeout'=>10]]),$roleArn,$beforeDispatch);
    }
    public function issue(string $attemptId,int $providerDeadline):array
    {
        RegistrationIntakePersistenceData::hex($attemptId,32);
        if($providerDeadline<=time()||$providerDeadline>time()+180)throw new RegistrationKycException('KYC_CHALLENGE_EXPIRED');
        try{
            if($this->beforeDispatch!==null)($this->beforeDispatch)('assumeRole');
            $r=$this->client->assumeRole(['RoleArn'=>$this->roleArn,'RoleSessionName'=>'kyc-'.$attemptId,'DurationSeconds'=>900,
                'Policy'=>json_encode(['Version'=>'2012-10-17','Statement'=>[['Effect'=>'Allow',
                    'Action'=>'rekognition:StartFaceLivenessSession','Resource'=>'*',
                    'Condition'=>['DateLessThan'=>['aws:CurrentTime'=>gmdate('Y-m-d\TH:i:s\Z',$providerDeadline)]]]]],JSON_THROW_ON_ERROR)])->toArray();
            $c=$r['Credentials'];$expires=$c['Expiration'] instanceof DateTimeInterface?$c['Expiration']->getTimestamp():0;
            if(!is_string($c['AccessKeyId']??null)||!str_starts_with($c['AccessKeyId'],'ASIA')||strlen($c['AccessKeyId'])>128
                ||!is_string($c['SecretAccessKey']??null)||strlen($c['SecretAccessKey'])!==40
                ||!is_string($c['SessionToken']??null)||strlen($c['SessionToken'])<1||strlen($c['SessionToken'])>4096||$expires<=$providerDeadline)
                throw new RuntimeException();
            return ['access_key_id'=>$c['AccessKeyId'],'secret_access_key'=>$c['SecretAccessKey'],'session_token'=>$c['SessionToken'],'expires_at'=>$expires];
        }catch(Throwable){throw new RegistrationKycException('KYC_CREDENTIAL_ISSUANCE_UNCONFIRMED',503);}
    }
}

/** Composition for a future AUTHENTICATED + CSRF-protected development transport.
 * No route is enabled here. Native callbacks cannot supply result/score/ownership.
 * One durable credential reservation per attempt; never reissue on response loss.
 */
final class RegistrationKycNativeSessionBroker
{
    public function __construct(private readonly ?RegistrationKycAssessment $assessment=null,
        private readonly ?RegistrationKycStore $store=null,private readonly ?RegistrationKycGenuineDevelopmentBoundary $boundary=null,
        private readonly ?AwsKycTemporaryCredentials $issuer=null,private readonly ?RegistrationKycVerificationPolicy $policy=null){}
    public function create(int $userId,string $attemptId):array
    {
        if(!$this->assessment||!$this->store||!$this->boundary||!$this->issuer||!$this->policy)
            throw new RegistrationKycException('KYC_NATIVE_SESSION_BROKER_DISABLED',503);
        $this->boundary->assertGenuineDevelopmentAuthorized();$this->policy->assertGenuineProcessingApproved();
        $start=$this->assessment->start($userId,$attemptId);
        if($start['state']!=='provider_capture_pending'||!is_string($start['provider_region']??null))throw new RegistrationKycException('KYC_PROVIDER_SESSION_UNAVAILABLE');
        $reserved=$this->store->transaction(function()use($userId,$attemptId){
            $r=$this->store->find($attemptId);
            if(!$r||$r['user_id']!==$userId||$r['state']!=='provider_capture_pending')throw new RegistrationKycException('KYC_ATTEMPT_NOT_FOUND',404);
            foreach($r['events'] as $e)if($e['type']==='native_credentials_issuance_reserved')throw new RegistrationKycException('KYC_CREDENTIALS_ALREADY_RESERVED');
            $this->boundary->authorizeProviderProcessing($userId,$r['context']);$v=$r['version'];$r['version']++;
            $r['events'][]=['type'=>'native_credentials_issuance_reserved','actor_id'=>$userId,'recorded_at'=>$this->boundary->now()];
            $this->store->replace($r,$v);return $r;
        });
        try{
            $credentials=$this->issuer->issue($attemptId,$reserved['expires_at']);
            $this->boundary->authorizeProviderProcessing($userId,$reserved['context']);
            if($this->boundary->now()>=$reserved['expires_at'])throw new RegistrationKycException('KYC_CHALLENGE_EXPIRED');
            return ['attempt_id'=>$attemptId,'session_id'=>$start['provider_session_id'],'region'=>$start['provider_region'],
                'expires_at'=>$reserved['expires_at'],'credentials'=>$credentials];
        }catch(Throwable){
            try{$this->assessment->cancel($userId,$attemptId);}catch(Throwable){}
            throw new RegistrationKycException('KYC_NATIVE_SESSION_UNCONFIRMED',503);
        }
    }
}

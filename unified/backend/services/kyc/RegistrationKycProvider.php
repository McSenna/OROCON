<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycService.php';
require_once __DIR__.'/RegistrationProviderStorage.php';

/** Server-only SDK boundary. There is no client-supplied result/score endpoint. */
interface RegistrationKycProvider
{
    public function create(string $idempotencyToken):array;
    public function results(string $sessionId):array;
    public function faces(#[SensitiveParameter] string $image):array;
    public function compare(#[SensitiveParameter] string $portrait,#[SensitiveParameter] string $reference):array;
}

/** Optional REAL AWS SDK adapter, not a biometric simulator. Runtime credentials
 * are NOT configured. No factory is called by any route.
 * Server IAM must allow only these APIs. Server signing credentials never reach
 * Android. A future native client needs separately scoped, short-lived permission
 * to StartFaceLivenessSession, not access to server result/comparison operations.
 * No arbitrary URL, S3 input, webhook, client score, TLS bypass or automatic retry. */
final class AwsRekognitionKycProvider implements RegistrationKycProvider
{
    private function __construct(private readonly object $client,private readonly ?Closure $beforeDispatch=null){}
    public function region():string{return $this->client->getRegion();}
    public static function forApprovedServerDeployment(string $region,?Closure $beforeDispatch=null):self
    {
        if(!preg_match('/^[a-z]{2}-[a-z]+-[1-9]$/D',$region)||!class_exists('Aws\\Rekognition\\RekognitionClient'))
            throw new RegistrationKycException('KYC_PROVIDER_SDK_UNAVAILABLE',503);
        $class='Aws\\Rekognition\\RekognitionClient';
        return new self(new $class(['version'=>'2016-06-27','region'=>$region,'retries'=>0,
            'http'=>['connect_timeout'=>3,'timeout'=>10,'verify'=>true]]),$beforeDispatch);
    }
    public function create(string $idempotencyToken):array
    {return $this->call('createFaceLivenessSession',['ClientRequestToken'=>$idempotencyToken,
        'Settings'=>['AuditImagesLimit'=>0]]);}
    public function results(string $sessionId):array
    {return RegistrationProviderStorage::result($this->call('getFaceLivenessSessionResults',['SessionId'=>$sessionId]));}
    public function faces(#[SensitiveParameter] string $image):array
    {return $this->call('detectFaces',['Image'=>['Bytes'=>$image],'Attributes'=>['DEFAULT']]);}
    public function compare(#[SensitiveParameter] string $portrait,#[SensitiveParameter] string $reference):array
    {
        // Zero is an output inclusion filter, NOT an acceptance threshold.
        return $this->call('compareFaces',['SourceImage'=>['Bytes'=>$portrait],'TargetImage'=>['Bytes'=>$reference],
            'SimilarityThreshold'=>0,'QualityFilter'=>'NONE']);
    }
    private function call(string $method,#[SensitiveParameter] array $args):array
    {
        if($this->beforeDispatch!==null)($this->beforeDispatch)($method);
        try{return $this->client->$method($args)->toArray();}
        catch(Throwable){throw new RegistrationKycException('KYC_PROVIDER_UNAVAILABLE',503);}
    }
}

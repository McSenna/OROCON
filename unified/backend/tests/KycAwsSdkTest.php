<?php
declare(strict_types=1);
// Read the already isolated, pinned provider SDK; backend/vendor is the legacy
// application vendor tree and does not contain AWS. No install/live transport.
require_once __DIR__.'/../../../provider-sdk-recovery/vendor/autoload.php';
require_once __DIR__.'/../services/kyc/RegistrationKycNativeSessionBroker.php';
$checks=0;$fail=[];$operations=[];$responses=[];
$assert=function(bool $v,string $n)use(&$checks,&$fail){$checks++;if(!$v)$fail[]=$n;};
foreach(['Aws\\Rekognition\\RekognitionClient','Aws\\Sts\\StsClient'] as $c)$assert(class_exists($c),'official SDK class autoload');
$handler=function($request,array $options)use(&$operations,&$responses,$assert){
    $target=$request->getHeaderLine('X-Amz-Target');$operation=substr($target,strrpos($target,'.')+1);$operations[]=$operation;
    $body=json_decode((string)$request->getBody(),true,16,JSON_THROW_ON_ERROR);
    if($operation==='CreateFaceLivenessSession')$assert($body['Settings']['AuditImagesLimit']===0,'no audit image request');
    if($operation==='CompareFaces')$assert($body['SimilarityThreshold']===0&&$body['QualityFilter']==='NONE','filter is not an approval threshold');
    return new GuzzleHttp\Promise\FulfilledPromise(new GuzzleHttp\Psr7\Response(200,['Content-Type'=>'application/x-amz-json-1.1'],json_encode(array_shift($responses),JSON_THROW_ON_ERROR)));
};
$client=new Aws\Rekognition\RekognitionClient(['version'=>'2016-06-27','region'=>'us-east-1','credentials'=>false,'retries'=>0,'http_handler'=>$handler]);
$reflection=new ReflectionClass(AwsRekognitionKycProvider::class);$adapter=$reflection->newInstanceWithoutConstructor();$reflection->getConstructor()->invoke($adapter,$client);
$session='12345678-1234-1234-1234-123456789abc';$responses=[['SessionId'=>$session],['SessionId'=>$session,'Status'=>'SUCCEEDED','Confidence'=>99,'ReferenceImage'=>['Bytes'=>base64_encode('SYNTHETIC-NOT-A-FACE')]],['FaceDetails'=>[['Confidence'=>99]]],['FaceMatches'=>[['Similarity'=>99]],'UnmatchedFaces'=>[]]];
$assert($adapter->region()==='us-east-1','region from actual SDK');$assert($adapter->create(str_repeat('a',64))['SessionId']===$session,'real SDK create serialization');
$assert($adapter->results($session)['ReferenceImage']['Bytes']==='SYNTHETIC-NOT-A-FACE','SDK decodes blob without exposing image');
$assert(count($adapter->faces('SYNTHETIC-NOT-A-FACE')['FaceDetails'])===1,'real SDK DetectFaces serialization');
$assert($adapter->compare('SYNTHETIC-NOT-A-FACE','SYNTHETIC-NOT-A-FACE')['FaceMatches'][0]['Similarity']===99,'real SDK compare serialization only');
$assert(count($operations)===4&&$responses===[],'four intercepted requests; no network handler');
echo json_encode(['suite'=>'Official AWS SDK offline HTTP serialization','checks'=>$checks,'failures'=>$fail,'operations'=>$operations,'real_sdk'=>true,'network_calls'=>0,'genuine_biometric_verification'=>'NOT TESTED','approval_authorized'=>false],JSON_PRETTY_PRINT).PHP_EOL;exit($fail?1:0);

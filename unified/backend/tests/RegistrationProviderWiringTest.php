<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../../../provider-sdk-recovery/vendor/autoload.php';
require_once __DIR__.'/../services/kyc/RegistrationKycNativeSessionBroker.php';
$checks=0;$check=function($v)use(&$checks){$checks++;if(!$v)throw new RuntimeException('Synthetic SDK wiring assertion.');};
$wire=0;$reservations=[];$deny=false;
$before=function(string $method)use(&$reservations,&$deny){if($deny)throw new RegistrationKycException('KYC_TRIAL_LIMIT_REACHED',503);$reservations[]=$method;};
$session='12345678-1234-1234-1234-123456789abc';
$handler=function($request,array $options)use(&$wire,$session,$check){
    $wire++;$check($request->getUri()->getScheme()==='https');
    $check(($options['verify']??null)===true);
    return new GuzzleHttp\Promise\FulfilledPromise(new GuzzleHttp\Psr7\Response(200,['Content-Type'=>'application/x-amz-json-1.1'],json_encode(['SessionId'=>$session])));
};
$client=new Aws\Rekognition\RekognitionClient(['version'=>'2016-06-27','region'=>'ap-northeast-1','credentials'=>false,'retries'=>0,
    'http'=>['verify'=>true],'http_handler'=>$handler]);
$r=new ReflectionClass(AwsRekognitionKycProvider::class);$provider=$r->newInstanceWithoutConstructor();$r->getConstructor()->invoke($provider,$client,$before);
$check($provider->create(str_repeat('a',64))['SessionId']===$session);$check($reservations===['createFaceLivenessSession']&&$wire===1);
$deny=true;$blocked=false;try{$provider->create(str_repeat('a',64));}catch(RegistrationKycException $e){$blocked=$e->reason==='KYC_TRIAL_LIMIT_REACHED';}$check($blocked&&$wire===1);
$stsWire=0;$expiration=time()+900;$deadline=time()+120;$capturedPolicy=null;
$stsHandler=function($request,array $options)use(&$stsWire,&$capturedPolicy,$expiration,$check){
    $stsWire++;parse_str((string)$request->getBody(),$fields);$capturedPolicy=json_decode($fields['Policy'],true);
    $check($request->getUri()->getScheme()==='https'&&($options['verify']??null)===true);
    $xml='<AssumeRoleResponse xmlns="https://sts.amazonaws.com/doc/2011-06-15/"><AssumeRoleResult><Credentials><AccessKeyId>ASIAFICTIONALTESTONLY</AccessKeyId><SecretAccessKey>'.str_repeat('S',40).'</SecretAccessKey><SessionToken>FICTIONAL-TEST-TOKEN-NOT-CREDENTIALS</SessionToken><Expiration>'.gmdate('Y-m-d\TH:i:s\Z',$expiration).'</Expiration></Credentials></AssumeRoleResult></AssumeRoleResponse>';
    return new GuzzleHttp\Promise\FulfilledPromise(new GuzzleHttp\Psr7\Response(200,['Content-Type'=>'text/xml'],$xml));
};
$sts=new Aws\Sts\StsClient(['version'=>'2011-06-15','region'=>'ap-northeast-1','credentials'=>false,'retries'=>0,'http'=>['verify'=>true],'http_handler'=>$stsHandler]);
$r=new ReflectionClass(AwsKycTemporaryCredentials::class);$issuer=$r->newInstanceWithoutConstructor();$r->getConstructor()->invoke($issuer,$sts,'arn:aws:iam::123456789012:role/FICTIONAL',$before);
$deny=false;$v=$issuer->issue(str_repeat('a',32),$deadline);$check($v['expires_at']===$expiration);unset($v);
$check($capturedPolicy['Statement'][0]['Action']==='rekognition:StartFaceLivenessSession');
$check($capturedPolicy['Statement'][0]['Condition']['DateLessThan']['aws:CurrentTime']===gmdate('Y-m-d\TH:i:s\Z',$deadline));
$check(!str_contains(json_encode($capturedPolicy),'GetFaceLivenessSessionResults')&&!str_contains(json_encode($capturedPolicy),'CompareFaces'));
$deny=true;$blocked=false;try{$issuer->issue(str_repeat('b',32),$deadline);}catch(RegistrationKycException){$blocked=true;}$check($blocked&&$stsWire===1);
echo json_encode(['status'=>'PASS','checks'=>$checks,'official_sdk'=>true,'intercepted_http_requests'=>$wire+$stsWire,
    'network_calls'=>0,'credentials_disclosed'=>false,'genuine_biometric_acceptance'=>'NOT TESTED']),PHP_EOL;

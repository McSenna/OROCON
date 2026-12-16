<?php
declare(strict_types=1);

// Pure offline preparation: real installed SDK, credentials disabled, every HTTP
// request intercepted. No database, credential resolution, IAM or paid operation.
if (PHP_SAPI !== 'cli') exit(2);
require_once __DIR__.'/../../../provider-sdk-recovery/vendor/autoload.php';
require_once __DIR__.'/../services/ServiceAssistantRuntime.php';

$checks=0;
$assert=static function(bool $condition,string $label)use(&$checks):void{
    $checks++;
    if(!$condition)throw new RuntimeException('OFFLINE_CHECK_FAILED:'.$label);
};
$captured=[];$interceptions=0;$httpStatus=200;$stop='end_turn';
$text='{"explanation":"Use the appointment screen to view available dates.","source_indexes":[0]}';
$handler=static function($request,array $options)use(&$captured,&$interceptions,&$httpStatus,&$stop,&$text,$assert){
    $interceptions++;
    $assert($request->getMethod()==='POST','SDK Converse method');
    $assert($request->getUri()->getScheme()==='https'&&$request->getUri()->getHost()==='bedrock-runtime.us-east-1.amazonaws.com','fixed SDK TLS endpoint');
    $assert(rawurldecode($request->getUri()->getPath())==='/model/amazon.nova-micro-v1:0/converse','exact model route');
    $assert(!$request->hasHeader('Authorization'),'credentials false prevents signing/credential lookup');
    $captured=json_decode((string)$request->getBody(),true,16,JSON_THROW_ON_ERROR);
    $body=$httpStatus===200?[
        'stopReason'=>$stop,
        'output'=>['message'=>['role'=>'assistant','content'=>[['text'=>$text]]]],
        'usage'=>['inputTokens'=>100,'outputTokens'=>20,'totalTokens'=>120],
        'metrics'=>['latencyMs'=>1]
    ]:['message'=>'SYNTHETIC PROVIDER FAILURE'];
    return new GuzzleHttp\Promise\FulfilledPromise(new GuzzleHttp\Psr7\Response(
        $httpStatus,['content-type'=>'application/json','x-amzn-errortype'=>'ThrottlingException'],json_encode($body,JSON_THROW_ON_ERROR)
    ));
};
$client=new Aws\BedrockRuntime\BedrockRuntimeClient([
    'version'=>'latest','region'=>'us-east-1','credentials'=>false,'retries'=>0,
    'http_handler'=>$handler,'http'=>['verify'=>true,'connect_timeout'=>3,'timeout'=>10]
]);
$assert(class_exists(Aws\BedrockRuntime\BedrockRuntimeClient::class),'already installed official SDK');
$provider=static fn(array $public):array=>ServiceAssistantRuntime::converse($client,'amazon.nova-micro-v1:0',$public);
$bot=new ServiceAssistant([],null,null,[],$provider);
$answer=$bot->chat('appointment PLEASE-DO-NOT-FORWARD-RAW-TEXT',static fn()=>null);
$assert($answer['provider_used']===true&&$answer['mode']==='ai_grounded_conversation','real SDK plus synthetic transport reaches AI contract');
$assert($captured['inferenceConfig']===['maxTokens'=>768,'temperature'=>0],'current conversational token ceiling');
$assert(!isset($captured['toolConfig'])&&!isset($captured['requestMetadata']),'no executable tools or user metadata');
$assert(count($captured['messages'])===1,'no conversation history');
$public=json_decode($captured['messages'][0]['content'][0]['text'],true,12,JSON_THROW_ON_ERROR);
$assert(array_keys($public)===['request','facts']&&array_keys($public['request'])===['topics','intent','language'],'finite public envelope');
$assert($public['request']['topics']===['appointments'],'server-derived topic');
$assert(!str_contains(json_encode($captured),'PLEASE-DO-NOT-FORWARD-RAW-TEXT'),'raw prompt marker excluded');
$assert(str_contains($answer['answer'],'Current source details:'),'server source details appended');

foreach(['appointment person@example.invalid','appointment OTP 123456','appointment my name is Fictional Resident']as $question){
    $before=$interceptions;
    $blocked=$bot->chat($question,static fn()=>throw new RuntimeException('NO_PRIVATE_LOOKUP'));
    $assert($blocked['mode']==='privacy_blocked'&&$interceptions===$before,'sensitive input cannot reach SDK');
}
$httpStatus=429;$before=$interceptions;
$fallback=$bot->chat('appointment',static fn()=>null);
$assert($interceptions===$before+1,'one intercepted request, no SDK retry');
$assert(!$fallback['provider_used']&&$fallback['mode']==='approved_guide','throttling is honest local fallback');
$assert(!str_contains($fallback['answer'],'SYNTHETIC PROVIDER FAILURE'),'provider error not disclosed');
$httpStatus=200;
foreach([
    '{"explanation":"one","explanation":"two","source_indexes":[0]}',
    '{"explanation":"Use this page","source_indexes":[999]}',
    '{"explanation":"Visit https://untrusted.invalid","source_indexes":[0]}',
    '{"explanation":"The fee is 987654321","source_indexes":[0]}',
    str_repeat('x',8193)
]as $bad){
    $text=$bad;$fallback=$bot->chat('appointment',static fn()=>null);
    $assert(!$fallback['provider_used']&&$fallback['mode']==='approved_guide','bad provider output rejected');
}
$stop='max_tokens';$text='{"explanation":"Use appointment screen","source_indexes":[0]}';
$assert(!$bot->chat('appointment',static fn()=>null)['provider_used'],'truncated generation is not success');

$disabled=json_decode(file_get_contents(__DIR__.'/../../docs/OROBOT-PROVIDER.disabled.json'),true,12,JSON_THROW_ON_ERROR);
$assert($disabled['enabled']===false&&$disabled['approved']===false,'prepared snippet denies dispatch');
$assert($disabled['approval_reference']===null&&$disabled['approval_sha256']===null&&$disabled['expires_at']===null,'no invented approval or expiry');
$assert($disabled['quota_directory']===null,'no private quota/storage created');
$assert($disabled['model_id']==='amazon.nova-micro-v1:0'&&$disabled['region']==='us-east-1','proposed model and in-region candidate');
$assert(!array_intersect(['api_key','credentials','secret','access_key_id','session_token'],array_keys($disabled)),'no credential fields in snippet');
$before=$interceptions;
$local=ServiceAssistantRuntime::compose(['environment'=>'isolated-development','provider_dispatch_enabled'=>false,'assistant_provider'=>$disabled],2);
$assert(!$local->chat('appointment',static fn()=>null)['provider_used']&&$interceptions===$before,'disabled composition cannot reach even intercepted provider');

echo json_encode([
    'suite'=>'OroBot official AWS SDK offline preparation','status'=>'PASS','checks'=>$checks,'failed'=>0,
    'intercepted_synthetic_requests'=>$interceptions,'network_calls'=>0,'credential_resolution'=>false,
    'database_connections'=>0,'cloud_resources_created'=>false,'genuine_ai'=>'NOT_TESTED',
    'production_changes'=>false
],JSON_THROW_ON_ERROR).PHP_EOL;

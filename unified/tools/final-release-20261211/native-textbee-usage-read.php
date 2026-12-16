<?php
declare(strict_types=1);
// Owner CLI only. One fixed native HTTPS GET; there is no send request here.
ini_set('display_errors','0');ini_set('log_errors','0');
require_once __DIR__.'/../../backend/services/TextBeeNativeHttpTransport.php';
$gets=0;
try{
    if(PHP_SAPI!=='cli')throw new RuntimeException('OWNER_CLI_REQUIRED');
    $raw=stream_get_contents(STDIN,2049);
    if(strlen($raw)>2048)throw new RuntimeException('PRIVATE_INPUT_BOUND_REQUIRED');
    $v=json_decode($raw,true,8,JSON_THROW_ON_ERROR);unset($raw);
    $key=$v['api_key']??null;unset($v);
    if(!is_string($key)||preg_match('/^txb_[A-Za-z0-9]{32}$/D',$key)!==1)throw new RuntimeException('PRIVATE_KEY_FORMAT_REQUIRED');
    $gets=1;$r=TextBeeNativeHttpTransport::execute(TextBeeV1Contract::usageReadRequest(),$key);unset($key);
    if($r['status']!==200)throw new RuntimeException('NATIVE_USAGE_HTTP_NOT_CONFIRMED');
    $body=json_decode($r['body'],true,16,JSON_THROW_ON_ERROR);unset($r);
    $usage=TextBeeV1Contract::freeUsage($body);unset($body);
    echo json_encode(['status'=>'NATIVE_PHP_CURL_TEXTBEE_USAGE_PASS','http_status'=>200,'free_plan_verified'=>true,
        'daily_remaining'=>$usage['windows']['today']['remaining'],'period_remaining'=>$usage['windows']['period']['remaining'],
        'native_curl'=>true,'tls_verification'=>true,'redirects_allowed'=>false,'get_requests'=>$gets,'post_requests'=>0,
        'sms_sent'=>0,'production_changed'=>false,'native_dispatch_factory_executed'=>false,'credentials_printed'=>false]),"\n";
}catch(Throwable $e){
    echo json_encode(['status'=>'NATIVE_TEXTBEE_READ_STOP_PRESERVE','code'=>preg_match('/^[A-Z_]+$/D',$e->getMessage())?$e->getMessage():'NATIVE_READ_UNCONFIRMED',
        'get_requests'=>$gets,'post_requests'=>0,'sms_sent'=>0,'production_changed'=>false,'credentials_printed'=>false]),"\n";exit(1);
}

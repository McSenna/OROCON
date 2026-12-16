<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../services/ServiceAssistant.php';
$directory=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oro-fallback-log-'.bin2hex(random_bytes(8));
if (!mkdir($directory,0700)) throw new RuntimeException('PRIVATE_FIXTURE_DIRECTORY_REQUIRED');
$path=$directory.DIRECTORY_SEPARATOR.'diagnostic.log';
$previous=ini_get('error_log');$checks=0;
function check(bool $value):void { global $checks; if(!$value)throw new RuntimeException('DIAGNOSTIC_FIXTURE_FAILED');$checks++; }
try {
    ini_set('error_log',$path);
    foreach (['LOCAL_LLAMA_DEADLINE','LOCAL_LLAMA_INVALID_JSON','FICTIONAL_PRIVATE_VALUE_MUST_NOT_BE_LOGGED'] as $reason) {
        $bot=new ServiceAssistant([],null,null,[],static function()use($reason):array {throw new RuntimeException($reason);});
        $reply=$bot->chat('How do I book an appointment?',static fn()=>null);
        check($reply['provider_used']===false && $reply['mode']==='approved_guide');
        check(!str_contains($reply['answer'],$reason));
    }
    $raw=file_get_contents($path);
    check(str_contains($raw,'[orobot] provider_fallback reason=LOCAL_LLAMA_DEADLINE'));
    check(str_contains($raw,'[orobot] provider_fallback reason=LOCAL_LLAMA_INVALID_JSON'));
    check(str_contains($raw,'[orobot] provider_fallback reason=PROVIDER_RESULT_UNCONFIRMED'));
    check(!str_contains($raw,'FICTIONAL_PRIVATE_VALUE_MUST_NOT_BE_LOGGED'));
    check(!str_contains($raw,'How do I book an appointment?') && strlen($raw)<1024);
    echo json_encode(['status'=>'PASS','checks'=>$checks,'genuine_model_calls'=>0,'database_connections'=>0,'private_provider_error_logged'=>false]).PHP_EOL;
} finally {
    ini_set('error_log',$previous);
    if (is_file($path)) unlink($path);
    rmdir($directory);
}

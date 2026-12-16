<?php
declare(strict_types=1);
/** No-send source/configuration probe. Does not bootstrap the application. */
function oroTextbeeLiteral(string $text):string
{
    if(strlen($text)<2||$text[0]!=="'"||$text[strlen($text)-1]!=="'")throw new RuntimeException('CONFIG_LITERAL_REQUIRED');
    return str_replace(["\\'","\\\\"],["'","\\"],substr($text,1,-1));
}
function oroTextbeeConfiguration(string $source):array
{
    if(strlen($source)>16384)throw new RuntimeException('CONFIG_SIZE_REFUSED');
    $tokens=[];
    foreach(token_get_all($source)as $token){
        if(is_array($token)&&in_array($token[0],[T_OPEN_TAG,T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))continue;
        $tokens[]=$token;
    }
    $at=0;
    if(!is_array($tokens[$at]??null)||$tokens[$at++][0]!==T_RETURN)throw new RuntimeException('CONFIG_RETURN_REQUIRED');
    if(is_array($tokens[$at]??null)&&$tokens[$at][0]===T_ARRAY){++$at;$open='(';$close=')';}else{$open='[';$close=']';}
    if(($tokens[$at++]??null)!==$open)throw new RuntimeException('CONFIG_ARRAY_REQUIRED');
    $seen=[];$sms=[];
    while(($tokens[$at]??null)!==$close){
        $key=$tokens[$at++]??null;
        if(!is_array($key)||$key[0]!==T_CONSTANT_ENCAPSED_STRING)throw new RuntimeException('CONFIG_KEY_REQUIRED');
        $name=oroTextbeeLiteral($key[1]);
        if(isset($seen[$name]))throw new RuntimeException('CONFIG_DUPLICATE_KEY');$seen[$name]=true;
        $arrow=$tokens[$at++]??null;
        if(!is_array($arrow)||$arrow[0]!==T_DOUBLE_ARROW)throw new RuntimeException('CONFIG_ARROW_REQUIRED');
        $value=$tokens[$at++]??null;
        if(!is_array($value)||!in_array($value[0],[T_CONSTANT_ENCAPSED_STRING,T_LNUMBER],true))throw new RuntimeException('CONFIG_SCALAR_REQUIRED');
        if(in_array($name,['OROCONNECT_SMS_API_KEY','OROCONNECT_SMS_DEVICE_ID'],true)){
            if($value[0]!==T_CONSTANT_ENCAPSED_STRING)throw new RuntimeException('SMS_STRING_REQUIRED');
            $sms[$name]=oroTextbeeLiteral($value[1]);
        }
        if(($tokens[$at]??null)===','){++$at;continue;}
        if(($tokens[$at]??null)!==$close)throw new RuntimeException('CONFIG_SEPARATOR_REQUIRED');
    }
    ++$at;
    if(($tokens[$at++]??null)!==';'||$at!==count($tokens))throw new RuntimeException('CONFIG_EXECUTABLE_CONTENT_REFUSED');
    return $sms;
}
function oroTextbeeShape(array $file,array $environment):array
{
    $selected=[];$sources=[];
    foreach(['OROCONNECT_SMS_API_KEY','OROCONNECT_SMS_DEVICE_ID']as $name){
        $override=$environment[$name]??false;
        $sources[$name]=$override===false?'legacy_local_file':'process_environment';
        $selected[$name]=$override===false?($file[$name]??''):$override;
    }
    $key=$selected['OROCONNECT_SMS_API_KEY'];$device=$selected['OROCONNECT_SMS_DEVICE_ID'];
    $keyShape=is_string($key)&&strlen($key)>=16&&strlen($key)<=512
        &&preg_match('/^[\x21-\x7e]+$/D',$key)===1&&!preg_match('/placeholder|replace[-_]?me|your[-_]?key/i',$key);
    return ['api_key_configured'=>is_string($key)&&$key!=='','api_key_format_plausible'=>$keyShape,
        'device_id_configured'=>is_string($device)&&$device!=='','device_id_format_valid'=>is_string($device)&&preg_match('/^[a-f0-9]{24}$/D',$device)===1,
        'key_source'=>$sources['OROCONNECT_SMS_API_KEY'],'device_source'=>$sources['OROCONNECT_SMS_DEVICE_ID']];
}
function oroTextbeeOfflineMain():int
{
    try{
        if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[]||extension_loaded('curl'))throw new RuntimeException('OFFLINE_RUNTIME_REQUIRED');
        $p='C:/xampp/htdocs/oroconnect/backend/config/notifications.local.php';
        if(!is_file($p)||is_link($p)||filesize($p)>16384)throw new RuntimeException('LEGACY_CONFIGURATION_UNAVAILABLE');
        $file=oroTextbeeConfiguration(file_get_contents($p));
        $environment=[];foreach(['OROCONNECT_SMS_API_KEY','OROCONNECT_SMS_DEVICE_ID']as $n)$environment[$n]=getenv($n);
        $safe=oroTextbeeShape($file,$environment);unset($file,$environment);
        echo json_encode(['status'=>'TEXTBEE_LOCAL_STRUCTURE_CHECK_ONLY','network_calls'=>0,'sms_sent'=>0,'database_connections'=>0,
            'api_authentication'=>'NOT_TESTED','device_online'=>'NOT_VERIFIED','credential_unexposed'=>'OWNER_CONFIRMATION_REQUIRED',
            'private_binding'=>'NOT_ESTABLISHED_FROM_LEGACY_FILE']+$safe,JSON_THROW_ON_ERROR),PHP_EOL;
        echo 'TEXTBEE_OFFLINE_PREFLIGHT_COMPLETE_NOT_AUTHENTICATED_NO_SMS',PHP_EOL;
        return $safe['api_key_format_plausible']&&$safe['device_id_format_valid']?0:78;
    }catch(Throwable){echo 'TEXTBEE_OFFLINE_PREFLIGHT_STOP_NO_NETWORK_NO_SMS',PHP_EOL;return 1;}
}
if(isset($_SERVER['SCRIPT_FILENAME'])&&realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
    if(($argv[1]??null)!=='--check-only'||count($argv)!==2)exit(2);
    exit(oroTextbeeOfflineMain());
}

<?php
declare(strict_types=1);
// Tokenize fixed local files; never execute credentials configuration or dispatch.
require_once __DIR__.'/textbee-offline-preflight.php';
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--inspect-only'||count($argv)!==2||PDO::getAvailableDrivers()!==[]||extension_loaded('curl'))exit(2);
try {
    $locations=['legacy'=>'C:/xampp/htdocs/oroconnect/backend/config/notifications.local.php','unified'=>__DIR__.'/../backend/config/notifications.local.php'];
    $rows=[];
    foreach($locations as $name=>$path){
        $row=['configuration'=>$name,'exists'=>is_file($path),'network_requests'=>0];
        if($row['exists']){
            if(is_link($path)||filesize($path)>16384)throw new RuntimeException('FIXED_FILE_CUSTODY_REQUIRED');
            $v=oroTextbeeConfiguration(file_get_contents($path));
            $key=$v['OROCONNECT_SMS_API_KEY']??'';$device=$v['OROCONNECT_SMS_DEVICE_ID']??'';
            $row+=['key_present'=>$key!=='','key_prefix_matches_dashboard'=>str_starts_with($key,'f4c2053b'),
                'device_matches_current_redmi'=>hash_equals('6a6d640525b54ad14b3948a5',$device)];
            unset($v,$key,$device);
        }
        $rows[]=$row;
    }
    $key=getenv('OROCONNECT_SMS_API_KEY');$device=getenv('OROCONNECT_SMS_DEVICE_ID');
    $rows[]=['configuration'=>'process_environment','key_present'=>$key!==false&&$key!=='',
        'key_prefix_matches_dashboard'=>is_string($key)&&str_starts_with($key,'f4c2053b'),
        'device_present'=>$device!==false&&$device!=='','device_matches_current_redmi'=>is_string($device)&&hash_equals('6a6d640525b54ad14b3948a5',$device)];
    unset($key,$device);
    echo json_encode(['status'=>'TEXTBEE_CURRENT_BINDING_OFFLINE_INSPECTION','bindings'=>$rows,'api_authentication'=>'NOT_TESTED',
        'sms_sent'=>0,'network_requests'=>0,'credentials_printed'=>false,'configuration_changed'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable){echo json_encode(['status'=>'STOP_PRESERVE','code'=>'CONFIGURATION_INSPECTION_UNCONFIRMED','sms_sent'=>0,'credentials_printed'=>false]),PHP_EOL;exit(1);}

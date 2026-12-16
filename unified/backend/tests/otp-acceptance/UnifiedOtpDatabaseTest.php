<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/UnifiedOtpDatabase.php';
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('Synthetic OTP boundary failure: '.$label);++$checks;};
$denied=static function(callable $fn,string $label)use($check):void{try{$fn();}catch(Throwable){$check(true,$label);return;}$check(false,$label);};
$lab=str_repeat('a',16);$root='C:/Temp/oroconnect-unified-registration-'.$lab;
$c=['environment'=>'isolated-development','production_enabled'=>false,'provider_dispatch_enabled'=>false,'mail_transport'=>'fake',
    'db_host'=>'127.0.0.1','db_port'=>33965,'db_name'=>'oroconnect_defense2_unified_'.$lab,'db_user'=>'oc_unified_'.substr($lab,0,8),
    'private_root'=>$root,'private_datadir'=>$root.'/data','synthetic_approval'=>['enabled'=>false]];
UnifiedOtpDatabase::scope($c,$lab);$check(true,'exact fresh synthetic scope accepted');
foreach(['environment'=>'genuine-development','production_enabled'=>true,'provider_dispatch_enabled'=>true,'mail_transport'=>'smtp',
    'db_host'=>'76.13.183.204','db_port'=>3306,'db_name'=>'oroconnect_func_test','db_user'=>'root',
    'private_root'=>'C:/xampp/htdocs/oroconnect','private_datadir'=>'C:/xampp/mysql/data','synthetic_approval'=>['enabled'=>true]]as $key=>$value){
    $bad=$c;$bad[$key]=$value;$denied(fn()=>UnifiedOtpDatabase::scope($bad,$lab),'wrong '.$key);
    unset($bad[$key]);$denied(fn()=>UnifiedOtpDatabase::scope($bad,$lab),'missing '.$key);
}
foreach([3307,33938,'33965']as $port){$bad=$c;$bad['db_port']=$port;$denied(fn()=>UnifiedOtpDatabase::scope($bad,$lab),'retired or incorrectly typed port');}
$denied(fn()=>UnifiedOtpDatabase::scope($c,str_repeat('b',16)),'other lab generation');
$denied(fn()=>UnifiedOtpDatabase::scope($c,'not-a-lab'),'invalid lab identifier');
$old=getenv('OROCONNECT_OTP_NATIVE_TEST');putenv('OROCONNECT_OTP_NATIVE_TEST');
try{$denied(fn()=>UnifiedOtpDatabase::connect(),'default denies before configuration/connection');}
finally{$old===false?putenv('OROCONNECT_OTP_NATIVE_TEST'):putenv('OROCONNECT_OTP_NATIVE_TEST='.$old);}
$oldPin=getenv('OROCONNECT_UNIFIED_CONFIG_SHA256');$oldLab=getenv('OROCONNECT_OTP_LAB_ID');
putenv('OROCONNECT_OTP_NATIVE_TEST=synthetic-only');putenv('OROCONNECT_UNIFIED_CONFIG_SHA256');putenv('OROCONNECT_OTP_LAB_ID');
try{$denied(fn()=>UnifiedOtpDatabase::connect(),'missing config/lab pin denied before connection');}
finally{
    $old===false?putenv('OROCONNECT_OTP_NATIVE_TEST'):putenv('OROCONNECT_OTP_NATIVE_TEST='.$old);
    $oldPin===false?putenv('OROCONNECT_UNIFIED_CONFIG_SHA256'):putenv('OROCONNECT_UNIFIED_CONFIG_SHA256='.$oldPin);
    $oldLab===false?putenv('OROCONNECT_OTP_LAB_ID'):putenv('OROCONNECT_OTP_LAB_ID='.$oldLab);
}
foreach(['RegistrationOtpConcurrentConsumptionTest.php','RegistrationOtpResendRaceTest.php']as $name){
    $source=file_get_contents(__DIR__.'/'.$name);
    $check(!str_contains($source,'3307')&&!str_contains($source,'FunctionalDatabase')&&!str_contains($source,'new PDO('),'no obsolete/default connector');
    $check(substr_count($source,'UnifiedOtpDatabase::connect()')===2,'both concurrent connections use exact same guard');
}
// This is a parser/guard model, not a native database or concurrent lock PASS.
echo json_encode(['status'=>'PASS','checks'=>$checks,'native_connections'=>0,'smtp_calls'=>0,'native_concurrency'=>'NOT_RUN']),PHP_EOL;

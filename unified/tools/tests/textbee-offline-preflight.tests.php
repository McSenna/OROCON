<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[]||extension_loaded('curl'))exit(2);
require_once __DIR__.'/../textbee-offline-preflight.php';
$checks=0;$check=static function(bool $ok)use(&$checks):void{if(!$ok)throw new RuntimeException('TEXTBEE_OFFLINE_ASSERTION');++$checks;};
$refused=static function(string $s)use($check):void{try{oroTextbeeConfiguration($s);}catch(RuntimeException){$check(true);return;}$check(false);};
$fixture="<?php return ['OROCONNECT_SMS_API_KEY'=>'fictional-test-key-not-real','OROCONNECT_SMS_DEVICE_ID'=>'aaaaaaaaaaaaaaaaaaaaaaaa','OROCONNECT_SMTP_PASSWORD'=>'fictional-password-not-real'];";
$v=oroTextbeeConfiguration($fixture);$check(count($v)===2&&!isset($v['OROCONNECT_SMTP_PASSWORD']));
$v2=oroTextbeeConfiguration(str_replace(['return [','];'],['return array (',');'],$fixture));$check($v===$v2);
$shape=oroTextbeeShape($v,[]);$check($shape['api_key_format_plausible']&&$shape['device_id_format_valid']);
$encoded=json_encode($shape);$check(!str_contains($encoded,$v['OROCONNECT_SMS_API_KEY'])&&!str_contains($encoded,$v['OROCONNECT_SMS_DEVICE_ID']));
$shape=oroTextbeeShape($v,['OROCONNECT_SMS_API_KEY'=>'']);$check(!$shape['api_key_configured']&&$shape['key_source']==='process_environment');
foreach(['bad\r\nkey',"bad\r\nheader",'placeholder','',str_repeat('a',513)]as $key){$shape=oroTextbeeShape($v,['OROCONNECT_SMS_API_KEY'=>$key]);$check(!$shape['api_key_format_plausible']);}
foreach(['../file','device','',str_repeat('a',25)]as $device){$shape=oroTextbeeShape($v,['OROCONNECT_SMS_DEVICE_ID'=>$device]);$check(!$shape['device_id_format_valid']);}
foreach(["<?php return ['OROCONNECT_SMS_API_KEY'=>'first','OROCONNECT_SMS_API_KEY'=>'second'];",
    "<?php return array('key'=>getenv('SECRET'));", "<?php return []; unlink('file');", "<?php include 'file'; return [];",
    '<?php return ["key"=>"value"];',str_repeat('x',16385),"<?php return ['key'=>'value' 'other'=>'x'];"]as $s)$refused($s);
$check(!str_contains(json_encode(oroTextbeeConfiguration('<?php return [];')),'password'));
echo json_encode(['status'=>'PASS','checks'=>$checks,'actual_credentials_read'=>false,'network_calls'=>0,'sms_sent'=>0,'database_connections'=>0]),PHP_EOL;

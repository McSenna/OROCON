<?php
declare(strict_types=1);
require_once __DIR__.'/../../tools/official-release-config/PreservedMailConfiguration.php';
$checks=0;
$check=static function(bool $ok)use(&$checks):void{++$checks;if(!$ok)throw new RuntimeException('PRESERVED_MAIL_TEST_FAILED');};
$v=['OROCONNECT_SMTP_HOST'=>'smtp.gmail.com','OROCONNECT_SMTP_PORT'=>'587','OROCONNECT_SMTP_USERNAME'=>'fictional@example.invalid',
    'OROCONNECT_SMTP_PASSWORD'=>"fictional-only-'\\-value",'OROCONNECT_SMTP_FROM_EMAIL'=>'fictional@example.invalid','OROCONNECT_SMTP_FROM_NAME'=>'Fictional Test',
    'OROCONNECT_SMS_API_KEY'=>'fictional-sms-excluded'];
$render=static fn(array $x):string=>'<?php declare(strict_types=1); /* fictional bytes only */ return '.var_export($x,true).';';
$out=PreservedMailConfiguration::extract($render($v));
$check(count($out)===6&&!isset($out['OROCONNECT_SMS_API_KEY']));$check($out['OROCONNECT_SMTP_PASSWORD']===$v['OROCONNECT_SMTP_PASSWORD']);
$reject=static function(string $raw)use($check):void{try{PreservedMailConfiguration::extract($raw);}catch(Throwable){$check(true);return;}$check(false);};
foreach(['OROCONNECT_SMTP_HOST'=>'other.invalid','OROCONNECT_SMTP_PORT'=>'465','OROCONNECT_SMTP_FROM_EMAIL'=>'bad','OROCONNECT_SMTP_PASSWORD'=>"line\nbreak"]as $key=>$value){
    $bad=$v;$bad[$key]=$value;$reject($render($bad));
}
foreach(array_keys($out)as $key){$bad=$v;unset($bad[$key]);$reject($render($bad));}
$reject(str_replace("'smtp.gmail.com'","getenv('PRIVATE_VALUE')",$render($v)));
$reject($render($v).' file_put_contents("SHOULD_NOT_EXIST","no");');
$reject('<?php echo "no"; return [];');
$reject('<?php return ["OROCONNECT_SMTP_HOST" => "interpolated $value"];');
$reject('<?php return ["OROCONNECT_SMTP_HOST" => "first", "OROCONNECT_SMTP_HOST" => "second"];');
$json=json_encode($out,JSON_THROW_ON_ERROR);$check(json_decode($json,true,8,JSON_THROW_ON_ERROR)===$out);
echo json_encode(['status'=>'PASS','checks'=>$checks,'actual_credentials_read'=>false,'php_configuration_executed'=>false,'files_written'=>0,'emails_sent'=>0]),PHP_EOL;

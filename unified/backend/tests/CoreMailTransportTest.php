<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/kyc/RegistrationRuntimeConfiguration.php';

// Inert configuration port. These are not real release approvals. Use the real
// private-file verifier, notification mapper and transport code; network and
// notification persistence are doubled in an exclusive temporary source scope.
final class UnifiedDevelopment
{
    public static array $fixture=[];
    public static function configuration():array{return self::$fixture;}
}
define('OROCONNECT_UNIFIED_ACTIVE',true);
$base=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oc-core-mail-'.bin2hex(random_bytes(8));
$created=[];$directories=[];$checks=0;
$check=static function(bool $ok)use(&$checks):void{++$checks;if(!$ok)throw new RuntimeException('CORE_MAIL_TEST_FAILED');};
$put=static function(string $path,string $bytes)use(&$created):void{
    $f=fopen($path,'xb');if(!$f)throw new RuntimeException('EXCLUSIVE_FIXTURE_REQUIRED');$created[]=$path;
    try{chmod($path,0600);fwrite($f,$bytes);}finally{fclose($f);}
};
try{
    mkdir($base,0700);$directories[]=$base;
    foreach(['services','helpers','config','vendor']as $name){mkdir($base.'/'.$name,0700);$directories[]=$base.'/'.$name;}
    foreach(['services/MailService.php','helpers/NotificationConfig.php','config/mail.php']as $file)
        $put($base.'/'.$file,file_get_contents(__DIR__.'/../'.$file));
    $put($base.'/services/DemoAccountPolicy.php','<?php // Actual policy already loaded by RegistrationRuntimeConfiguration.');
    $put($base.'/services/NotificationLogService.php',"<?php final class NotificationLogService { public static array \$records=[]; public static function log(...\$args):bool{self::\$records[]=\$args;return true;} }");
    $put($base.'/vendor/autoload.php', <<<'PHP'
<?php
namespace PHPMailer\PHPMailer;
#[\AllowDynamicProperties]
final class PHPMailer {
    public const ENCRYPTION_STARTTLS='tls';
    public static int $sent=0;
    public static ?self $last=null;
    private ?\stdClass $smtp=null;
    public function __construct(bool $exceptions){self::$last=$this;}
    public function isSMTP():void{}
    public function getSMTPInstance():\stdClass{return $this->smtp??= (object)['Timelimit'=>300];}
    public function setFrom(string $email,string $name):void{}
    public function addAddress(string $to):void{}
    public function isHTML(bool $html):void{}
    public function send():bool{self::$sent++;return true;}
}
PHP);
    $path=$base.'/private-mail.json';
    $map=['OROCONNECT_SMTP_HOST'=>'smtp.gmail.com','OROCONNECT_SMTP_PORT'=>'587','OROCONNECT_SMTP_USERNAME'=>'fictional-account',
        'OROCONNECT_SMTP_PASSWORD'=>'FICTIONAL_NON_CREDENTIAL','OROCONNECT_SMTP_FROM_EMAIL'=>'operator@fixture.invalid','OROCONNECT_SMTP_FROM_NAME'=>'Fictional OroConnect'];
    $bytes=json_encode($map,JSON_THROW_ON_ERROR);$put($path,$bytes);
    $c=['release_scope'=>CoreReleasePolicy::SCOPE,'_official_release'=>['release_scope'=>CoreReleasePolicy::SCOPE,'email_delivery_authorized'=>true],
        'notifications'=>['email_enabled'=>true,'configuration'=>['path'=>$path,'sha256'=>hash('sha256',$bytes)]]];
    UnifiedDevelopment::$fixture=$c;
    require $base.'/services/MailService.php';
    $check(MailService::sendAdminLoginOtp('operator@fixture.invalid','123456'));
    $mailer=\PHPMailer\PHPMailer\PHPMailer::$last;
    $check(\PHPMailer\PHPMailer\PHPMailer::$sent===1);
    $check($mailer->Host==='smtp.gmail.com'&&$mailer->Port===587&&$mailer->SMTPSecure==='tls');
    $check($mailer->SMTPDebug===0&&$mailer->Timeout===10);
    $check($mailer->getSMTPInstance()->Timelimit===10&&!property_exists($mailer,'Timelimit'));
    $check($mailer->SMTPOptions===['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false]]);
    $check(!str_contains(json_encode(NotificationLogService::$records,JSON_THROW_ON_ERROR),'123456'));
    $check(!str_contains(json_encode(NotificationLogService::$records,JSON_THROW_ON_ERROR),'FICTIONAL_NON_CREDENTIAL'));
    $check(NotificationLogService::$records[0][9]===0); // OTP retry allowance remains zero.
    foreach(['isolated','unapproved','disabled','missing-pin','wrong-pin','wrong-path']as $fault){
        $bad=$c;
        if($fault==='isolated')unset($bad['_official_release']);
        if($fault==='unapproved')$bad['_official_release']['email_delivery_authorized']=false;
        if($fault==='disabled')$bad['notifications']['email_enabled']=false;
        if($fault==='missing-pin')unset($bad['notifications']['configuration']['sha256']);
        if($fault==='wrong-pin')$bad['notifications']['configuration']['sha256']=str_repeat('0',64);
        if($fault==='wrong-path')$bad['notifications']['configuration']['path']=$base.'/absent';
        UnifiedDevelopment::$fixture=$bad;
        $check(!MailService::sendAdminLoginOtp('operator@fixture.invalid','123456'));
        $check(\PHPMailer\PHPMailer\PHPMailer::$sent===1);
    }
    UnifiedDevelopment::$fixture=$c;
    try{NotificationConfig::sms();$check(false);}catch(RuntimeException){$check(true);}
    $changed=$map;$changed['OROCONNECT_SMTP_HOST']='different.invalid';
    file_put_contents($path,json_encode($changed,JSON_THROW_ON_ERROR));
    UnifiedDevelopment::$fixture['notifications']['configuration']['sha256']=hash_file('sha256',$path);
    $check(!MailService::sendAdminLoginOtp('operator@fixture.invalid','123456'));
    $check(\PHPMailer\PHPMailer\PHPMailer::$sent===1);
    echo json_encode(['status'=>'PASS','checks'=>$checks,'real_mail_sent'=>0,'native_database_connections'=>0,
        'configuration_and_mailer_ports_doubled'=>true,'real_release_authorized'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
}finally{
    foreach(array_reverse($created)as $path)if(is_file($path)&&!is_link($path))unlink($path);
    foreach(array_reverse($directories)as $path)rmdir($path);
}

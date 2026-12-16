<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) { exit(1); }
$checks=0;
$check=static function(bool $ok):void { global $checks; if(!$ok)throw new RuntimeException('Local Apache guard assertion failed'); ++$checks; };
$refuses=static function(callable $f):bool { try{$f();return false;}catch(RuntimeException $e){return true;} };
$helper=__DIR__.'/../synthetic/apache/LocalApacheEnvironment.php';
$check(is_file($helper));
require_once $helper;
require_once __DIR__.'/support/LocalApacheTestTempRoot.php';
$lockedPathCalls=0;
LocalApacheEnvironment::configureSessionDirectory(static fn()=>LocalApacheEnvironment::SESSION_ROOT,static function($p)use(&$lockedPathCalls){++$lockedPathCalls;return false;});
$check($lockedPathCalls===0);
$sessionDirectory='shared';
LocalApacheEnvironment::configureSessionDirectory(static function()use(&$sessionDirectory){return $sessionDirectory;},static function($p)use(&$sessionDirectory){$sessionDirectory=$p;return 'shared';});
$check($sessionDirectory===LocalApacheEnvironment::SESSION_ROOT);
$check($refuses(fn()=>LocalApacheEnvironment::configureSessionDirectory(static fn()=>'shared',static fn($p)=>false)));
LocalApacheEnvironment::assertBootstrapContext('apache2handler','registration-v1',false,PHP_SESSION_NONE);$check(true);
foreach([['cli','registration-v1',false,PHP_SESSION_NONE],['apache2handler',false,false,PHP_SESSION_NONE],['apache2handler','wrong',false,PHP_SESSION_NONE],['apache2handler','registration-v1',true,PHP_SESSION_NONE],['apache2handler','registration-v1',false,PHP_SESSION_ACTIVE]] as $context)
    $check($refuses(fn()=>LocalApacheEnvironment::assertBootstrapContext(...$context)));
LocalApacheEnvironment::assertEffectiveSettings(['synthetic'=>'inert'],static fn($n)=>'inert');$check(true);
$check($refuses(fn()=>LocalApacheEnvironment::assertEffectiveSettings(['synthetic'=>'inert'],static fn($n)=>'inherited-other')));
LocalApacheEnvironment::assertSmsDisabled(static function(){throw new RuntimeException('Configuration unavailable');});$check(true);
$check($refuses(fn()=>LocalApacheEnvironment::assertSmsDisabled(static fn()=>['api_key'=>'present'])));
require_once __DIR__.'/../helpers/NotificationConfig.php';
$savedSms=[];
try{
    foreach(['OROCONNECT_SMS_API_KEY','OROCONNECT_SMS_DEVICE_ID'] as $name){$savedSms[$name]=getenv($name);putenv($name.'=local-placeholder-disabled');}
    LocalApacheEnvironment::assertSmsDisabled(static fn()=>NotificationConfig::sms());$check(true);
}finally{foreach($savedSms as $name=>$value){if($value===false)putenv($name);else putenv($name.'='.$value);}}
foreach(['127.0.0.1','::1'] as $ip) {
    LocalApacheEnvironment::assertLoopback(['REMOTE_ADDR'=>$ip,'HTTP_HOST'=>'localhost']);$check(true);
}
foreach([
    ['REMOTE_ADDR'=>'192.168.1.10','HTTP_HOST'=>'localhost'],
    ['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'attacker.test'],
    ['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'localhost','HTTP_X_FORWARDED_FOR'=>'127.0.0.1'],
    ['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'localhost','HTTP_FORWARDED'=>'for=127.0.0.1'],
    ['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'localhost','HTTP_ORIGIN'=>'https://attacker.test'],
    ['HTTP_HOST'=>'localhost'],
] as $server)$check($refuses(fn()=>LocalApacheEnvironment::assertLoopback($server)));
$tempCandidates=[];
$configuredTemp=getenv('OROCONNECT_TEST_TEMP_ROOT');
if(is_string($configuredTemp) && $configuredTemp!=='')$tempCandidates[]=$configuredTemp;
$tempCandidates[]=sys_get_temp_dir();
// XAMPP's shared temp is a fallback only when the same private-storage guard
// confirms it is writable and every ancestor is canonical. The fixture itself
// remains uniquely named and is removed by this test's existing finally block.
$tempCandidates[]='C:/xampp/tmp';
$tempBase=LocalApacheTestTempRoot::resolve($tempCandidates,static fn(string $path)=>LocalApacheEnvironment::assertPrivateDirectory($path));
$tempBase=realpath($tempBase);
if($tempBase===false)throw new RuntimeException('Validated test temp root became unavailable');
$root=$tempBase.DIRECTORY_SEPARATOR.'oc_apache_transport_'.bin2hex(random_bytes(8));
if(!mkdir($root,0700))throw new RuntimeException('Owned directory unavailable');
$created=[];
try{
    LocalApacheEnvironment::assertPrivateDirectory($root);$check(true);
    $check($refuses(fn()=>LocalApacheEnvironment::assertPrivateDirectory(dirname(__DIR__))));
    $check($refuses(fn()=>LocalApacheEnvironment::assertPrivateDirectory($root.'/../'.basename($root))));
    $check($refuses(fn()=>LocalApacheEnvironment::assertPrivateDirectory($root.'/missing')));
    $path=LocalApacheEnvironment::captureAt($root,'probe@example.invalid','Inert verification','Synthetic transport check; no issued OTP.');
    $created[]=$path;$row=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $check($row['recipient']==='probe@example.invalid' && $row['body']==='Synthetic transport check; no issued OTP.');
    $check($row['transport']==='private_inert' && dirname($path)===realpath($root));
    $check($refuses(fn()=>LocalApacheEnvironment::captureAt($root,'real@example.com','Denied','Body')));
    $check($refuses(fn()=>LocalApacheEnvironment::captureAt($root,"probe@example.invalid\r\nBcc: user@example.com",'Denied','Body')));
    $check($refuses(fn()=>LocalApacheEnvironment::captureAt($root,'probe@example.invalid','Denied',str_repeat('x',65537))));
    define('OROCONNECT_LOCAL_APACHE_ACTIVE',true);
    $GLOBALS['oroconnect_local_apache_capture']=$root;
    require_once __DIR__.'/../synthetic/apache/InertMailer.php';
    $mail=new PHPMailer\PHPMailer\PHPMailer();$mail->isSMTP();
    $mail->Host='local-inert.invalid';$mail->Port=2525;$mail->Username='local-inert';$mail->Password='local-inert';
    $mail->setFrom('no-reply@local.test','Synthetic');$mail->addAddress('probe@example.invalid');
    $mail->Subject='No OTP issued';$mail->Body='Database-free transport proof';
    $before=glob($root.'/*.json');$check($mail->send());
    $new=array_values(array_diff(glob($root.'/*.json'),$before));$check(count($new)===1);$created[]=$new[0];
    $check($refuses(fn()=>$mail->addAddress('another@example.invalid')));
    $mail->Host='smtp.example.com';$check($refuses(fn()=>$mail->send()));
    require_once __DIR__.'/../helpers/security.php';
    require_once __DIR__.'/../helpers/session.php';
    $check(oroconnect_session_name()==='oroconnect_local_apache_session');
    $config=['environment'=>'development','api_origin'=>'http://localhost','cors_origins'=>[],'trusted_proxies'=>[]];
    $options=oroconnect_cookie_options(['REMOTE_ADDR'=>'127.0.0.1'],$config);
    $check($options['path']==='/oroconnect/backend/func_test.php' && $options['httponly'] && $options['samesite']==='Lax');
    $check(PHPMailer\PHPMailer\PHPMailer::LOCAL_INERT_TRANSPORT===true);
    // A previously active bootstrap must not hide a freshly disabled policy.
    $savedServer=$_SERVER;$savedMode=getenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL');$savedEnv=getenv('OROCONNECT_ENV');
    try{
        $_SERVER=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'localhost'];
        putenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL=disabled');putenv('OROCONNECT_ENV=development');
        $memoryPdo=new class extends PDO {
            public function __construct(){}
            public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false{
                if(!str_starts_with($sql,'SELECT DATABASE()'))throw new RuntimeException('Unexpected SQL');
                return new class extends PDOStatement {
                    public function __construct(){}
                    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return ['database_name'=>'oroconnect_func_test','port'=>3307,'data_directory'=>'synthetic'];}
                };
            }
        };
        $readiness=LocalApacheEnvironment::readiness($memoryPdo);
        $check($readiness['inert_mail_loaded'] && !$readiness['approval']['enabled'] && !$readiness['ready_for_local_activation']);
    }finally{
        $_SERVER=$savedServer;
        foreach(['OROCONNECT_REGISTRATION_AUTO_APPROVAL'=>$savedMode,'OROCONNECT_ENV'=>$savedEnv] as $name=>$value){if($value===false)putenv($name);else putenv($name.'='.$value);}
    }
}finally{
    foreach($created as $file)if(is_file($file))unlink($file);
    if(is_dir($root))rmdir($root);
}
echo "$checks database-free local Apache checks passed.\n";

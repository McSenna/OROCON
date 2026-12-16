<?php
declare(strict_types=1);

/** Request-scoped infrastructure for the separate, local Apache functional API. */
final class LocalApacheEnvironment
{
    public const PROFILE='registration-v1';
    public const PRIVATE_ROOT='C:/xampp/apache/oroconnect-local-approval';
    public const SESSION_ROOT=self::PRIVATE_ROOT.'/sessions';
    public const CAPTURE_ROOT=self::PRIVATE_ROOT.'/capture';

    public static function configureSessionDirectory(callable $getter,callable $setter):void
    {
        $normalize=static fn(string $p):string=>strtolower(rtrim(str_replace('\\','/',$p),'/'));
        // php_admin_value is deliberately locked: do not attempt a runtime
        // setter when Apache already supplies the correct value.
        if($normalize((string)$getter())!==$normalize(self::SESSION_ROOT))$setter(self::SESSION_ROOT);
        if($normalize((string)$getter())!==$normalize(self::SESSION_ROOT))throw new RuntimeException('Session storage unavailable');
    }

    public static function assertBootstrapContext(string $sapi,string|false $profile,bool $mailerLoaded,int $sessionState):void
    {
        if($sapi!=='apache2handler' || $profile!==self::PROFILE || $mailerLoaded || $sessionState!==PHP_SESSION_NONE)throw new RuntimeException('Apache profile refused');
    }

    public static function assertEffectiveSettings(array $settings,callable $reader):void
    {
        foreach($settings as $name=>$value)if((string)$reader($name)!==$value)throw new RuntimeException('Inert settings refused');
    }

    public static function assertSmsDisabled(callable $configuration):void
    {
        try{$configuration();}catch(RuntimeException $e){return;}
        throw new RuntimeException('SMS must be disabled');
    }

    public static function assertLoopback(array $server):void
    {
        if(!in_array($server['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)
            || !in_array(strtolower($server['HTTP_HOST']??''),['localhost','localhost:80','127.0.0.1','127.0.0.1:80','[::1]','[::1]:80'],true)
            || isset($server['HTTP_FORWARDED']) || isset($server['HTTP_X_FORWARDED_FOR']) || isset($server['HTTP_X_FORWARDED_PROTO'])
            || (isset($server['HTTP_ORIGIN']) && !in_array($server['HTTP_ORIGIN'],['http://localhost','http://localhost:5173'],true))) {
            throw new RuntimeException('Local request required');
        }
    }

    public static function assertPrivateDirectory(string $directory):void
    {
        if(str_contains($directory,"\0") || preg_match('#(?:^|[/\\\\])\.{1,2}(?:[/\\\\]|$)#',$directory)
            || str_contains($directory,'://') || str_starts_with($directory,'\\\\'))throw new RuntimeException('Private storage refused');
        $normalize=static fn(string $p):string=>strtolower(rtrim(str_replace('\\','/',$p),'/'));
        $real=realpath($directory);$web=realpath(dirname(__DIR__,3));
        if(!$real || !$web || !is_dir($real) || !is_readable($real) || !is_writable($real)
            || $normalize($directory)!==$normalize($real)
            || $normalize($real)===$normalize($web) || str_starts_with($normalize($real),$normalize($web).'/'))throw new RuntimeException('Private storage refused');
        for($p=$real;dirname($p)!==$p;$p=dirname($p)){
            $resolved=realpath($p);
            if(is_link($p) || !$resolved || $normalize($resolved)!==$normalize($p))throw new RuntimeException('Storage alias refused');
        }
    }

    public static function captureAt(string $directory,string $recipient,string $subject,#[SensitiveParameter] string $body):string
    {
        self::assertPrivateDirectory($directory);
        if(!filter_var($recipient,FILTER_VALIDATE_EMAIL) || !preg_match('/@(?:[a-zA-Z0-9-]+\.)*(?:test|invalid)$/D',$recipient)
            || str_contains($subject,"\r") || str_contains($subject,"\n") || strlen($subject)>256 || strlen($body)>65536)throw new RuntimeException('Inert capture refused');
        $bytes=json_encode(['transport'=>'private_inert','recipient'=>$recipient,'subject'=>$subject,'body'=>$body,'captured_at'=>gmdate('c')],JSON_THROW_ON_ERROR);
        $path=realpath($directory).DIRECTORY_SEPARATOR.bin2hex(random_bytes(16)).'.json';
        $h=fopen($path,'x+b');if(!$h)throw new RuntimeException('Capture unavailable');
        try{if(fwrite($h,$bytes)!==strlen($bytes)||!fflush($h))throw new RuntimeException('Capture unconfirmed');}
        finally{fclose($h);}
        return $path;
    }

    public static function boot(PDO $pdo):void
    {
        self::assertLoopback($_SERVER);
        self::assertBootstrapContext(PHP_SAPI,getenv('OROCONNECT_LOCAL_APACHE_PROFILE'),class_exists('PHPMailer\\PHPMailer\\PHPMailer',false),session_status());
        require_once dirname(__DIR__,2).'/services/RegistrationAutoApprovalConfiguration.php';
        if(!RegistrationAutoApprovalConfiguration::status($pdo)['enabled'])throw new RuntimeException('Approval prerequisites unavailable');
        self::assertPrivateDirectory(self::SESSION_ROOT);self::assertPrivateDirectory(self::CAPTURE_ROOT);
        self::configureSessionDirectory(static fn()=>session_save_path(),static fn($p)=>session_save_path($p));
        if(ini_get('session.save_handler')!=='files'||ini_get('session.auto_start')!=='0')throw new RuntimeException('Isolated file sessions required');
        foreach(['session.use_strict_mode'=>'1','session.use_only_cookies'=>'1','session.use_trans_sid'=>'0'] as $name=>$value){
            ini_set($name,$value);if(ini_get($name)!==$value)throw new RuntimeException('Session security settings refused');
        }
        $settings=[
            'OROCONNECT_SMTP_HOST'=>'local-inert.invalid','OROCONNECT_SMTP_PORT'=>'2525',
            'OROCONNECT_SMTP_USERNAME'=>'local-inert','OROCONNECT_SMTP_PASSWORD'=>'local-inert',
            'OROCONNECT_SMTP_FROM_EMAIL'=>'no-reply@local.test','OROCONNECT_SMTP_FROM_NAME'=>'OroConnect local inert',
            // Nonempty invalid sentinels also prevent local-config fallback
            // on Windows, where an empty process value may appear absent.
            'OROCONNECT_SMS_API_KEY'=>'local-placeholder-disabled','OROCONNECT_SMS_DEVICE_ID'=>'local-placeholder-disabled',
        ];
        foreach($settings as $name=>$value)putenv($name.'='.$value);
        self::assertEffectiveSettings($settings,static fn(string $name)=>getenv($name));
        require_once dirname(__DIR__,2).'/helpers/NotificationConfig.php';
        $mail=NotificationConfig::mail();
        if($mail['host']!=='local-inert.invalid'||$mail['port']!==2525)throw new RuntimeException('Inert settings unavailable');
        self::assertSmsDisabled(static fn()=>NotificationConfig::sms());
        require_once dirname(__DIR__,2).'/helpers/security.php';
        $security=oroconnect_security_config();
        if($security['environment']!=='development'||$security['trusted_proxies']!==[]||$security['api_origin']!=='http://localhost')throw new RuntimeException('Direct local security configuration required');
        $GLOBALS['oroconnect_local_apache_capture']=self::CAPTURE_ROOT;
        define('OROCONNECT_LOCAL_APACHE_ACTIVE',true);
        require_once __DIR__.'/InertMailer.php';
    }

    /** No sessions, CSRF tokens, deliveries or database records are created. */
    public static function readiness(PDO $pdo):array
    {
        self::assertLoopback($_SERVER);
        require_once dirname(__DIR__,2).'/services/RegistrationAutoApprovalConfiguration.php';
        require_once dirname(__DIR__,2).'/helpers/session.php';
        $identity=$pdo->query('SELECT DATABASE() AS database_name,@@port AS port,@@datadir AS data_directory')->fetch(PDO::FETCH_ASSOC);
        $active=defined('OROCONNECT_LOCAL_APACHE_ACTIVE') && OROCONNECT_LOCAL_APACHE_ACTIVE===true;
        $inert=$active && class_exists('PHPMailer\\PHPMailer\\PHPMailer',false) && defined('PHPMailer\\PHPMailer\\PHPMailer::LOCAL_INERT_TRANSPORT');
        $approval=RegistrationAutoApprovalConfiguration::status($pdo);
        return ['scope'=>'local_apache_readiness','sapi'=>PHP_SAPI,'php_ini'=>php_ini_loaded_file(),
            'environment'=>getenv('OROCONNECT_ENV')?:'unset','approval_mode'=>getenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL')?:'unset',
            'profile'=>getenv('OROCONNECT_LOCAL_APACHE_PROFILE')?:'unset','identity'=>$identity,
            'approval'=>$approval,
            'upload_root'=>getenv('OROCONNECT_TEST_UPLOAD_ROOT'),'session_save_path'=>session_save_path(),
            'session_cookie_name'=>oroconnect_session_name(),'cookie_options'=>oroconnect_cookie_options(),
            'session_handler'=>ini_get('session.save_handler'),'session_auto_start'=>ini_get('session.auto_start'),
            'session_strict_mode'=>ini_get('session.use_strict_mode'),'session_cookie_only'=>ini_get('session.use_only_cookies'),
            'private_profile_active'=>$active,'inert_mail_loaded'=>$inert,'sms_configuration_disabled'=>$active,
            'csrf_required_for_mutations'=>true,'csrf_challenge_issued'=>false,'session_started'=>session_status()===PHP_SESSION_ACTIVE,
            'http_mutation_performed'=>false,'ready_for_local_activation'=>$active && $inert && $approval['enabled']];
    }
}

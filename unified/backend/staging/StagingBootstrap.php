<?php
declare(strict_types=1);

require_once __DIR__.'/StagingCaptureRetention.php';

final class StagingBootstrap
{
    public const PROFILE='staging-v1';
    public const DATABASE='oroconnect_acceptance_local';
    public const HOST='127.0.0.1';
    public const PORT='3317';
    public const API_ORIGIN='https://oroconnect-staging.test:8443';
    public const ADMIN_ORIGIN='https://oroconnect-staging.test:8444';
    public const DATA_DIR='C:/xampp/oroconnect-staging/mariadb/data';
    public const PRIVATE_ROOT='C:/xampp/oroconnect-staging/private';
    public const CONFIG_FILE='C:/xampp/oroconnect-staging/config/staging.php';
    public const SECRET_FILE='C:/xampp/oroconnect-staging/config/staging-db-secret.dpapi';

    private static ?array $activeConfig=null;

    /** Validate without connecting to MariaDB. */
    public static function validateConfig(array $config):array
    {
        $required=['profile','environment','db_host','db_port','db_name','db_user','db_secret_file','expected_datadir',
            'api_origin','admin_origin','session_name','session_path','upload_root','log_root','mail_capture_root',
            'sms_capture_root','synthetic_sms_recipients','notification_mode','capture_manifest'];
        if(array_diff(array_keys($config),$required)!==[])throw new InvalidArgumentException('Unexpected staging configuration key.');
        foreach($required as $key)if(!array_key_exists($key,$config))throw new InvalidArgumentException('Staging configuration incomplete.');
        if($config['profile']!==self::PROFILE || $config['environment']!=='staging'
            || $config['db_host']!==self::HOST || (string)$config['db_port']!==self::PORT
            || $config['db_name']!==self::DATABASE
            || !is_string($config['db_user']) || $config['db_user']!=='oroconnect_acceptance_app'
            || $config['db_secret_file']!==self::SECRET_FILE
            || self::protectedDatabase((string)$config['db_name'])
            || self::normalizePath((string)$config['expected_datadir'])!==self::normalizePath(self::DATA_DIR)
            || $config['api_origin']!==self::API_ORIGIN || $config['admin_origin']!==self::ADMIN_ORIGIN
            || $config['notification_mode']!=='private-file-capture-v1'
            || !preg_match('/^oroconnect_staging_[A-Za-z0-9_]{1,48}$/D',(string)$config['session_name'])) {
            throw new InvalidArgumentException('Staging identity refused.');
        }
        foreach(['session_path'=>'sessions','upload_root'=>'uploads','log_root'=>'logs','mail_capture_root'=>'mail-capture','sms_capture_root'=>'sms-capture'] as $key=>$leaf) {
            $expected=self::PRIVATE_ROOT.'/'.$leaf;
            if(!is_string($config[$key]) || self::normalizePath($config[$key])!==self::normalizePath($expected)
                || str_contains($config[$key],'..') || str_contains($config[$key],'://') || str_starts_with($config[$key],'\\')) {
                throw new InvalidArgumentException('Staging storage refused.');
            }
        }
        if(!is_array($config['synthetic_sms_recipients']) || !array_is_list($config['synthetic_sms_recipients'])
            || $config['synthetic_sms_recipients']===[] || count($config['synthetic_sms_recipients'])>32)throw new InvalidArgumentException('Synthetic SMS allowlist required.');
        $seenRecipients=[];
        foreach($config['synthetic_sms_recipients'] as $recipient){
            if(!is_string($recipient) || !preg_match('/^(?:STAGING-SMS-[A-Z0-9_-]{1,48}|09000000000)$/D',$recipient)
                || isset($seenRecipients[$recipient]))throw new InvalidArgumentException('Synthetic SMS recipient refused.');
            $seenRecipients[$recipient]=true;
        }
        if (!is_array($config['capture_manifest'])) throw new InvalidArgumentException('Synthetic capture manifest refused.');
        StagingCaptureRetention::validateManifest($config['capture_manifest']);
        return $config;
    }

    /** Compare identity values returned by the already-open, explicitly configured PDO. */
    public static function assertDatabaseIdentity(array $identity,array $config):bool
    {
        $config=self::validateConfig($config);
        if(($identity['database']??null)!==$config['db_name'] || (string)($identity['port']??'')!==self::PORT
            || !is_string($identity['account']??null) || !str_starts_with($identity['account'],$config['db_user'].'@')
            || self::normalizePath((string)($identity['datadir']??''))!==self::normalizePath($config['expected_datadir'])) {
            throw new RuntimeException('Staging database identity mismatch.');
        }
        return true;
    }

    public static function assertLeastPrivilegeGrants(array $grants):bool
    {
        if($grants===[])throw new RuntimeException('Staging grants unavailable.');
        $hasSchemaGrant=false;
        foreach($grants as $grant){
            if(!is_string($grant))throw new RuntimeException('Staging grants unavailable.');
            $g=strtoupper(trim($grant));
            if(str_contains($g,'GRANT OPTION') || str_contains($g,'PROXY'))throw new RuntimeException('Staging database grants refused.');
            if(str_starts_with($g,'GRANT USAGE ON *.*'))continue;
            if(!preg_match('/^GRANT (SELECT|INSERT|UPDATE|DELETE)(, (SELECT|INSERT|UPDATE|DELETE))* ON `OROCONNECT_ACCEPTANCE_LOCAL`\.\*/',$g)
                )throw new RuntimeException('Staging database grants refused.');
            $hasSchemaGrant=true;
        }
        if(!$hasSchemaGrant)throw new RuntimeException('Staging application grants unavailable.');
        return true;
    }

    public static function assertProcessEnvironment(array $environment,array $config):bool
    {
        $config=self::validateConfig($config);
        if(($environment['OROCONNECT_STAGING_PROFILE']??null)!==self::PROFILE
            || (($environment['OROCONNECT_ENV']??'staging')!=='staging'))throw new RuntimeException('Staging process identity refused.');
        foreach(['OROCONNECT_TEST_DB_HOST'=>'db_host','OROCONNECT_TEST_DB_PORT'=>'db_port','OROCONNECT_TEST_DB_NAME'=>'db_name','OROCONNECT_TEST_DB_USER'=>'db_user'] as $env=>$key){
            if(isset($environment[$env]) && $environment[$env]!=='' && $environment[$env]!==$config[$key])throw new RuntimeException('Staging process setting conflict.');
        }
        if(isset($environment['OROCONNECT_TEST_DB_PASS']) && trim($environment['OROCONNECT_TEST_DB_PASS'])!=='')throw new RuntimeException('Staging process setting conflict.');
        foreach(['OROCONNECT_API_ORIGIN'=>$config['api_origin'],'OROCONNECT_CORS_ORIGINS'=>$config['admin_origin'],
            'OROCONNECT_TEST_SESSION_NAME'=>$config['session_name'],'OROCONNECT_TEST_UPLOAD_ROOT'=>$config['upload_root']] as $env=>$expected){
            if(isset($environment[$env]) && $environment[$env]!=='' && $environment[$env]!==$expected)throw new RuntimeException('Staging process setting conflict.');
        }
        if(isset($environment['OROCONNECT_TRUSTED_PROXIES']) && $environment['OROCONNECT_TRUSTED_PROXIES']!=='')throw new RuntimeException('Staging proxy setting refused.');
        foreach(['OROCONNECT_SMTP_HOST','OROCONNECT_SMTP_PORT','OROCONNECT_SMTP_USERNAME','OROCONNECT_SMTP_PASSWORD',
            'OROCONNECT_SMTP_FROM_EMAIL','OROCONNECT_SMTP_FROM_NAME','OROCONNECT_SMS_API_KEY','OROCONNECT_SMS_DEVICE_ID'] as $providerKey){
            if(isset($environment[$providerKey]) && trim($environment[$providerKey])!=='')throw new RuntimeException('Provider configuration refused in staging.');
        }
        foreach(['OROCONNECT_LOCAL_APACHE_PROFILE','OROCONNECT_LOCAL_APACHE_ACTIVE','OROCONNECT_FUNC_TEST_CONFIG'] as $isolatedProfileKey){
            if(isset($environment[$isolatedProfileKey]) && trim($environment[$isolatedProfileKey])!=='')throw new RuntimeException('Conflicting isolated profile refused.');
        }
        if(($environment['OROCONNECT_E2E_MODE']??'')==='1' || ($environment['OROCONNECT_NOTIFICATION_ALLOW_DELIVERY']??'')==='1')throw new RuntimeException('Conflicting delivery or test profile refused.');
        return true;
    }

    public static function assertRequestContext(array $server):bool
    {
        if(strtolower((string)($server['HTTPS']??''))!=='on'
            || strtolower((string)($server['HTTP_HOST']??''))!=='oroconnect-staging.test:8443'
            || isset($server['HTTP_FORWARDED']) || isset($server['HTTP_X_FORWARDED_FOR'])
            || isset($server['HTTP_X_FORWARDED_HOST']) || isset($server['HTTP_X_FORWARDED_PROTO'])) {
            throw new RuntimeException('Staging request boundary refused.');
        }
        $origin=(string)($server['HTTP_ORIGIN']??'');
        if($origin!=='' && !in_array($origin,[self::API_ORIGIN,self::ADMIN_ORIGIN],true))throw new RuntimeException('Staging request origin refused.');
        return true;
    }

    /** Load and validate the private process profile before calling the shared router. */
    public static function boot():void
    {
        if(PHP_SAPI!=='apache2handler' || getenv('OROCONNECT_STAGING_PROFILE')!==self::PROFILE)throw new RuntimeException('Staging process refused.');
        self::assertRequestContext($_SERVER);
        if(is_link(self::CONFIG_FILE) || realpath(self::CONFIG_FILE)===false
            || self::normalizePath((string)realpath(self::CONFIG_FILE))!==self::normalizePath(self::CONFIG_FILE))throw new RuntimeException('Staging configuration path refused.');
        $raw=require self::CONFIG_FILE;
        if(!is_array($raw))throw new RuntimeException('Staging configuration unavailable.');
        $config=self::validateConfig($raw);
        require_once __DIR__.'/WindowsDpapiSecretProvider.php';
        $process=[];
        foreach(['OROCONNECT_STAGING_PROFILE','OROCONNECT_ENV','OROCONNECT_TEST_DB_HOST','OROCONNECT_TEST_DB_PORT','OROCONNECT_TEST_DB_NAME',
            'OROCONNECT_TEST_DB_USER','OROCONNECT_TEST_DB_PASS','OROCONNECT_API_ORIGIN','OROCONNECT_CORS_ORIGINS','OROCONNECT_TRUSTED_PROXIES',
            'OROCONNECT_TEST_SESSION_NAME','OROCONNECT_TEST_UPLOAD_ROOT','OROCONNECT_SMTP_HOST','OROCONNECT_SMTP_PORT',
            'OROCONNECT_SMTP_USERNAME','OROCONNECT_SMTP_PASSWORD','OROCONNECT_SMTP_FROM_EMAIL','OROCONNECT_SMTP_FROM_NAME',
            'OROCONNECT_SMS_API_KEY','OROCONNECT_SMS_DEVICE_ID','OROCONNECT_LOCAL_APACHE_PROFILE','OROCONNECT_LOCAL_APACHE_ACTIVE',
            'OROCONNECT_FUNC_TEST_CONFIG','OROCONNECT_E2E_MODE','OROCONNECT_NOTIFICATION_ALLOW_DELIVERY'] as $key){$value=getenv($key);if($value!==false)$process[$key]=$value;}
        self::assertProcessEnvironment($process,$config);
        self::assertPrivateDirectory($config['session_path']);
        self::assertPrivateDirectory($config['upload_root']);
        self::assertPrivateDirectory($config['log_root']);
        self::assertPrivateDirectory($config['mail_capture_root']);
        self::assertPrivateDirectory($config['sms_capture_root']);

        if(function_exists('getDatabase'))throw new RuntimeException('Staging database bootstrap ordering refused.');
        require_once __DIR__.'/StagingPdoProvider.php';
        $secret=WindowsDpapiSecretProvider::read($config['db_secret_file']);
        try {
            foreach(['OROCONNECT_ENV'=>'staging','OROCONNECT_API_ORIGIN'=>$config['api_origin'],
                'OROCONNECT_CORS_ORIGINS'=>$config['admin_origin'],'OROCONNECT_TRUSTED_PROXIES'=>'',
                'OROCONNECT_TEST_SESSION_NAME'=>$config['session_name'],'OROCONNECT_TEST_UPLOAD_ROOT'=>$config['upload_root']] as $name=>$value){
                if(!@putenv($name.'='.$value))throw new RuntimeException('Staging process setup failed.');
            }
            $pdo=StagingPdoProvider::connect($config,$secret);
        } catch(Throwable) {
            throw new RuntimeException('Staging database connection failed.');
        } finally {
            if(function_exists('sodium_memzero')){
                try {
                    sodium_memzero($secret);
                } catch(Throwable) {
                    // Best effort only; preserve the generic bootstrap outcome.
                }
            }
            unset($secret);
        }
        $identity=$pdo->query('SELECT DATABASE() AS database, @@port AS port, @@datadir AS datadir, CURRENT_USER() AS account')->fetch(PDO::FETCH_ASSOC);
        if(!is_array($identity))throw new RuntimeException('Staging database identity unavailable.');
        self::assertDatabaseIdentity($identity,$config);
        $grantRows=$pdo->query('SHOW GRANTS FOR CURRENT_USER')->fetchAll(PDO::FETCH_COLUMN);
        self::assertLeastPrivilegeGrants($grantRows);
        self::configureSession($config);
        StagingPdoProvider::install($pdo);
        self::$activeConfig=$config;
        if(!defined('OROCONNECT_STAGING_ACTIVE'))define('OROCONNECT_STAGING_ACTIVE',true);
    }

    private static function activeConfig():array
    {
        if(!defined('OROCONNECT_STAGING_ACTIVE') || OROCONNECT_STAGING_ACTIVE!==true || self::$activeConfig===null)throw new RuntimeException('Validated staging profile required.');
        return self::$activeConfig;
    }

    public static function notificationConfig():array
    {
        $config=self::activeConfig();
        return ['mail_capture_root'=>$config['mail_capture_root'],'sms_capture_root'=>$config['sms_capture_root'],
            'synthetic_sms_recipients'=>$config['synthetic_sms_recipients'],'notification_mode'=>$config['notification_mode'],
            'capture_manifest'=>$config['capture_manifest']];
    }

    public static function assertPrivateDirectory(string $path):void
    {
        $real=realpath($path);$expected=self::normalizePath($path);
        if(!$real || !is_dir($real) || !is_readable($real) || !is_writable($real) || self::normalizePath($real)!==$expected)throw new RuntimeException('Staging private storage refused.');
        for($cursor=$real;dirname($cursor)!==$cursor;$cursor=dirname($cursor)){
            if(is_link($cursor) || realpath($cursor)===false || self::normalizePath((string)realpath($cursor))!==self::normalizePath($cursor))throw new RuntimeException('Staging storage alias refused.');
        }
    }

    private static function configureSession(array $config):void
    {
        if(session_status()!==PHP_SESSION_NONE)throw new RuntimeException('Staging session started too early.');
        $current=session_save_path();
        if(self::normalizePath($current)!==self::normalizePath($config['session_path'])){
            if(!ini_set('session.save_path',$config['session_path']))throw new RuntimeException('Staging session storage refused.');
        }
        if(self::normalizePath(session_save_path())!==self::normalizePath($config['session_path']))throw new RuntimeException('Staging session storage mismatch.');
        foreach(['session.use_strict_mode'=>'1','session.use_only_cookies'=>'1','session.use_trans_sid'=>'0','session.auto_start'=>'0'] as $key=>$value){
            if(ini_get($key)!==$value && ini_set($key,$value)===false)throw new RuntimeException('Staging session security refused.');
            if(ini_get($key)!==$value)throw new RuntimeException('Staging session security mismatch.');
        }
    }

    private static function protectedDatabase(string $name):bool
    {
        return in_array(strtolower($name),['oroconnect_db','oroconnect_restore_test','oroconnect_func_test','oroconnect_e2e_test'],true);
    }
    private static function normalizePath(string $path):string
    {
        return strtolower(rtrim(str_replace('\\','/',trim($path)),'/'));
    }
}

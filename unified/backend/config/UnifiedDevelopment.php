<?php
declare(strict_types=1);
require_once __DIR__.'/CoreReleasePolicy.php';
require_once __DIR__.'/../services/BasicRegistrationProductionPolicy.php';

/** This candidate has no default database, provider or production admission. */
final class UnifiedDevelopment
{
    public static function configuration(): array
    {
        $path = getenv('OROCONNECT_UNIFIED_CONFIG');
        if (!is_string($path) || $path === '' || !is_file($path) || is_link($path)) {
            throw new RuntimeException('UNIFIED_DEVELOPMENT_CONFIGURATION_REQUIRED');
        }
        $raw = file_get_contents($path);
        if ($raw === false || strlen($raw) > 16384) throw new RuntimeException('UNIFIED_CONFIGURATION_INVALID');
        $c = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        if(is_array($c)&&($c['environment']??null)==='official-release'){
            require_once __DIR__.'/../services/kyc/RegistrationRuntimeConfiguration.php';
            $pin=getenv('OROCONNECT_UNIFIED_CONFIG_SHA256');
            if(!is_string($pin)||!hash_equals($pin,hash('sha256',$raw))||RegistrationRuntimeConfiguration::privateBytes($path,16384)!==$raw)throw new RuntimeException('UNIFIED_REVIEWED_CONFIGURATION_PIN_REQUIRED');
            $c=RegistrationReleaseAdmission::normalize($c);
        }
        if(is_array($c)&&($c['environment']??null)==='genuine-development'){
            require_once __DIR__.'/../services/kyc/RegistrationRuntimeConfiguration.php';
            $pin=getenv('OROCONNECT_UNIFIED_CONFIG_SHA256');
            if(!is_string($pin)||!preg_match('/^[a-f0-9]{64}$/D',$pin)||!hash_equals($pin,hash('sha256',$raw))
                ||RegistrationRuntimeConfiguration::privateBytes($path,16384)!==$raw)throw new RuntimeException('UNIFIED_REVIEWED_CONFIGURATION_PIN_REQUIRED');
        }
        self::validate($c);
        return $c;
    }

    public static function validate(mixed $c): void
    {
        require_once __DIR__.'/LocalhostDemo.php';
        if (is_array($c)&&LocalhostDemo::active($c)) { LocalhostDemo::validate($c);return; }
        if(is_array($c)&&isset($c['_official_release'])){
            RegistrationReleaseAdmission::verify($c);
            if(!CoreReleasePolicy::active($c)&&!BasicRegistrationProductionPolicy::active($c))RegistrationRuntimeConfiguration::load($c);
            return;
        }
        $genuine=is_array($c)&&($c['environment']??null)==='genuine-development';
        if (!is_array($c) || !in_array($c['environment']??null,['isolated-development','genuine-development'],true)
            || ($c['production_enabled'] ?? null) !== false
            || ($c['provider_dispatch_enabled'] ?? null) !== $genuine
            || ($c['mail_transport'] ?? null) !== ($genuine?'smtp':'fake')
            || ($c['db_host'] ?? null) !== '127.0.0.1'
            || !is_int($c['db_port'] ?? null) || $c['db_port'] < 1024 || $c['db_port'] > 65535
            || in_array($c['db_port'], [3306,33938], true)
            || !preg_match('/^oroconnect_defense2_unified_[a-f0-9]{16}$/D', $c['db_name'] ?? '')
            || !preg_match('/^oc_unified_[a-f0-9]{8}$/D', $c['db_user'] ?? '')
            || !is_string($c['db_password'] ?? null) || strlen($c['db_password']) < 24
            || !is_string($c['private_datadir'] ?? null) || !is_dir($c['private_datadir'])
            || !is_string($c['private_root'] ?? null) || !is_dir($c['private_root'])
            || is_link($c['private_root']) || is_link($c['private_datadir'])
            || !str_contains(str_replace('\\','/', $c['private_datadir']), '/oroconnect-unified-')) {
            throw new RuntimeException('UNIFIED_ISOLATION_NOT_ESTABLISHED');
        }
        $root=strtolower(str_replace('\\','/',realpath($c['private_root'])));
        $data=strtolower(str_replace('\\','/',realpath($c['private_datadir'])));
        if (!str_contains($root,'/oroconnect-unified-') || str_contains($root,'/htdocs/')
            || !str_starts_with($data,$root.'/') || !is_string($c['review_key']??null)
            || !preg_match('/^[a-f0-9]{64}$/D',$c['review_key'])) throw new RuntimeException('UNIFIED_PRIVATE_STORAGE_REQUIRED');
        if($genuine){require_once __DIR__.'/../services/kyc/RegistrationRuntimeConfiguration.php';RegistrationRuntimeConfiguration::load($c);}
    }

    public static function admitHttp(): void
    {
        $c=self::configuration();
        $a=$c['environment']==='genuine-development'&&!CoreReleasePolicy::active($c)&&!BasicRegistrationProductionPolicy::active($c)?RegistrationRuntimeConfiguration::load($c):null;
        require_once __DIR__.'/RegistrationHttpAdmission.php';
        if (!RegistrationHttpAdmission::admitted($c,$_SERVER,PHP_SAPI,$a)
            || getenv('OROCONNECT_MODULE01A_PROFILE') || getenv('OROCONNECT_STAGING_PROFILE') || getenv('OROCONNECT_LINUX_ACCEPTANCE_PROFILE')) {
            throw new RuntimeException('UNIFIED_HTTP_BOUNDARY_REFUSED');
        }
        if(!defined('OROCONNECT_UNIFIED_ACTIVE'))define('OROCONNECT_UNIFIED_ACTIVE',true);
    }

    public static function database(): PDO
    {
        $c = self::configuration();
        $pdo = new PDO('mysql:host=127.0.0.1;port='.$c['db_port'].';dbname='.$c['db_name'].';charset=utf8mb4',
            $c['db_user'], $c['db_password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_TIMEOUT=>3]);
        self::initializeDatabase($pdo,$c);
        return $pdo;
    }
    /** Configure only this new connection; retain the server's other SQL modes. */
    public static function initializeDatabase(PDO $pdo,array $c): void
    {
        $pdo->exec("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_ALL_TABLES')");
        self::verifyDatabase($pdo,$c);
        $pdo->exec("SET SESSION time_zone = '+00:00'");
    }
    public static function identityCipher(): IdentityEvidenceCipher
    {
        require_once __DIR__.'/../services/IdentityEvidenceCipher.php';
        $c=self::configuration();$path=$c['identity_key_file']??null;
        if(!is_string($path)||is_link($path)||!is_file($path)||filesize($path)!==32
            ||str_contains(strtolower(str_replace('\\','/',realpath($path))),'/htdocs/'))throw new RuntimeException('UNIFIED_PRIVATE_IDENTITY_KEY_REQUIRED');
        $key=file_get_contents($path);if(!is_string($key)||strlen($key)!==32)throw new RuntimeException('UNIFIED_PRIVATE_IDENTITY_KEY_REQUIRED');
        return new IdentityEvidenceCipher($key,$c['identity_key_id']??'');
    }
    public static function verifyDatabase(PDO $pdo,?array $c=null): void
    {
        $c??=self::configuration();
        $live = $pdo->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir,CURRENT_USER() AS account,@@foreign_key_checks AS fk,@@check_constraint_checks AS ck,@@sql_mode AS mode')->fetch(PDO::FETCH_ASSOC);
        if (($live['db'] ?? null) !== $c['db_name'] || (int)$live['port'] !== $c['db_port']
            || realpath($live['datadir']) !== realpath($c['private_datadir'])
            || $live['account']!==$c['db_user'].'@127.0.0.1' || (int)$live['fk']!==1 || (int)$live['ck']!==1
            || !str_contains($live['mode'],'STRICT_ALL_TABLES')) {
            throw new RuntimeException('UNIFIED_LIVE_DATABASE_IDENTITY_MISMATCH');
        }
    }
}

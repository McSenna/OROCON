<?php
declare(strict_types=1);
require_once __DIR__.'/../config/UnifiedDevelopment.php';
/** Existing intake interfaces on the unified private configuration, never a retired lab. */
final class Module01AProfile
{
    public const ORIGIN='http://127.0.0.1:33939';
    public static function root():string {
        $c=UnifiedDevelopment::configuration();
        if(PHP_SAPI!=='cli')UnifiedDevelopment::admitHttp();
        return realpath($c['private_root']);
    }
    public static function config():array {return UnifiedDevelopment::configuration();}
    public static function db():PDO {return UnifiedDevelopment::database();}
    public static function control():PDO {
        $c=self::config();$token=getenv('OROCONNECT_UNIFIED_NATIVE_SETUP');
        if(PHP_SAPI!=='cli'||$c['environment']!=='isolated-development'||!is_string($token)||strlen($token)!==64||!hash_equals($c['setup_token']??'',$token))throw new RuntimeException('NO_CONTROL_CONNECTION_IN_APPLICATION');
        $db=self::db();if((int)$db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()!==0)throw new RuntimeException('UNIFIED_FRESH_SCHEMA_REQUIRED');return $db;
    }
    public static function verify(PDO $db,bool $control=false):void {
        if($control)throw new RuntimeException('NO_CONTROL_CONNECTION_IN_APPLICATION');
        UnifiedDevelopment::verifyDatabase($db);
    }
    public static function deliver(#[SensitiveParameter] string $email,#[SensitiveParameter] string $code):bool {
        $c=self::config();if($c['environment']==='genuine-development'){
            require_once __DIR__.'/../services/RegistrationGenuineIntakeAuthorization.php';return RegistrationGenuineIntakeAuthorization::deliver($c,$email,$code,true);
        }
        $demo=($c['localhost_demo']??null)===true;
        if(($demo?filter_var($email,FILTER_VALIDATE_EMAIL)===false||!preg_match('/@(fixture\.invalid|gmail\.com)$/Di',$email):!str_ends_with($email,'@fixture.invalid'))||!preg_match('/^[0-9]{6}$/D',$code))throw new RuntimeException('UNIFIED_FAKE_DELIVERY_ONLY');
        $dir=self::root().'/inbox';
        if(is_link($dir)||!is_dir($dir))throw new RuntimeException('UNIFIED_INBOX_UNAVAILABLE');
        $f=fopen($dir.'/'.bin2hex(random_bytes(16)).'.json','xb');
        if(!$f)throw new RuntimeException('UNIFIED_INBOX_UNAVAILABLE');
        try{$body=json_encode(['email'=>$email,'code'=>$code],JSON_THROW_ON_ERROR);return fwrite($f,$body)===strlen($body)&&fflush($f);}
        finally{fclose($f);}
    }
}

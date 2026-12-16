from pathlib import Path
root=Path(__file__).resolve().parents[1]
profile='''<?php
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
    public static function control():PDO {throw new RuntimeException('NO_CONTROL_CONNECTION_IN_APPLICATION');}
    public static function verify(PDO $db,bool $control=false):void {
        if($control)throw new RuntimeException('NO_CONTROL_CONNECTION_IN_APPLICATION');
        UnifiedDevelopment::verifyDatabase($db);
    }
    public static function deliver(#[SensitiveParameter] string $email,#[SensitiveParameter] string $code):bool {
        if(!str_ends_with($email,'@fixture.invalid')||!preg_match('/^[0-9]{6}$/D',$code))throw new RuntimeException('UNIFIED_FAKE_DELIVERY_ONLY');
        $dir=self::root().'/inbox';
        if(is_link($dir)||!is_dir($dir))throw new RuntimeException('UNIFIED_INBOX_UNAVAILABLE');
        $f=fopen($dir.'/'.bin2hex(random_bytes(16)).'.json','xb');
        if(!$f)throw new RuntimeException('UNIFIED_INBOX_UNAVAILABLE');
        try{$body=json_encode(['email'=>$email,'code'=>$code],JSON_THROW_ON_ERROR);return fwrite($f,$body)===strlen($body)&&fflush($f);}
        finally{fclose($f);}
    }
}
'''
(root/'backend/integration/Profile.php').write_text(profile,encoding='utf-8',newline='\n')
print('UNIFIED_PROFILE_COMPOSED_NO_DATABASE_CONNECTION')

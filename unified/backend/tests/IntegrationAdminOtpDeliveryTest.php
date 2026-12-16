<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/BasicRegistrationProductionPolicy.php';

// Use the actual integration controller override and profile implementation.
// Only private configuration and the parent's mail port are substituted. No
// application bootstrap, credentials, database, SMTP or production admission.
final class UnifiedDevelopment {
    public static array $fixture=[];
    public static bool $fail=false;
    public static function configuration():array {
        if(self::$fail)throw new RuntimeException('FICTIONAL_CONFIGURATION_REFUSED');
        return self::$fixture;
    }
}
class AuthController {
    public static int $mailCalls=0;
    public static bool $mailResult=true;
    protected static function deliverAdminOtp(string $to,#[SensitiveParameter]string $code):bool {
        self::$mailCalls++;return self::$mailResult;
    }
    public static function issue(string $to,#[SensitiveParameter]string $code):bool {
        return static::deliverAdminOtp($to,$code);
    }
}
$profile=file_get_contents(__DIR__.'/../integration/Profile.php');
$start=strpos($profile,'final class Module01AProfile');
if($start===false)throw new RuntimeException('ACTUAL_PROFILE_CLASS_REQUIRED');
eval(substr($profile,$start));
$router=file_get_contents(__DIR__.'/../integration/router.php');
$start=strpos($router,'final class IntegrationAuthController');
$end=strpos($router,'function integrationBody(',$start);
if($start===false||$end===false)throw new RuntimeException('ACTUAL_CONTROLLER_OVERRIDE_REQUIRED');
eval(substr($router,$start,$end-$start));
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void {
    if(!$ok)throw new RuntimeException($label);$checks++;
};
$root=sys_get_temp_dir().'/oroconnect-unified-admin-mail-'.bin2hex(random_bytes(8));
mkdir($root,0700);mkdir($root.'/inbox',0700);
try {
    $base=['environment'=>'official-release','private_root'=>$root,
        'release_scope'=>BasicRegistrationProductionPolicy::SCOPE,
        '_official_release'=>['release_scope'=>BasicRegistrationProductionPolicy::SCOPE]];
    UnifiedDevelopment::$fixture=$base;
    $check(IntegrationAuthController::issue('authorized@example.invalid','123456'),'BASIC_ADMIN_OTP_MUST_USE_EXISTING_PARENT_MAIL_PORT');
    $check(AuthController::$mailCalls===1,'BASIC_ADMIN_NATIVE_MAIL_PORT_CALLED_ONCE');
    $check(glob($root.'/inbox/*')===[],'BASIC_ADMIN_MUST_NOT_CAPTURE_LOCAL_OTP');
    // Admission normalizes official configuration into genuine-development.
    UnifiedDevelopment::$fixture['environment']='genuine-development';
    $check(IntegrationAuthController::issue('authorized@example.invalid','123456'),'NORMALIZED_BASIC_SCOPE_MUST_KEEP_NATIVE_MAIL');
    $check(AuthController::$mailCalls===2,'NORMALIZED_BASIC_MAIL_ONCE');
    AuthController::$mailResult=false;
    $check(!IntegrationAuthController::issue('authorized@example.invalid','123456'),'FAILED_NATIVE_MAIL_MUST_REMAIN_FAILURE');
    $check(glob($root.'/inbox/*')===[],'NO_CAPTURE_FALLBACK_AFTER_NATIVE_MAIL_FAILURE');
    AuthController::$mailResult=true;
    foreach(['missing-server-scope','missing-release-scope','unknown-scope']as $fault){
        UnifiedDevelopment::$fixture=$base;
        if($fault==='missing-server-scope')unset(UnifiedDevelopment::$fixture['release_scope']);
        if($fault==='missing-release-scope')unset(UnifiedDevelopment::$fixture['_official_release']);
        if($fault==='unknown-scope')UnifiedDevelopment::$fixture['release_scope']='unapproved';
        $before=AuthController::$mailCalls;$denied=false;
        try{IntegrationAuthController::issue('authorized@example.invalid','123456');}
        catch(RuntimeException){$denied=true;}
        $check($denied&&AuthController::$mailCalls===$before,'UNAPPROVED_SCOPE_MUST_NOT_GAIN_MAIL_PORT');
    }
    UnifiedDevelopment::$fixture=['environment'=>'isolated-development','private_root'=>$root];
    $before=AuthController::$mailCalls;
    $check(IntegrationAuthController::issue('admin@fixture.invalid','123456'),'LOCAL_FICTIONAL_CAPTURE_PRESERVED');
    $check(AuthController::$mailCalls===$before&&count(glob($root.'/inbox/*'))===1,'LOCAL_CAPTURE_CANNOT_SEND_REAL_MAIL');
    UnifiedDevelopment::$fail=true;$denied=false;
    try{IntegrationAuthController::issue('authorized@example.invalid','123456');}
    catch(RuntimeException){$denied=true;}
    $check($denied&&AuthController::$mailCalls===$before,'INVALID_CONFIGURATION_CANNOT_FALLBACK');
    echo json_encode(['status'=>'PASS','checks'=>$checks,'actual_override_and_profile_executed'=>true,
        'private_configuration_and_parent_mail_substituted'=>true,'real_email_sent'=>0,
        'database_connections'=>0,'native_web_runtime_tested'=>false,'production_changed'=>false]),PHP_EOL;
}finally{
    foreach(glob($root.'/inbox/*')as $file)if(is_file($file)&&!is_link($file))unlink($file);
    rmdir($root.'/inbox');rmdir($root);
}

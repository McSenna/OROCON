<?php
declare(strict_types=1);
// Prepared operator entry only. NO operation has been authorized by this file.
try{
    if(PHP_SAPI!=='cli'||getenv('OROCONNECT_RECOVERY_EXECUTE_APPROVED')!=='1'||count($argv)!==7||$argv[1]!=='--execute-reviewed-development-recovery')throw new RuntimeException();
    [$script,$flag,$action,$op,$intake,$evidence,$backup]=$argv;
    foreach([$op,$intake,$evidence,$backup]as $id)if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new RuntimeException();
    require_once __DIR__.'/../backend/config/UnifiedDevelopment.php';require_once __DIR__.'/../backend/services/RegistrationRecoveryRuntime.php';
    $c=UnifiedDevelopment::configuration();$a=RegistrationRuntimeConfiguration::inspect($c);
    if(($c['environment']??null)!=='genuine-development'||isset($c['_official_release']))throw new RuntimeException();
    RegistrationRecoveryRuntime::journal($c); // before DB opening
    define('OROCONNECT_UNIFIED_ACTIVE',true);$db=UnifiedDevelopment::database();
    $v=RegistrationRecoveryRuntime::run($db,$c,$a,$action,$op,$intake,$evidence,$backup);
    unset($v['events']);echo json_encode($v,JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable){fwrite(STDERR,"RECOVERY_STOP_PRESERVE_STATE_NO_AUTOMATIC_RETRY\n");exit(1);}

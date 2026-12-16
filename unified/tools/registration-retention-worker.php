<?php
declare(strict_types=1);
// Future separately authorized development operation ONLY. Not a test launcher.
// No execution/configuration switch is enabled by this source file.
try{
    if(PHP_SAPI!=='cli'||getenv('OROCONNECT_RETENTION_EXECUTE_APPROVED')!=='1'||count($argv)!==8
        ||$argv[1]!=='--execute-reviewed-development-retention')throw new RuntimeException();
    [$script,$flag,$action,$category,$intake,$evidence,$operation,$hold]=$argv;
    if(!in_array($action,['erase','retention_hold','retention_release','consent_withdrawn'],true)
        ||!in_array($category,['source_images','review_metadata','backup'],true))throw new RuntimeException();
    foreach([$intake,$evidence,$operation]as $id)if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new RuntimeException();
    if(($action==='retention_release'&&!preg_match('/^[a-f0-9]{32}$/D',$hold))||($action!=='retention_release'&&$hold!=='-'))throw new RuntimeException();
    require_once __DIR__.'/../backend/config/UnifiedDevelopment.php';
    require_once __DIR__.'/../backend/services/RegistrationRetentionWorker.php';
    $c=UnifiedDevelopment::configuration();
    if(($c['environment']??null)!=='genuine-development'||isset($c['_official_release']))throw new RuntimeException();
    $a=RegistrationRuntimeConfiguration::load($c);
    RegistrationRetentionWorker::plan($c,$a,$category,$action); // BEFORE any DB connection.
    define('OROCONNECT_UNIFIED_ACTIVE',true);
    $db=UnifiedDevelopment::database();
    $result=RegistrationRetentionWorker::run($db,$c,$a,$category,$action,$intake,$evidence,$operation,$hold==='-'?null:$hold);
    echo json_encode(['status'=>'LOCAL_OPERATION_RECORDED','action'=>$action,'category'=>$category,
        'state'=>$result['state']??null,'recorded'=>$result['recorded']??null,
        'provider_backup_erasure'=>'NOT_ASSERTED','production_operation'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
    exit(0);
}catch(Throwable){
    // A failed execution could already have reserved/deleted local bytes. Keep
    // original operation history; no automatic retry, compensation or cleanup.
    fwrite(STDERR,"RETENTION_STOP_PRESERVE_STATE_NO_RETRY\n");exit(1);
}

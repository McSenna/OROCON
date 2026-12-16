<?php
declare(strict_types=1);
/** Private, explicit operator only. No scheduled task is installed by this file. */
if(PHP_SAPI!=='cli')exit(78);
require_once __DIR__.'/../services/BasicRegistrationRetentionWorker.php';
require_once __DIR__.'/../config/UnifiedDevelopment.php';
require_once __DIR__.'/../helpers/paths.php';
try{
    if(getenv('OROCONNECT_BASIC_RETENTION_EXECUTION_ENABLED')!=='1')throw new RuntimeException('BASIC_RETENTION_PRIVATE_CLI_ONLY');
    $action=$argv[1]??'';$category=$argv[2]??'';
    if(($action==='initialize'&&$argc!==3)||($action!=='initialize'&&!in_array($argc,[6,7],true)))throw new RuntimeException('BASIC_RETENTION_EXPLICIT_ARGUMENTS_REQUIRED');
    $p=BasicRegistrationPrivatePolicy::fromServer();$raw=$p->configuration();
    BasicRegistrationRetentionWorker::plan($raw,$p->artifacts(),$category,$action);
    if(!defined('OROCONNECT_UNIFIED_ACTIVE'))define('OROCONNECT_UNIFIED_ACTIVE',true);
    $db=UnifiedDevelopment::database();
    $result=BasicRegistrationRetentionWorker::run($db,$p,$category,$action,$argv[3]??'',$argv[4]??'',$argv[5]??'',$argv[6]??null);
    echo json_encode(['status'=>'BASIC_RETENTION_OPERATOR_COMPLETED','result'=>$result,'sms_sent'=>0,'email_sent'=>0,'automatic_retry'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){
    $code=preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'BASIC_RETENTION_STOP_PRESERVE';
    echo json_encode(['status'=>'STOP_PRESERVE_NO_RETRY','code'=>$code,'sms_sent'=>0,'email_sent'=>0,'automatic_retry'=>false]),PHP_EOL;exit(1);
}

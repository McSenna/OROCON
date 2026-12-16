<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PHP_OS_FAMILY!=='Linux' || $argc!==1) exit(2);
ini_set('display_errors','0');ini_set('log_errors','0');ini_set('zend.exception_ignore_args','1');
require_once __DIR__.'/../services/scheduled/ScheduledEmailRuntime.php';
require_once __DIR__.'/../services/scheduled/ScheduledEmailWorker.php';
try {
    // Refuse before a DB connection unless this exact bounded native unit owns us.
    ScheduledEmailRuntime::admitWorker();
    if (!defined('OROCONNECT_UNIFIED_ACTIVE')) define('OROCONNECT_UNIFIED_ACTIVE',true);
    $db=UnifiedDevelopment::database();$db->exec('SET SESSION max_statement_time=2');
    $queue=ScheduledEmailRuntime::queue($db,true);
    $r=(new ScheduledEmailWorker($queue,ScheduledEmailRuntime::transport($db)))->run(5,30);
    echo json_encode(['status'=>'SCHEDULED_EMAIL_SINGLE_PASS_FINISHED',...$r],JSON_THROW_ON_ERROR),PHP_EOL;
    exit($r['stop_reason']===null?0:1);
} catch (Throwable) {
    echo '{"status":"SCHEDULED_EMAIL_WORKER_STOP_PRESERVE","automatic_retry":false}',PHP_EOL;exit(1);
}

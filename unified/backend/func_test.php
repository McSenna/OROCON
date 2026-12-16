<?php

declare(strict_types=1);

/**
 * OROCONNECT DB-RECOVERY-9C - isolated functional-test backend entry (local only).
 *
 * Func-only URL examples:
 *   http://localhost/oroconnect/backend/func_test.php/<route>
 *   or call: http://localhost/oroconnect/backend/func_test.php/register
 *
 * Boots the fail-closed guard first: if the resolved database target is not
 * exactly the disposable local `oroconnect_func_test` on port 3307, the
 * request is refused before any controller runs. Production entry (index.php)
 * and the normal backend configuration are untouched.
 */

require_once __DIR__ . '/helpers/func_test_guard.php';

if (PHP_SAPI!=='cli' && !in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)) {
    http_response_code(403);exit;
}
$localReadiness=($_SERVER['REQUEST_METHOD']??'')==='GET' && ($_GET['__local_readiness']??null)==='1';
if(getenv('OROCONNECT_LOCAL_APACHE_PROFILE')!==false || $localReadiness){
    require_once __DIR__.'/synthetic/apache/LocalApacheEnvironment.php';
    try{LocalApacheEnvironment::assertLoopback($_SERVER);}catch(Throwable $e){http_response_code(403);exit;}
}

try {
    oroconnect_func_boot();
    if (getenv('OROCONNECT_LOCAL_APACHE_PROFILE')!==false || $localReadiness) {
        require_once __DIR__.'/synthetic/apache/LocalApacheEnvironment.php';
        LocalApacheEnvironment::assertLoopback($_SERVER);
        require_once __DIR__.'/config/database.php';
        $pdo=getDatabase();
        $identity=$pdo->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
        if($identity['db']!=='oroconnect_func_test'||(int)$identity['port']!==3307
            ||strtolower(str_replace('\\','/',$identity['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/')throw new RuntimeException('Synthetic identity refused');
        if(getenv('OROCONNECT_LOCAL_APACHE_PROFILE')!==false)LocalApacheEnvironment::boot($pdo);
        if($localReadiness){
            header('Content-Type: application/json');header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');
            echo json_encode(LocalApacheEnvironment::readiness($pdo),JSON_THROW_ON_ERROR);exit;
        }
    }
} catch (Throwable $e) {
    error_log('[func_test] guard refusal; details suppressed.');
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Functional-test backend unavailable.']);
    exit;
}

require __DIR__ . '/index.php';

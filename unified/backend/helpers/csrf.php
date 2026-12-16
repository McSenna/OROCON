<?php
declare(strict_types=1);
require_once __DIR__.'/session.php';

function oroconnect_csrf_token(): string
{
    oroconnect_session_start();
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || !preg_match('/^[a-f0-9]{64}$/D',$_SESSION['csrf_token'])) $_SESSION['csrf_token']=bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function oroconnect_csrf_valid(array $server,array $session,?array $config=null): bool
{
    if (!in_array(strtoupper((string)($server['REQUEST_METHOD']??'GET')),['POST','PUT','PATCH','DELETE'],true)) return true;
    $config??=oroconnect_security_config();
    if (isset($server['HTTP_ORIGIN']) && !in_array($server['HTTP_ORIGIN'],array_merge([$config['api_origin']],$config['cors_origins']),true)) return false;
    $expected=$session['csrf_token']??null;$actual=$server['HTTP_X_CSRF_TOKEN']??null;
    return is_string($expected) && is_string($actual) && preg_match('/^[a-f0-9]{64}$/D',$expected)===1 && hash_equals($expected,$actual);
}
function oroconnect_csrf_require(): void
{
    oroconnect_session_start();
    if (!oroconnect_csrf_valid($_SERVER,$_SESSION)) {
        require_once __DIR__.'/response.php';
        jsonResponse(false,'Request security validation failed. Refresh and try again.',['code'=>'CSRF_INVALID'],403);
    }
}

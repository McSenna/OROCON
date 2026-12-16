<?php
declare(strict_types=1);
// Never return false: PHP's built-in server must not serve any static file.
if (PHP_SAPI!=='cli-server' || !in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)
    || !in_array($_SERVER['HTTP_HOST']??'', ['localhost:8765','127.0.0.1:8765'],true)) { http_response_code(403);exit; }
header('Content-Type: application/json');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');
$origin=$_SERVER['HTTP_ORIGIN']??'';
if ($origin!=='' && !in_array($origin,['http://localhost:5173','http://localhost:8765'],true)) { http_response_code(403);exit; }
if ($origin!=='') { header('Access-Control-Allow-Origin: '.$origin);header('Access-Control-Allow-Credentials: true'); }
header('Vary: Origin');header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
$prefix='/oroconnect/backend/func_test.php';
$path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
if (!is_string($path) || !str_starts_with($path,$prefix.'/')) { http_response_code(403);exit; }
$route=substr($path,strlen($prefix)+1);
try {
    require_once __DIR__.'/Runtime.php';
    $runtime=Phase6bRuntime::load((string)getenv('OROCONNECT_PHASE6B_RUNTIME'));
    $runtime->requireInertProcess();$runtime->configure();$identity=$runtime->connect();
    require_once __DIR__.'/RegistrationSandbox.php';
    $sandbox=new Phase7bSandbox($runtime);
    $GLOBALS['phase6b_runtime']=$runtime;define('OROCONNECT_PHASE6B_INERT_BOOT',true);require __DIR__.'/Transport.php';
    $method=$_SERVER['REQUEST_METHOD']??'';
    $scoped=$sandbox->active();
    if ($scoped) header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS, POST');
    if (!$runtime->allowsMethod($method) && !($scoped && $method==='POST')) {
        http_response_code(423);echo json_encode(['success'=>false,'message'=>'Phase 6B prerequisites only; browser mutations are locked.']);exit;
    }
    if (($_SERVER['REQUEST_METHOD']??'')==='OPTIONS') { http_response_code(204);exit; }
    if ($route==='__phase6b/environment') {
        $metadata=$runtime->safeMetadata();
        $metadata['mutations']=$scoped?'scoped_registration_only':'locked';
        $metadata['automatic_approval']=$scoped?'synthetic_run_only':'disabled_for_this_http_runtime';
        $metadata['phase7b']=['grant_active'=>$sandbox->granted(),'fixtures_ready'=>$scoped,'executed_acceptance'=>false];
        echo json_encode(['success'=>true,'data'=>$metadata+['database'=>$identity,'native_network_disabled'=>true]],JSON_THROW_ON_ERROR);exit;
    }
    if ($method==='GET' && $route==='__phase7b/console' && $_GET===[]) {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; style-src 'self'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");
        readfile(__DIR__.'/registration-console.html');exit;
    }
    if ($method==='GET' && $route==='__phase7b/console.js' && $_GET===[]) { header('Content-Type: text/javascript; charset=utf-8');readfile(__DIR__.'/registration-console.js');exit; }
    if ($method==='GET' && $route==='__phase7b/scenarios' && $_GET===[]) {
        echo json_encode(['success'=>true,'data'=>['mutations'=>$scoped?'scoped':'locked','scenarios'=>$scoped?$sandbox->allowedPlan():$sandbox->plan(),'image_base64'=>base64_encode(Phase7bSandbox::syntheticPng())]],JSON_THROW_ON_ERROR);exit;
    }
    if ($scoped) {
        // A shared run lock drains before CLI revoke/cleanup; never a DB transaction.
        $runLock=$sandbox->lock(false);
        register_shutdown_function(static function() use($runLock): void { flock($runLock,LOCK_UN);fclose($runLock); });
        $input=$_POST;
        if (str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json')) {
            $decoded=json_decode((string)file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);
            if (!is_array($decoded) || $_POST!==[]) throw new RuntimeException('Malformed scoped input.');
            $input=$decoded;
        }
        if ($_GET!==[]) throw new RuntimeException('Query parameters are not in the test surface.');
        if (!Phase7bSandbox::requestAllowed($method,$route,$input,$sandbox->allowedPlan())) { http_response_code(403);echo '{"success":false,"message":"Outside the synthetic registration scope."}';exit; }
        $sandbox->assertRequest(getDatabase(),$method,$route,$input,$_FILES);
        $sandbox->configure();
        if ($route==='register') {
            $email=$input['email'];
            ob_start(static fn(string $bytes): string=>$sandbox->registrationOutput($bytes,$email));
        } elseif ($route==='register/email-otp/request') {
            $email=$input['email'];
            ob_start(static fn(string $bytes): string=>$sandbox->challengeOutput($bytes,$email));
        }
    } else {
        $sandbox->configure();
        if (!in_array($route,['csrf-token','me','documents/types'],true)) { http_response_code(403);exit; }
    }
    $_SERVER['PATH_INFO']='/'.$route;$_SERVER['SCRIPT_NAME']=$prefix;
    require dirname(__DIR__,2).'/index.php';
} catch (Throwable $error) {
    http_response_code(503);echo '{"success":false,"message":"Synthetic environment unavailable; stop testing. Diagnostics suppressed."}';
}

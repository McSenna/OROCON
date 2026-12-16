<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit; }

// Read-only preflight, not an acceptance suite or an HTTP health endpoint.
// Never emit account rows, credentials, tokens, provider values or exceptions.
try {
    require_once __DIR__ . '/FunctionalDatabase.php';
    require_once __DIR__ . '/../../helpers/security.php';
    require_once __DIR__ . '/../../helpers/NotificationConfig.php';
    $pdo=oc05FunctionalDatabase();
    $identity=$pdo->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir,@@version AS version')->fetch(PDO::FETCH_ASSOC);
    $config=oroconnect_func_load_config();
    $root=realpath($config['upload_root']);
    $expected=realpath(dirname(__DIR__,2).'/uploads_func_test');
    $fixtures=$pdo->query("SELECT
        SUM(role='admin') AS administrators,
        SUM(role='resident' AND verification_status='verified') AS verified_residents,
        SUM(role='resident' AND verification_status IN ('pending','unverified')) AS pending_residents
        FROM users WHERE email REGEXP '@([A-Za-z0-9-]+[.])*(invalid|test)$'")->fetch(PDO::FETCH_ASSOC);
    $providers=[];
    foreach (['mail','sms'] as $kind) {
        try { NotificationConfig::$kind(); $providers[$kind]='configuration_available_not_delivery_tested'; }
        catch (Throwable $ignored) { $providers[$kind]='configuration_unavailable_in_this_cli_process'; }
    }
    $disabled=[];
    foreach (['mail','curl_exec','stream_socket_client','fsockopen','pfsockopen'] as $function) $disabled[$function]=!function_exists($function);
    $security=oroconnect_security_config();
    $result=[
        'scope'=>'CLI_SELECT_only_not_HTTP_or_device_verification',
        'database'=>$identity,
        'storage'=>[
            'functional_root_canonical'=>$root!==false && $root===$expected && !is_link($config['upload_root']),
            'root_writable'=>is_string($root) && is_writable($root),
            'web_deny_file_present'=>is_string($root) && is_file($root.'/.htaccess'),
            'no_file_write_probe_performed'=>true,
        ],
        'functional_session_cookie'=>$config['session_name'],
        'cli_security_configuration'=>[
            'environment'=>$security['environment'],'api_origin'=>$security['api_origin'],
            'cors_origins'=>$security['cors_origins'],'trusted_proxy_count'=>count($security['trusted_proxies']),
        ],
        'tagged_fixture_account_counts'=>array_map(static fn($value)=>(int)$value,$fixtures),
        'provider_configuration'=>$providers,
        'native_delivery_functions_disabled_in_this_cli'=>$disabled,
        'http_transport_disabled'=>'NOT_VERIFIED',
        'interactive_acceptance'=>'NOT_STARTED',
    ];
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
    if (!$result['storage']['functional_root_canonical']) exit(1);
} catch (Throwable $error) {
    fwrite(STDERR,"Phase 6B preflight unavailable; do not start interactive testing. Raw diagnostics suppressed.\n");
    exit(2);
}

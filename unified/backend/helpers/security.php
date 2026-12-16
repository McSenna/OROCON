<?php
declare(strict_types=1);

/** Trusted process configuration only. No request header participates. */
function oroconnect_security_config(): array
{
    if (defined('OROCONNECT_UNIFIED_ACTIVE') && OROCONNECT_UNIFIED_ACTIVE===true) {
        $c=UnifiedDevelopment::configuration();
        if(CoreReleasePolicy::active($c)||BasicRegistrationProductionPolicy::active($c))return ['environment'=>'production','api_origin'=>CoreReleasePolicy::ORIGIN,'cors_origins'=>[],'trusted_proxies'=>[]];
        if($c['environment']==='genuine-development'){
            $a=RegistrationRuntimeConfiguration::load($c);
            return ['environment'=>'staging','api_origin'=>$a['trial']['api_origin'],'cors_origins'=>[],'trusted_proxies'=>[]];
        }
        require_once __DIR__.'/../config/LocalLanDevelopment.php';
        $lan=LocalLanDevelopment::profile($c,time(),getenv('OROCONNECT_LOCAL_LAN_ENABLED'));
        return ['environment'=>'development','api_origin'=>$lan!==null&&($_SERVER['HTTP_HOST']??'')===$lan['host'].':33939'?'http://'.$lan['host'].':33939':'http://127.0.0.1:33939',
            'cors_origins'=>['http://127.0.0.1:33940'],'trusted_proxies'=>[]];
    }
    $local=__DIR__.'/../config/security.local.php';
    $config=is_file($local)?require $local:[];
    if (!is_array($config)) throw new RuntimeException('Security configuration unavailable.');
    $explicit=getenv('OROCONNECT_ENV');
    // A production/test process must never inherit local development origins
    // or proxies. Empty process variables may be absent on Windows.
    if ($explicit!==false && in_array(strtolower(trim($explicit)),['production','prod','testing','test'],true)
        && in_array(strtolower((string)($config['environment']??'')),['development','dev'],true)) $config=[];
    $config+=['environment'=>'production','api_origin'=>'','cors_origins'=>[],'trusted_proxies'=>[]];
    foreach (['OROCONNECT_ENV'=>'environment','OROCONNECT_API_ORIGIN'=>'api_origin'] as $env=>$key) {
        $value=getenv($env); if ($value!==false) $config[$key]=trim($value);
    }
    foreach (['OROCONNECT_CORS_ORIGINS'=>'cors_origins','OROCONNECT_TRUSTED_PROXIES'=>'trusted_proxies'] as $env=>$key) {
        $value=getenv($env); if ($value!==false) $config[$key]=$value===''?[]:array_map('trim',explode(',',$value));
    }
    $environment=strtolower((string)$config['environment']);
        $config['environment']=match($environment) { 'development','dev'=>'development','test','testing'=>'testing','staging'=>'staging','production','prod'=>'production',default=>throw new RuntimeException('Security environment unavailable.') };
    foreach (['cors_origins','trusted_proxies'] as $key) if (!is_array($config[$key])) throw new RuntimeException('Security configuration unavailable.');
    foreach ($config['trusted_proxies'] as $ip) if (!is_string($ip) || !filter_var($ip,FILTER_VALIDATE_IP)) throw new RuntimeException('Proxy configuration unavailable.');
    foreach (array_merge([$config['api_origin']],$config['cors_origins']) as $origin) {
        if ($origin==='') continue;
        $parts=is_string($origin)?parse_url($origin):false;
        if (!$parts || !isset($parts['scheme'],$parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($parts['scheme'],['https','http'],true) || (in_array($config['environment'],['production','staging'],true) && $parts['scheme']!=='https')) throw new RuntimeException('Origin configuration unavailable.');
    }
    return $config;
}
function oroconnect_request_https(array $server,?array $config=null): bool
{
    $config??=oroconnect_security_config();
    if (in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true)) return true;
    return in_array($server['REMOTE_ADDR']??'',$config['trusted_proxies'],true)
        && strtolower((string)($server['HTTP_X_FORWARDED_PROTO']??''))==='https';
}
function oroconnect_cookie_options(?array $server=null,?array $config=null): array
{
    if (defined('OROCONNECT_UNIFIED_ACTIVE') && OROCONNECT_UNIFIED_ACTIVE===true) {
        $c=UnifiedDevelopment::configuration();
        return ['lifetime'=>0,'path'=>'/api','secure'=>$c['environment']==='genuine-development','httponly'=>true,'samesite'=>'Strict'];
    }
    $config??=oroconnect_security_config(); $server??=$_SERVER;
    if(getenv('OROCONNECT_MODULE01A_PROFILE')==='synthetic-integration-v1'){Module01AProfile::root();return ['lifetime'=>0,'path'=>'/api','secure'=>false,'httponly'=>true,'samesite'=>'Strict'];}

    $path=defined('OROCONNECT_STAGING_ACTIVE') && OROCONNECT_STAGING_ACTIVE===true ? '/'
        : (defined('OROCONNECT_LOCAL_APACHE_ACTIVE') && OROCONNECT_LOCAL_APACHE_ACTIVE===true
            ? '/oroconnect/backend/func_test.php' : '/oroconnect/backend');
    return ['lifetime'=>0,'path'=>$path,'secure'=>in_array($config['environment'],['production','staging'],true) || oroconnect_request_https($server,$config),'httponly'=>true,'samesite'=>'Lax'];
}
function oroconnect_require_transport(): void
{
    $config=oroconnect_security_config();
    if (in_array($config['environment'],['production','staging'],true) && !oroconnect_request_https($_SERVER,$config)) {
        require_once __DIR__.'/response.php';
        jsonResponse(false,'HTTPS is required.',[],400);
    }
}
function oroconnect_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
    // HSTS and CSP need the real deployment's host/subdomain and frontend policy.
}

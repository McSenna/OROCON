<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
$directory=sys_get_temp_dir().'/oc_session_'.bin2hex(random_bytes(10));mkdir($directory,0700);$checks=0;
$check=static function(bool $ok,string $name) use (&$checks): void {if (!$ok) throw new RuntimeException('FAIL: '.$name);$checks++;};
$call=static function(string $action='start',string $method='GET',string $cookie='',string $token='',array $overrides=[] ) use ($directory): array {
    $env=array_merge(getenv(),['OROCONNECT_SESSION_PROBE'=>'1','OROCONNECT_ENV'=>'testing','OROCONNECT_API_ORIGIN'=>'','OROCONNECT_CORS_ORIGINS'=>'','OROCONNECT_TRUSTED_PROXIES'=>'',
        'REDIRECT_STATUS'=>'200','SCRIPT_FILENAME'=>__DIR__.'/support/SessionSecurityEntry.php','REQUEST_METHOD'=>$method,'HTTP_X_TEST_ACTION'=>$action,'HTTP_COOKIE'=>$cookie,'HTTP_X_CSRF_TOKEN'=>$token,'HTTPS'=>'off','REMOTE_ADDR'=>'192.0.2.20'],$overrides);
    $p=proc_open([dirname(PHP_BINARY).'/php-cgi.exe','-n','-d','display_errors=0','-d','session.save_path='.$directory,'-d','error_log='.$directory.'/diagnostics.log','-f',$env['SCRIPT_FILENAME']],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    if (!is_resource($p)) throw new RuntimeException('Cannot launch database-free CGI.');fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);
    if ($exit!==0 || !preg_match('/\A(.*?)\r?\n\r?\n(.*)\z/s',$out,$parts)) throw new RuntimeException('CGI setup failed; raw output suppressed.');
    preg_match('/^Status:\s*(\d+)/mi',$parts[1],$status);preg_match('/^Set-Cookie:\s*([^;\r\n]+)/mi',$parts[1],$setCookie);
    return ['status'=>(int)($status[1]??200),'headers'=>$parts[1],'cookie'=>$setCookie[1]??'','json'=>json_decode($parts[2],true),'raw'=>$out.$err];
};
try {
    $r=$call();$cookie=$r['cookie'];$token=$r['json']['data']['csrf_token'];$old=$r['json']['data']['id'];
    $check(str_contains($r['headers'],'HttpOnly') && str_contains($r['headers'],'SameSite=Lax') && !str_contains($r['headers'],'; secure'),'local cookie flags');
    $check(!str_contains($r['headers'],$token) && str_contains($r['headers'],'no-store'),'proof not in headers and caching disabled');
    $check($call('mutation','POST',$cookie,$token)['status']===200,'valid session proof works');
    foreach (['POST','PUT','PATCH','DELETE'] as $method) $check($call('mutation',$method,$cookie)['status']===403,'missing mutation proof refused');
    $check($call('mutation','POST',$cookie,str_repeat('b',64))['status']===403,'wrong proof refused');
    $check($call('mutation','POST','',$token)['status']===403,'expired session proof refused');
    $check($call('mutation','POST',$cookie,$token,['HTTP_ORIGIN'=>'https://evil.synthetic.invalid'])['status']===403,'cross-origin mutation refused');
    $authenticated=$call('auth','POST',$cookie,$token);$newCookie=$authenticated['cookie'];$newToken=$authenticated['json']['data']['csrf_token'];
    $check($authenticated['json']['data']['id']!==$old && !is_file($directory.'/sess_'.$old),'authentication rotation deletes prior session');
    $check($call('start','GET',$cookie)['json']['data']['authority']===false,'old session cannot retain authority');
    $check($call('start','GET','oroconnect_session=attackerfixedidentifier')['json']['data']['id']!=='attackerfixedidentifier','unknown attacker session id refused');
    $check($call('logout','POST',$newCookie,$newToken)['status']===200 && $call('start','GET',$newCookie)['json']['data']['authority']===false,'logout destroys server authority');
    $prod=['OROCONNECT_ENV'=>'production','OROCONNECT_API_ORIGIN'=>'https://api.synthetic.invalid','HTTPS'=>'on'];
    $secure=$call('start','GET','','',$prod);
    $check(str_contains(strtolower($secure['headers']),'; secure'),'production https emits secure cookie [status='.$secure['status'].',secure='.(int)($secure['json']['data']['options']['secure']??false).',message='.($secure['json']['message']??'none').']');
    $check($call('start','GET','','',array_merge($prod,['HTTPS'=>'off','HTTP_HOST'=>'localhost','HTTP_X_FORWARDED_PROTO'=>'https']))['status']===400,'host and untrusted proxy cannot enable insecure production');
    $proxy=array_merge($prod,['HTTPS'=>'off','OROCONNECT_TRUSTED_PROXIES'=>'192.0.2.20','HTTP_X_FORWARDED_PROTO'=>'https']);
    $check($call('start','GET','','',$proxy)['status']===200,'explicit proxy permits secure deployment');
    $r=$call('exception','GET','','',$prod+['HTTP_HOST'=>'localhost','HTTP_ORIGIN'=>'http://localhost:5173']);
    $check($r['status']===500 && !str_contains($r['raw'],'SYNTHETIC_SECRET') && !isset($r['json']['data']['debug']),'production exception redacted despite spoofed host');
    $r=$call('exception','GET','','',['OROCONNECT_ENV'=>'development']);
    $check(isset($r['json']['data']['debug']['line']) && !str_contains($r['raw'],'SYNTHETIC_SECRET'),'trusted development diagnostic excludes exception secrets');
    $r=$call('warning');$check($r['status']===500 && !str_contains($r['raw'],'SYNTHETIC_SECRET'),'warning boundary is safe');
    $check(!str_contains((string)file_get_contents($directory.'/diagnostics.log'),'SYNTHETIC_SECRET'),'safe diagnostics log omits sensitive text');
    // Real API router and controllers; no PDO driver is loaded in this process.
    $api=static fn(string $path): array=>['SCRIPT_FILENAME'=>realpath(__DIR__.'/../index.php'),'SCRIPT_NAME'=>'/oroconnect/backend/index.php','PATH_INFO'=>'/'.$path,'REQUEST_URI'=>'/oroconnect/backend/index.php/'.$path];
    $proof=$call('start','GET','','',$api('csrf-token'));$apiCookie=$proof['cookie'];$apiToken=$proof['json']['data']['csrf_token']??'';
    $check($proof['status']===200 && preg_match('/^[a-f0-9]{64}$/D',$apiToken)===1,'actual router issues session proof without database access');
    $check($call('start','POST',$apiCookie,'',$api('logout'))['json']['data']['code']==='CSRF_INVALID','actual router rejects missing mutation proof');
    $check($call('start','POST',$apiCookie,$apiToken,$api('admin/auth/verify-otp'))['status']===401,'valid proof does not grant pending administrator authentication');
    $check($call('start','GET',$apiCookie,'',$api('me'))['status']===401,'anonymous session remains unauthorized after proof');
    $check($call('start','POST',$apiCookie,$apiToken,$api('logout'))['status']===200,'actual logout accepts valid proof and clears anonymous session');
    $cors=$call('start','OPTIONS','','',$api('logout')+['HTTP_ORIGIN'=>'http://localhost:5173','OROCONNECT_CORS_ORIGINS'=>'http://localhost:5173']);
    $check($cors['status']===204 && str_contains($cors['headers'],'X-CSRF-Token') && str_contains($cors['headers'],'Access-Control-Allow-Credentials: true'),'actual preflight supports explicit credentialed origin and proof header');
    $cors=$call('start','OPTIONS','','',$api('logout')+['HTTP_ORIGIN'=>'https://evil.synthetic.invalid']);
    $check(!str_contains($cors['headers'],'Access-Control-Allow-Origin:'),'actual preflight does not authorize foreign origin');
    echo "$checks database-free CGI session/error checks passed.\n";
} finally {foreach (glob($directory.'/*') as $file) unlink($file);rmdir($directory);}

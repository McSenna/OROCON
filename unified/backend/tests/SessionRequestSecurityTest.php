<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
if (!is_file(__DIR__.'/../helpers/security.php')) { fwrite(STDERR,"FAIL: trusted request security configuration is missing.\n");exit(1); }
require_once __DIR__.'/../helpers/security.php';
$checks=0;$check=static function(bool $ok,string $name) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$name);$checks++; };
$dev=['environment'=>'development','api_origin'=>'http://localhost','cors_origins'=>['http://localhost:5173'],'trusted_proxies'=>[]];
$prod=['environment'=>'production','api_origin'=>'https://api.synthetic.invalid','cors_origins'=>['https://admin.synthetic.invalid'],'trusted_proxies'=>['192.0.2.10']];
$check(!oroconnect_request_https(['HTTP_X_FORWARDED_PROTO'=>'https','REMOTE_ADDR'=>'192.0.2.11'],$prod),'untrusted forwarded https refused');
$check(oroconnect_request_https(['HTTP_X_FORWARDED_PROTO'=>'https','REMOTE_ADDR'=>'192.0.2.10'],$prod),'explicit proxy https accepted');
$check(!oroconnect_request_https(['HTTP_X_FORWARDED_PROTO'=>'https,http','REMOTE_ADDR'=>'192.0.2.10'],$prod),'ambiguous forwarded chain refused');
$check(!oroconnect_request_https(['HTTP_HOST'=>'localhost','HTTP_FORWARDED'=>'proto=https'],$prod),'host and unsupported forwarding cannot assert https');
$check(oroconnect_cookie_options(['HTTPS'=>'on'],$prod)['secure']===true,'production https cookie secure');
$check(oroconnect_cookie_options([],$dev)['secure']===false,'explicit local http supported');
$check(oroconnect_cookie_options([],$prod)['secure']===true,'production cookie never downgraded by http');
$check(oroconnect_cookie_options([],$dev)['httponly']===true && oroconnect_cookie_options([],$dev)['samesite']==='Lax','httponly explicit samesite');
require_once __DIR__.'/../helpers/csrf.php';
$session=['csrf_token'=>str_repeat('a',64)];
foreach (['POST','PUT','PATCH','DELETE'] as $method) {
    $check(oroconnect_csrf_valid(['REQUEST_METHOD'=>$method,'HTTP_X_CSRF_TOKEN'=>$session['csrf_token']],$session,$prod),'valid proof without origin supports native clients');
    $check(!oroconnect_csrf_valid(['REQUEST_METHOD'=>$method],$session,$prod),'missing proof never exempt');
}
$check(!oroconnect_csrf_valid(['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'text/plain'],[],$prod),'content type not an exemption');
$check(!oroconnect_csrf_valid(['REQUEST_METHOD'=>'POST','HTTP_X_CSRF_TOKEN'=>str_repeat('b',64)],$session,$prod),'invalid proof refused');
$check(!oroconnect_csrf_valid(['REQUEST_METHOD'=>'POST','HTTP_X_CSRF_TOKEN'=>$session['csrf_token']],[],$prod),'expired session proof refused');
$check(!oroconnect_csrf_valid(['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://evil.synthetic.invalid','HTTP_X_CSRF_TOKEN'=>$session['csrf_token']],$session,$prod),'untrusted origin refused even with valid proof');
$check(!oroconnect_csrf_valid(['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'null','HTTP_X_CSRF_TOKEN'=>$session['csrf_token']],$session,$prod),'opaque origin refused');
$check(oroconnect_csrf_valid(['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://admin.synthetic.invalid','HTTP_X_CSRF_TOKEN'=>$session['csrf_token']],$session,$prod),'configured origin accepted with proof');
$check(oroconnect_csrf_valid(['REQUEST_METHOD'=>'GET'],[],$prod),'safe get does not require proof');
echo "$checks request security policy checks passed.\n";

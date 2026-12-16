<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Forbidden.');}
require_once __DIR__.'/../helpers/security.php';
require_once __DIR__.'/../helpers/csrf.php';
if(!defined('OROCONNECT_STAGING_ACTIVE'))define('OROCONNECT_STAGING_ACTIVE',true);
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;};
$config=['environment'=>'staging','api_origin'=>'https://oroconnect-staging.test:8443','cors_origins'=>['https://oroconnect-staging.test:8444'],'trusted_proxies'=>[]];
$cookie=oroconnect_cookie_options(['HTTPS'=>'on'],$config);
$check($cookie['path']==='/' && $cookie['secure']===true && $cookie['httponly']===true && $cookie['samesite']==='Lax','staging cookie is root scoped, Secure, HttpOnly and SameSite=Lax');
$check(oroconnect_request_https(['HTTPS'=>'on'],$config),'direct HTTPS satisfies staging transport');
$check(!oroconnect_request_https(['HTTPS'=>'off'],$config),'HTTP does not satisfy staging transport');
$token=str_repeat('a',64);$session=['csrf_token'=>$token];
$good=['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://oroconnect-staging.test:8444','HTTP_X_CSRF_TOKEN'=>$token];
$check(oroconnect_csrf_valid($good,$session,$config),'exact admin Origin and session CSRF token pass');
$check(!oroconnect_csrf_valid(array_replace($good,['HTTP_ORIGIN'=>'https://evil.test']),$session,$config),'untrusted Origin fails');
$check(!oroconnect_csrf_valid(array_diff_key($good,['HTTP_X_CSRF_TOKEN'=>true]),$session,$config),'missing CSRF token fails');
$check(oroconnect_csrf_valid(['REQUEST_METHOD'=>'GET'],[],$config),'read-only GET does not require mutation CSRF');
echo 'PASS: '.$checks.' database-free staging session/CSRF checks'.PHP_EOL;

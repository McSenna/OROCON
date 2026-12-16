<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Forbidden.');}
require_once __DIR__.'/../helpers/security.php';
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;};
$dev=['environment'=>'development','api_origin'=>'http://localhost','cors_origins'=>['http://localhost:5173'],'trusted_proxies'=>[]];
$normal=oroconnect_cookie_options(['HTTPS'=>'off'],$dev);
$check($normal['path']==='/oroconnect/backend' && $normal['secure']===false,'ordinary development cookie behavior is unchanged');
define('OROCONNECT_LOCAL_APACHE_ACTIVE',true);
$phase7=oroconnect_cookie_options(['HTTPS'=>'off'],$dev);
$check($phase7['path']==='/oroconnect/backend/func_test.php' && $phase7['secure']===false,'local Phase 7 profile cookie path is unchanged');
echo 'PASS: '.$checks.' existing-profile cookie compatibility checks'.PHP_EOL;

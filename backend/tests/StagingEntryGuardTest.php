<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Forbidden.');}
$entry=file_get_contents(__DIR__.'/../staging/index.php');
if(!is_string($entry))throw new RuntimeException('Staging entry unavailable');
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;};
$boot=strpos($entry,'StagingBootstrap::boot()');$failureExit=strpos($entry,'exit;');$router=strpos($entry,"require dirname(__DIR__).'/index.php'");
$check($boot!==false && $failureExit!==false && $router!==false && $boot<$failureExit && $failureExit<$router,'router is reachable only after bootstrap success');
$check(str_contains($entry,"http_response_code(503)") && str_contains($entry,"[staging] bootstrap refused; no controller dispatched."),'bootstrap errors are generic and sanitized');
$rules=file_get_contents(__DIR__.'/../staging/.htaccess');
$check(is_string($rules) && str_contains($rules,'Options -Indexes') && str_contains($rules,'Require all denied'),'staging support files are not web-readable');
echo 'PASS: '.$checks.' staging entry fail-closed checks'.PHP_EOL;

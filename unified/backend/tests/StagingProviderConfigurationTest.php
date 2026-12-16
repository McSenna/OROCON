<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Forbidden.');}
if(!defined('OROCONNECT_STAGING_ACTIVE'))define('OROCONNECT_STAGING_ACTIVE',true);
require_once __DIR__.'/../helpers/NotificationConfig.php';
$checks=0;
foreach(['mail','sms'] as $method){try{NotificationConfig::$method();throw new RuntimeException('FAIL: provider config loaded in staging.');}catch(RuntimeException $e){if(str_contains($e->getMessage(),'FAIL:'))throw $e;$checks++;}}
echo 'PASS: '.$checks.' staging provider-configuration refusal checks'.PHP_EOL;

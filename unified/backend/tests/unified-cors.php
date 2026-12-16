<?php
declare(strict_types=1);
require_once __DIR__.'/../helpers/unified_cors.php';
$security=['api_origin'=>'http://127.0.0.1:33939','cors_origins'=>['http://127.0.0.1:33940']];$checks=0;
$check=function($v)use(&$checks){$checks++;if(!$v)throw new RuntimeException('Synthetic CORS assertion failed.');};
foreach(['http://127.0.0.1:33939','http://127.0.0.1:33940']as $origin){$r=oroconnect_unified_cors_decision(['HTTP_ORIGIN'=>$origin,'REQUEST_METHOD'=>'OPTIONS'],$security);$check($r['status']===204&&$r['headers']['Access-Control-Allow-Origin']===$origin&&$r['headers']['Access-Control-Allow-Credentials']==='true');}
foreach(['https://oroconnect.tech','http://localhost:33940','null',"http://evil.invalid\r\nInjected: value",['bad']]as $origin){$r=oroconnect_unified_cors_decision(['HTTP_ORIGIN'=>$origin],$security);$check($r['status']===403&&$r['headers']===[]);}
$r=oroconnect_unified_cors_decision([],$security);$check($r['status']===200&&!isset($r['headers']['Access-Control-Allow-Origin']));
echo json_encode(['status'=>'PASS','checks'=>$checks,'network_calls'=>0]),PHP_EOL;

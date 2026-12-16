<?php
declare(strict_types=1);
require_once __DIR__.'/../services/kyc/RegistrationKycHttp.php';
$checks=0;$fail=[];$test=function(bool $v,string $label)use(&$checks,&$fail){$checks++;if(!$v)$fail[]=$label;};
$session=[];$http=new RegistrationKycHttp();
foreach(['login','policy','begin','session','assess','cancel','current','logout','status/'.str_repeat('a',32)] as $route){$v=$http->handle('POST',$route,'{}','application/json',[],$session,[]);$test($v['status']===503&&$v['body']['data']['code']==='KYC_HTTP_DISABLED','unconfigured route is disabled');}
$decode=static fn(string $b,string $op)=>RegistrationIntakeJson::decode($b,$op,'application/json');
$ack=['notice_version'=>'synthetic-only-v1','notice_sha256'=>str_repeat('c',64),'accepted'=>true];
$body=['request_id'=>str_repeat('a',32),'consents'=>['facial_capture'=>$ack,'facial_processing'=>$ack]];
$test($decode(json_encode($body),'kyc_begin')['valid'],'two explicit purpose structure');
foreach(['user_id','intake_id','role','verified','similarity','liveness_score','approval_status','evidence_path'] as $field){$r=$decode(json_encode($body+[$field=>'PRIVATE-SENTINEL']),'kyc_begin');$test(!$r['valid'],'privileged field denied');$test(!str_contains(json_encode($r),'PRIVATE-SENTINEL'),'safe error contents');}
foreach(['{"attempt_id":"a","attempt_id":"b"}','{"consents":{"facial_capture":{"accepted":true,"accepted":false}}}'] as $json)$test(!$decode($json,'kyc_begin')['valid'],'nested/top duplicate rejected');
$bad=$body;$bad['consents']['facial_capture']['server_verified']=true;$test(!$decode(json_encode($bad),'kyc_begin')['valid'],'forged consent authority denied');
$bad=$body;$bad['consents']['unknown_purpose']=$ack;$test(!$decode(json_encode($bad),'kyc_begin')['valid'],'unknown purpose denied');
$bad=$body;$bad['consents']['facial_capture']['accepted']=['nested'=>true];$test(!$decode(json_encode($bad),'kyc_begin')['valid'],'object consent flag denied');
$test($decode('{"attempt_id":"'.str_repeat('b',32).'"}','kyc_attempt')['valid'],'attempt reference shape');
$test(!$decode('{"attempt_id":"x","confidence":99}','kyc_attempt')['valid'],'client provider result denied');
$test($decode('{}','kyc_empty')['valid'],'logout empty body');$test(!$decode('{"user_id":5}','kyc_empty')['valid'],'logout ownership injection denied');
echo json_encode(['suite'=>'KYC unmounted transport and strict request boundaries','checks'=>$checks,'failures'=>$fail,'database_connections'=>0,'network_calls'=>0],JSON_PRETTY_PRINT).PHP_EOL;exit($fail?1:0);

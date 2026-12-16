<?php
declare(strict_types=1);
require_once __DIR__.'/../services/TextBeeNativeHttpTransport.php';
$checks=0;
function check(bool $value):void{global $checks;++$checks;if(!$value)throw new RuntimeException('NATIVE_HTTP_BOUNDARY_FAILED');}
function denied(array $request):void{try{TextBeeNativeHttpTransport::validateRequest($request);}catch(Throwable){check(true);return;}check(false);}
$get=TextBeeV1Contract::usageReadRequest();TextBeeNativeHttpTransport::validateRequest($get);check(true);
$post=TextBeeV1Contract::sendRequest(str_repeat('a',24),'+639000000000','Fictional transport contract test',str_repeat('b',64));
TextBeeNativeHttpTransport::validateRequest($post);check(true);
foreach(['http://api.textbee.dev/api/v1/billing/usage','https://evil.invalid/','https://api.textbee.dev/api/v1/billing/usage?key=x']as $url){$r=$get;$r['url']=$url;denied($r);}
$r=$get;$r['headers']=['x-api-key'=>'override'];denied($r);
$r=$get;$r['body']=['extra'=>'field'];denied($r);
$r=$get;$r['method']='DELETE';denied($r);
$r=$post;$r['headers']['x-api-key']='override';denied($r);
$r=$post;$r['headers']['Content-Type']='text/plain';denied($r);
$r=$post;$r['headers']['Idempotency-Key']='new-retry';denied($r);
$r=$post;$r['body']['recipients'][]='+639000000001';denied($r);
$r=$post;$r['body']['recipients']=['09000000000'];denied($r);
$r=$post;$r['body']['extra']='field';denied($r);
$r=$post;$r['url']='https://api.textbee.dev/api/v1/gateway/devices/'.str_repeat('a',24).'/send-sms';denied($r);
$r=$post;$r['timeout']=900;denied($r);
try{TextBeeNativeHttpTransport::execute($get,'not-a-key');check(false);}catch(RuntimeException $e){check($e->getMessage()==='TEXTBEE_PRIVATE_KEY_BINDING_REQUIRED');}
echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'EXACT_NATIVE_HTTP_REQUEST_BOUNDARIES','get_requests'=>0,'post_requests'=>0,'production_changed'=>false]),"\n";

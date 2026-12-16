<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/TextBeeV1Contract.php';
$checks=0;
function tb(bool $v):void{global $checks;$checks++;if(!$v)throw new RuntimeException('TEXTBEE_OFFLINE_CONTRACT_CHECK_FAILED');}
function tbDeny(callable $f):void{try{$f();}catch(Throwable){tb(true);return;}tb(false);}
$device=str_repeat('a',24);$key=str_repeat('b',64);$phone='+639000000000';
$r=TextBeeV1Contract::sendRequest($device,$phone,'FICTIONAL OFFLINE CONTRACT ONLY',$key);
tb($r['url']==='https://api.textbee.dev/api/v1/gateway/send-sms');tb($r['body']['deviceId']===$device);tb($r['body']['recipients']===[$phone]);tb($r['headers']['Idempotency-Key']==='oro-'.$key);
tb($r===TextBeeV1Contract::sendRequest($device,$phone,'FICTIONAL OFFLINE CONTRACT ONLY',$key));tb(!isset($r['headers']['x-api-key']));
tb(TextBeeV1Contract::deviceReadRequest($device)['method']==='GET');tb(TextBeeV1Contract::usageReadRequest()['url']==='https://api.textbee.dev/api/v1/billing/usage');
foreach(['','../device','https://other.invalid','A'.str_repeat('a',23)]as $id)tbDeny(fn()=>TextBeeV1Contract::deviceReadRequest($id));
foreach(['09000000000','+1abc','+6390000000000']as $bad)tbDeny(fn()=>TextBeeV1Contract::sendRequest($device,$bad,'FICTIONAL',$key));
foreach(['',"bad\0text","\xff",str_repeat('a',9001),str_repeat('😀',1501)]as $bad)tbDeny(fn()=>TextBeeV1Contract::sendRequest($device,$phone,$bad,$key));
tb(TextBeeV1Contract::sendRequest($device,$phone,str_repeat('😀',1500),$key)['method']==='POST');
$queued=json_encode(['data'=>['success'=>true,'smsBatchId'=>str_repeat('c',24),'recipientCount'=>1]]);
$out=TextBeeV1Contract::sendOutcome(200,$queued);tb($out['accepted']===true&&$out['delivery_state']==='pending'&&$out['automatic_retry']===false);
foreach([0,400,401,404,409,422,429,503]as $status){$out=TextBeeV1Contract::sendOutcome($status,$queued);tb($out['accepted']===false&&$out['automatic_retry']===false);}
foreach(['<html>oops</html>','{}','{"data":{"success":true}}','{"data":{"success":false}}',json_encode(['success'=>false,'data'=>['success'=>true,'smsBatchId'=>str_repeat('c',24),'recipientCount'=>1]])]as $raw)tb(TextBeeV1Contract::sendOutcome(200,$raw)['accepted']===false);
$usage=['plan'=>['name'=>'free','interval'=>null,'price'=>null],'status'=>'active','paymentHold'=>false,'messages'=>['today'=>['used'=>2,'limit'=>50,'remaining'=>48],'period'=>['used'=>4,'limit'=>300,'remaining'=>296]]];
$u=TextBeeV1Contract::freeUsage($usage);tb($u['has_allowance']===true&&$u['send_authorized']===false);
$paid=$usage;$paid['plan']['name']='pro';tbDeny(fn()=>TextBeeV1Contract::freeUsage($paid));
$m=$usage;$m['messages']['today']['remaining']=49;tbDeny(fn()=>TextBeeV1Contract::freeUsage($m));
$zero=$usage;$zero['messages']['today']=['used'=>50,'limit'=>50,'remaining'=>0];tb(TextBeeV1Contract::freeUsage($zero)['has_allowance']===false);
echo json_encode(['status'=>'PASS','checks'=>$checks,'network_calls'=>0,'sms_sent'=>0,'keys_read'=>0,'database_connections'=>0,'production_changed'=>false]),PHP_EOL;

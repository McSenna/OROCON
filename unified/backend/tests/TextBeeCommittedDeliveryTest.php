<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/TextBeeCommittedDelivery.php';
require_once __DIR__.'/../services/TextBeeServerTransport.php';
$checks=0;function tbc(bool $ok):void{global $checks;if(!$ok)throw new RuntimeException('TEXTBEE_COMMITTED_OFFLINE_CHECK_FAILED');$checks++;}
function tbd(callable $f,string $code):void{try{$f();}catch(RuntimeException $e){tbc($e->getMessage()===$code);return;}tbc(false);}
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-textbee-ledger-test-'.bin2hex(random_bytes(8));if(!mkdir($root,0700))throw new RuntimeException('PRIVATE_TEST_DIRECTORY_REQUIRED');
$files=[];$now=strtotime('2026-12-11T04:00:00Z');$binding=str_repeat('b',64);$device=str_repeat('a',24);$key=str_repeat('k',32);$phone='+639000000000';$usageCalls=0;$posts=0;$authorization=0;
$body=['plan'=>['name'=>'free','price'=>null,'interval'=>null],'status'=>'active','paymentHold'=>false,'messages'=>['today'=>['used'=>4,'limit'=>50,'remaining'=>46],'period'=>['used'=>4,'limit'=>300,'remaining'=>296,'startedAt'=>'2026-12-01T00:00:00Z','resetsAt'=>'2027-01-01T00:00:00Z']]];
$authorize=function()use(&$authorization):bool{$authorization++;return true;};
$usage=function()use(&$usageCalls,&$body,$now):array{$usageCalls++;return ['observed_at'=>$now,'body'=>$body];};
$send=function(array $r)use(&$posts,$phone):array{$posts++;tbc($r['body']['recipients']===[$phone]);tbc($r['url']==='https://api.textbee.dev/api/v1/gateway/send-sms');tbc($r['headers']['Idempotency-Key']==='oro-'.str_repeat('1',64));return ['status'=>200,'body'=>json_encode(['data'=>['success'=>true,'smsBatchId'=>str_repeat('c',24),'recipientCount'=>1]])];};
$make=function(string $leaf,?Closure $auth=null,?Closure $read=null,?Closure $post=null)use($root,&$files,$binding,$device,$key,$authorize,$usage,$send):TextBeeCommittedDelivery{$p=$root.DIRECTORY_SEPARATOR.$leaf;mkdir($p,0700);$file=$p.DIRECTORY_SEPARATOR.'textbee-delivery-ledger.json';$files[]=$file;return new TextBeeCommittedDelivery($file,$binding,$device,$key,$auth??$authorize,$read??$usage,$post??$send);};
$ok=false;
try{
    tbc(TextBeeServerTransport::sender('appointment')===null);tbc(TextBeeServerTransport::sender('unknown')===null);
    foreach(['09000000000','639000000000','+639000000000']as $p)tbc(TextBeeCommittedDelivery::phone($p)===$phone);
    foreach(['+12025550123','abc','09 000000000','+6390000000000']as $p)tbd(fn()=>TextBeeCommittedDelivery::phone($p),'TEXTBEE_PH_RECIPIENT_REQUIRED');
    $d=$make('accept');$out=$d->deliver('appointment',$phone,'FICTIONAL OFFLINE MESSAGE',2,str_repeat('1',64),$now);tbc($out['accepted']&&$out['delivery_state']==='pending'&&$posts===1&&$usageCalls===1&&$authorization===2);
    $out=$d->deliver('appointment',$phone,'FICTIONAL OFFLINE MESSAGE',2,str_repeat('1',64),$now);tbc(!$out['accepted']&&$out['code']==='ALREADY_RESERVED_NO_RETRY'&&$posts===1&&$usageCalls===1);
    tbd(fn()=>$d->deliver('appointment',$phone,'ALTERED',2,str_repeat('1',64),$now),'TEXTBEE_DELIVERY_PAYLOAD_CONFLICT');
    $raw=file_get_contents($files[0]);tbc(!str_contains($raw,$phone)&&!str_contains($raw,'FICTIONAL OFFLINE MESSAGE')&&!str_contains($raw,$key)&&str_contains($raw,str_repeat('c',24)));
    $denied=$make('denied',fn()=>false);tbd(fn()=>$denied->deliver('appointment',$phone,'FICTIONAL',2,str_repeat('2',64),$now),'TEXTBEE_SEND_NOT_AUTHORIZED');tbc(!file_exists(end($files))&&$posts===1);
    $zero=$body;$zero['messages']['today']=['used'=>50,'limit'=>50,'remaining'=>0];$z=$make('zero',null,fn()=>['observed_at'=>$now,'body'=>$zero]);tbd(fn()=>$z->deliver('appointment',$phone,'FICTIONAL',2,str_repeat('2',64),$now),'TEXTBEE_QUOTA_RESERVED_OR_EXHAUSTED');tbc($posts===1);
    $one=$body;$one['messages']['period']['used']=299;$one['messages']['period']['remaining']=1;$periodPosts=0;
    $p=$make('period',null,fn()=>['observed_at'=>$now,'body'=>$one],function()use(&$periodPosts):array{$periodPosts++;throw new RuntimeException('INERT_TIMEOUT');});
    tbc($p->deliver('complaint_update',$phone,'FICTIONAL',2,str_repeat('3',64),$now)['delivery_state']==='unknown');
    tbd(fn()=>$p->deliver('complaint_update',$phone,'FICTIONAL',2,str_repeat('4',64),$now),'TEXTBEE_QUOTA_RESERVED_OR_EXHAUSTED');tbc($periodPosts===1);
    tbc($p->deliver('complaint_update',$phone,'FICTIONAL',2,str_repeat('3',64),$now)['code']==='ALREADY_RESERVED_NO_RETRY'&&$periodPosts===1);
    $stale=$make('stale',null,fn()=>['observed_at'=>$now-61,'body'=>$body]);tbd(fn()=>$stale->deliver('appointment',$phone,'FICTIONAL',2,str_repeat('5',64),$now),'TEXTBEE_FRESH_USAGE_REQUIRED');
    $future=$make('future',null,fn()=>['observed_at'=>$now+1,'body'=>$body]);tbd(fn()=>$future->deliver('appointment',$phone,'FICTIONAL',2,str_repeat('5',64),$now),'TEXTBEE_FRESH_USAGE_REQUIRED');
    $paid=$body;$paid['plan']['name']='pro';$pd=$make('paid',null,fn()=>['observed_at'=>$now,'body'=>$paid]);tbd(fn()=>$pd->deliver('appointment',$phone,'FICTIONAL',2,str_repeat('5',64),$now),'TEXTBEE_FREE_PLAN_NOT_CONFIRMED');
    $bad=$body;$bad['messages']['period']['resetsAt']='2026-12-10T00:00:00Z';$br=$make('window',null,fn()=>['observed_at'=>$now,'body'=>$bad]);tbd(fn()=>$br->deliver('appointment',$phone,'FICTIONAL',2,str_repeat('5',64),$now),'TEXTBEE_PERIOD_WINDOW_REQUIRED');
    $lock=$make('lock');$file=end($files);$f=fopen($file,'x+b');flock($f,LOCK_EX);try{tbd(fn()=>$lock->deliver('appointment',$phone,'FICTIONAL',2,str_repeat('5',64),$now),'TEXTBEE_DISPATCH_BUSY');}finally{flock($f,LOCK_UN);fclose($f);}
    // Empty/corrupt retained ledgers are never silently reset after uncertainty.
    tbd(fn()=>$lock->deliver('appointment',$phone,'FICTIONAL',2,str_repeat('5',64),$now),'TEXTBEE_LEDGER_INVALID');
    $rawPosts=0;$fail=$make('badresponse',null,null,function()use(&$rawPosts):array{$rawPosts++;return ['status'=>200,'body'=>'<html>UNTRUSTED</html>'];});
    tbc(!$fail->deliver('document_update',$phone,'FICTIONAL',2,str_repeat('6',64),$now)['accepted']);tbc($fail->deliver('document_update',$phone,'FICTIONAL',2,str_repeat('6',64),$now)['code']==='ALREADY_RESERVED_NO_RETRY'&&$rawPosts===1);
    tbc($posts===1);$ok=true;
    echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'NATIVE_FILE_LOCK_AND_DURABLE_LEDGER_WITH_INERT_PROVIDER','network_calls'=>0,'real_keys_read'=>0,'sms_sent'=>0,'production_changed'=>false]),PHP_EOL;
}finally{if($ok){foreach($files as $file){if(is_file($file))unlink($file);rmdir(dirname($file));}rmdir($root);}}

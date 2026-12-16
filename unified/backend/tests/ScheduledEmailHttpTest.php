<?php
declare(strict_types=1);
ob_start();require __DIR__.'/ScheduledEmailQueueTest.php';$base=json_decode(trim(ob_get_clean()),true,flags:JSON_THROW_ON_ERROR);
require_once __DIR__.'/../services/scheduled/ScheduledEmailHttp.php';
$baseChecks=$checks;$checks=0;
[$db,$auth,$queue]=fixture();$factoryCalls=0;$admin=['id'=>1,'role'=>'admin'];$proof=true;
$http=new ScheduledEmailHttp(static function()use(&$admin):array{return $admin;},
    static function()use(&$proof):bool{return $proof;},static function()use(&$factoryCalls,$queue){++$factoryCalls;return $queue;});
$get=['REQUEST_METHOD'=>'GET'];$post=['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json; charset=utf-8'];
$key=str_repeat('a',64);$body=json_encode(['request_key'=>$key,...input()],JSON_THROW_ON_ERROR);
qc($http->dispatch('create',$get,[],[],$body)['status']===405&&$factoryCalls===0,'wrong method never enters queue');
$admin=['id'=>2,'role'=>'resident'];qc($http->dispatch('index',$get,[],[],'')['status']===403&&$factoryCalls===0,'resident has no operator access');
$admin=['id'=>1,'role'=>'admin'];$proof=false;
qc($http->dispatch('create',$post,[],[],$body)['status']===403&&$factoryCalls===0,'CSRF denial precedes queue or mutations');$proof=true;
$r=$http->dispatch('create',$post,[],[],$body);qc($r['status']===201&&$r['body']['data']['id']===1,'actual engine enrollment through HTTP boundary');
qc(!$r['body']['data']['delivery_confirmed']&&!$r['body']['data']['automatic_retry'],'enrollment never claims delivery');
qc($http->dispatch('create',$post,[],[],$body)['status']===200&&countq($db,'scheduled_notifications')===1,'stable key replay is idempotent');
$changed=json_encode(['request_key'=>$key,...array_replace(input(),['message'=>'different'])]);
qc($http->dispatch('create',$post,[],[],$changed)['status']===409,'changed payload cannot reuse request key');
foreach (['[]','null','{','{"id":1}',json_encode(['request_key'=>$key,...input(),'actor'=>2]),str_repeat('x',131073)] as $bad)
    qc($http->dispatch('create',$post,[],[],$bad)['status']===422,'bad or actor-injected JSON refused');
qc($http->dispatch('create',array_replace($post,['CONTENT_TYPE'=>'text/plain']),[],[],$body)['status']===422,'JSON media type required');
qc($http->dispatch('create',$post,[],['id'=>'1'],$body)['status']===422,'mutation query fields refused');
foreach ([['after_id'=>[]],['limit'=>'101'],['limit'=>'1e1'],['limit'=>'00'],['after_id'=>'4294967296'],['recipient'=>'secret']] as $query)
    qc($http->dispatch('index',$get,[],$query,'')['status']===422,'strict bounded query refused');
$r=$http->dispatch('index',$get,[],['limit'=>'1'],'');$d=$r['body']['data'];
qc($r['status']===200&&$d['configuration_available']&&$d['enrollment_available']&&$d['states'][0]['can_cancel'],'operator projection uses actual queue');
qc(!str_contains(json_encode($d),'fictional@')&&!str_contains(json_encode($d),'SYNTHETIC'),'projection omits private payload');
qc($d['next_after_id']===1&&$d['page_full'],'cursor pagination preserved');
qc($http->dispatch('cancel',$post,[],[],'{"id":"1"}')['status']===422,'cancel requires numeric JSON identity');
qc($http->dispatch('cancel',$post,[],[],'{"id":1}')['body']['data']['dispatch_state']==='cancelled','pending-only cancellation reaches engine');
qc($http->dispatch('cancel',$post,[],[],'{"id":1}')['body']['data']['replayed'],'cancel reconciliation is idempotent');
$db->exec("UPDATE scheduled_email_dispatches SET state='unknown'");
qc($http->dispatch('cancel',$post,[],[],'{"id":1}')['status']===409,'uncertain handoff cannot be cancelled or requeued');
$disabled=new ScheduledEmailHttp(static fn()=>['id'=>1,'role'=>'admin'],static fn()=>true,static fn()=>null);
$r=$disabled->dispatch('index',$get,[],[],'');
qc($r['status']===200&&$r['body']['data']['states']===null&&!$r['body']['data']['enrollment_available'],'unconfigured is not an inferred empty queue');
qc($disabled->dispatch('create',$post,[],[],$body)['status']===503,'unconfigured writes fail closed');
$broken=new ScheduledEmailHttp(static fn()=>['id'=>1,'role'=>'admin'],static fn()=>true,static function(){throw new RuntimeException('PRIVATE_CONFIGURATION_CONTENT');});
$r=$broken->dispatch('index',$get,[],[],'');qc($r['status']===503&&!str_contains(json_encode($r),'PRIVATE_CONFIGURATION_CONTENT'),'runtime failures never expose details');
echo json_encode(['status'=>'PASS','http_boundary_checks'=>$checks,'inherited_queue_checks'=>$baseChecks,
 'scope'=>'SQLITE_MEMORY_ACTUAL_QUEUE_HTTP_BOUNDARY','real_provider_calls'=>0,'production_changes'=>0,
 'live_http_or_runtime_admission'=>'NOT_TESTED']),PHP_EOL;

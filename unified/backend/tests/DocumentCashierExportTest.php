<?php
declare(strict_types=1);
require_once __DIR__.'/../services/DocumentCashierExport.php';
require_once __DIR__.'/../services/UnifiedServerAuthority.php';
$checks=0;
function cashCheck(bool $v,string $label):void{global $checks;$checks++;if(!$v)throw new RuntimeException('FAIL: '.$label);}
function cashDeny(callable $f,string $label):void{
    try{$f();}catch(Throwable $e){cashCheck(!str_contains($e->getMessage(),'FICTIONAL-SOURCE')&&!str_contains($e->getMessage(),'cashier-'),$label);return;}
    cashCheck(false,$label);
}
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oc-cashier-'.bin2hex(random_bytes(8));
if(!mkdir($root,0700))throw new RuntimeException('FIXTURE_DIRECTORY_FAILED');
$path=$root.DIRECTORY_SEPARATOR.'fictional.json';$now=time();
$base=['reference'=>'FICTIONAL-PAY-190','kind'=>'payment','request_id'=>190,'owner_user_id'=>2,'resident_id'=>1,
    'amount_centavos'=>12500,'currency'=>'PHP','state'=>'settled','receipt_id'=>null,'reverses_reference'=>null,
    'settled_at'=>$now-10,'source_record_reference'=>'FICTIONAL-SOURCE-190'];
$snapshot=['contract'=>'document-cashier-records.v1','approval_sha256'=>str_repeat('a',64),'synthetic_only'=>true,
    'exported_at'=>$now,'expires_at'=>$now+120,'records'=>[$base]];
$policy=['contract'=>'document-cashier-export.v1','approved'=>true,'synthetic_only'=>true,
    'approval_reference'=>'FICTIONAL-CASHIER-ONLY','approval_sha256'=>str_repeat('a',64),'expires_at'=>$now+180,
    'max_age_seconds'=>180,'export_file'=>$path,'export_sha256'=>str_repeat('0',64)];
function fixture(array $snapshot):array{
    global $path,$policy;
    $raw=TrustedFactEnvelope::json($snapshot);file_put_contents($path,$raw);chmod($path,0600);
    return array_replace($policy,['export_sha256'=>hash('sha256',$raw)]);
}
try{
    $p=fixture($snapshot);$source=new DocumentCashierExport($p,true);$fact=$source->resolve($base['reference'],$now);
    cashCheck($fact['amount_centavos']===12500&&$fact['owner_user_id']===2&&$fact['request_id']===190,'actual source record resolved');
    cashCheck(strlen($fact['evidence_sha256'])===64&&$fact['expires_at']===$now+120,'provenance and bounded validity');
    cashCheck($fact===$source->resolve($base['reference'],$now),'deterministic read only resolution');
    cashCheck($source->resolve('MISSING',$now)===null,'unknown reference does not certify payment');
    cashCheck($source->resolve('../../private',$now)===null,'invalid reference rejected');
    cashCheck(hash_file('sha256',$path)===$p['export_sha256'],'source never modified');
    cashCheck(count(glob($root.DIRECTORY_SEPARATOR.'*'))===1,'no extra storage or signed fact fabricated');
    foreach([['approved'=>false],['synthetic_only'=>false],['expires_at'=>$now-1],['max_age_seconds'=>3601],['unknown'=>true]]as $change)
        cashDeny(fn()=>new DocumentCashierExport(array_replace($p,$change),true),'closed approved policy');
    cashDeny(fn()=>new DocumentCashierExport($p,false),'fictional export cannot enter genuine mode');
    cashDeny(fn()=>$source->resolve($base['reference'],$now+121),'expired export');
    foreach([
        ['contract'=>'wrong'],['approval_sha256'=>str_repeat('b',64)],['synthetic_only'=>false],['exported_at'=>$now+1],
        ['expires_at'=>$now-1],['expires_at'=>$now+181],['records'=>'not-list'],['extra'=>true],
    ]as $change){$candidate=array_replace($snapshot,$change);$q=fixture($candidate);cashDeny(fn()=>(new DocumentCashierExport($q,true))->resolve($base['reference'],$now),'malformed or unapproved snapshot denied');}
    foreach([
        ['state'=>'pending'],['amount_centavos'=>'12500'],['amount_centavos'=>-1],['amount_centavos'=>2147483648],
        ['currency'=>'USD'],['owner_user_id'=>true],['resident_id'=>0],['request_id'=>0],['settled_at'=>$now+1],
        ['receipt_id'=>str_repeat('c',32)],['reverses_reference'=>'OTHER'],['kind'=>'waiver'],['source_record_reference'=>'../private'],
        ['extra'=>true],['owner_user_id'=>null,'resident_id'=>null],
    ]as $change){$candidate=$snapshot;$candidate['records']=[array_replace($base,$change)];$q=fixture($candidate);
        cashDeny(fn()=>(new DocumentCashierExport($q,true))->resolve($base['reference'],$now),'invalid ledger row denied');}
    foreach([
        [$base,$base],
        [$base,array_replace($base,['reference'=>'OTHER','source_record_reference'=>'OTHER'])],
        [$base,array_replace($base,['reference'=>'OTHER','request_id'=>191])],
    ]as $rows){$candidate=$snapshot;$candidate['records']=$rows;$q=fixture($candidate);cashDeny(fn()=>(new DocumentCashierExport($q,true))->resolve($base['reference'],$now),'ambiguous duplicate source request or transaction');}
    $refund=array_replace($base,['reference'=>'FICTIONAL-REFUND-190','kind'=>'refund','receipt_id'=>str_repeat('c',32),
        'reverses_reference'=>$base['reference'],'settled_at'=>$now-5,'source_record_reference'=>'FICTIONAL-SOURCE-REFUND']);
    $candidate=$snapshot;$candidate['records']=[$refund,$base];$q=fixture($candidate);$source=new DocumentCashierExport($q,true);
    cashCheck($source->resolve($refund['reference'],$now)['receipt_id']===str_repeat('c',32),'full reversal resolved independent of export ordering');
    cashDeny(fn()=>$source->resolve($base['reference'],$now),'reversed source cannot issue new receipt');
    foreach([['reverses_reference'=>'ABSENT'],['amount_centavos'=>100],['owner_user_id'=>4],['settled_at'=>$now-11]]as $change){
        $candidate['records']=[$base,array_replace($refund,$change)];$q=fixture($candidate);
        cashDeny(fn()=>(new DocumentCashierExport($q,true))->resolve($refund['reference'],$now),'invalid reversal relationship');
    }
    $candidate['records']=[$base,$refund,array_replace($refund,['reference'=>'VOID-SECOND','kind'=>'void','source_record_reference'=>'SECOND'])];
    $q=fixture($candidate);cashDeny(fn()=>(new DocumentCashierExport($q,true))->resolve($refund['reference'],$now),'cannot reverse original twice');
    $waiver=array_replace($base,['reference'=>'FICTIONAL-WAIVER','amount_centavos'=>0,'kind'=>'waiver']);
    $candidate=$snapshot;$candidate['records']=[$waiver];$q=fixture($candidate);
    cashCheck((new DocumentCashierExport($q,true))->resolve($waiver['reference'],$now)['amount_centavos']===0,'explicit authorized zero waiver supported');
    $p=fixture($snapshot);$source=new DocumentCashierExport($p,true);file_put_contents($path,'{"contract":"tampered"}');
    cashDeny(fn()=>$source->resolve($base['reference'],$now),'pin checked on every read');
    $p=fixture($snapshot);$raw=file_get_contents($path);file_put_contents($path,substr($raw,0,-1).',"records":[]}');
    $q=array_replace($p,['export_sha256'=>hash_file('sha256',$path)]);
    cashDeny(fn()=>(new DocumentCashierExport($q,true))->resolve($base['reference'],$now),'duplicate JSON key even with matching pin');
    $p=fixture($snapshot);$config=['environment'=>'isolated-development','document_ledger'=>$p,'staff_capabilities'=>['1'=>['receipts.issue']]];
    $authority=UnifiedServerAuthority::fromConfiguration($config);
    cashCheck($authority->payment($base['reference'])['request_id']===190,'real trusted runtime selects internal source');
    cashCheck($authority->permits(1,'receipts.issue')&&!$authority->permits(2,'receipts.issue'),'existing staff grants preserved');
    cashDeny(fn()=>UnifiedServerAuthority::fromConfiguration(array_replace($config,['environment'=>'genuine-development'])),'synthetic cannot cross runtime mode');
    echo json_encode(['status'=>'PASS','checks'=>$checks,'data'=>'fictional private files','network_calls'=>0,'database_connections'=>0]),PHP_EOL;
}finally{if(is_file($path))unlink($path);rmdir($root);}

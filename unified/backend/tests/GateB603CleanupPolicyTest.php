<?php
declare(strict_types=1);
// Pure callbacks only. No PDO drivers, connection, files, wrapper or native action.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])throw new RuntimeException('No-driver test only.');
require_once __DIR__.'/../../tools/synthetic-demo/gate-b-603b/Policy.php';
require_once __DIR__.'/../../tools/synthetic-demo/gate-b-603b/cleanup.php';
$n=0;$check=static function(bool $v,string $label)use(&$n):void{$n++;if(!$v)throw new RuntimeException($label);};
$deny=static function(callable $f,string $label)use($check):void{$refused=false;try{$f();}catch(Throwable){$refused=true;}$check($refused,$label);};
$sql=array_column(GateB603Policy::STEPS,'sql');
$check($sql===['DROP DATABASE `oro_demo_r3_restore_20261122`','DROP DATABASE `oro_demo_r3_acceptance_20261122`',"DROP USER 'oro_demo_r3_restore'@'localhost'","DROP USER 'oro_demo_r3_observer'@'localhost'","DROP USER 'oro_demo_r3_test'@'localhost'"],'only literal five statements');
foreach($sql as $s){$check(!str_contains($s,'IF EXISTS')&&!str_contains($s,'*'),'no skip or wildcard');$check(!str_contains($s,'oro_live_v2'),'no live target');}
GateB603Policy::evidence(GateB603Policy::RECEIPTS,GateB603Policy::RECEIPTS,GateB603Policy::BEFORE,GateB603Policy::SNAPSHOT,209019);$check(true,'exact evidence');
foreach(array_keys(GateB603Policy::RECEIPTS) as $f){$bad=GateB603Policy::RECEIPTS;$bad[$f]=str_repeat('0',64);
 $deny(fn()=>GateB603Policy::evidence($bad,GateB603Policy::RECEIPTS,GateB603Policy::BEFORE,GateB603Policy::SNAPSHOT,209019),'altered original');
 $deny(fn()=>GateB603Policy::evidence(GateB603Policy::RECEIPTS,$bad,GateB603Policy::BEFORE,GateB603Policy::SNAPSHOT,209019),'altered copy');}
foreach([[str_repeat('0',64),GateB603Policy::SNAPSHOT,209019],[GateB603Policy::BEFORE,str_repeat('0',64),209019],[GateB603Policy::BEFORE,GateB603Policy::SNAPSHOT,0]] as [$b,$s,$size])$deny(fn()=>GateB603Policy::evidence(GateB603Policy::RECEIPTS,GateB603Policy::RECEIPTS,$b,$s,$size),'snapshot/before mismatch');
$before=['status'=>'READ_ONLY_RECONCILED','run_id'=>GateB603Policy::RUN,'receipts'=>GateB603Policy::RECEIPTS,'production_access'=>false,'expired_now'=>false,'schemas'=>['inert'=>'same']];
$now=$before;$now['expired_now']=true;GateB603Policy::current($now,$before);$check(true,'expiry is not execution authority');
foreach(['status'=>'FAIL','run_id'=>str_repeat('0',32),'production_access'=>true,'schemas'=>['changed'=>true],'receipts'=>[]] as $k=>$v){$bad=$before;$bad[$k]=$v;$deny(fn()=>GateB603Policy::current($bad,$before),'changed reconciliation');}
for($done=0;$done<=5;$done++){
 $state=GateB603Policy::expected($done);GateB603Policy::presence($state,$done);$check(true,'exact stage');
 $check(count(array_filter($state['databases']))===max(0,2-$done),'database scope count');
 $check(count(array_filter($state['accounts']))===3-max(0,$done-2),'account scope count');
 $bad=$state;$bad['databases']['unexpected']=true;$deny(fn()=>GateB603Policy::presence($bad,$done),'unexpected presence');
}
foreach([-1,6] as $x)$deny(fn()=>GateB603Policy::expected($x),'invalid progress');
foreach(['%','oro%','oro_demo_r3_%','oro\\_demo\\_r3\\_%','ORO_DEMO_R3_%','oro_demo_r3_acceptance_20261122'] as $pattern)$check(GateB603Policy::grantPatternMatches($pattern,GateB603Policy::DATABASES[0]),'matching schema grant pattern refused');
foreach(['unrelated','oro\\%','oro\\_live\\_v2','oro_demo_r3_restore_20261122','%_other'] as $pattern)$check(!GateB603Policy::grantPatternMatches($pattern,GateB603Policy::DATABASES[0]),'unrelated/escaped pattern');
$source=file_get_contents(__DIR__.'/../../tools/synthetic-demo/gate-b-603b/cleanup.php');
$check(str_contains($source,'WHERE Proxied_user=?'),'inbound proxy dependency check');
$check(str_contains($source,'self::syncDirectory(GateB603Policy::JOURNAL)')&&str_contains($source,'self::syncDirectory(dirname(GateB603Policy::JOURNAL))'),'directory durability guards');
$check(str_contains($source,"throw new RuntimeException('B_PHP_WARNING')"),'warning fail stop handler');
$approved=str_repeat('a',64);$report=['preflight_sha256'=>$approved];
$events=[];$start=static function()use(&$events){$events[]='start';};
$guard=static function(int $done)use(&$events){$events[]='guard'.$done;};
$checkpoint=static function(string $kind,int $number,array $step)use(&$events){$events[]=$kind.$number;};
$mutate=static function(string $s)use(&$events){$events[]=$s;};
GateB603Policy::execute($approved,$report,$start,$guard,$checkpoint,$mutate);
$expected=['start'];foreach($sql as $i=>$s)array_push($expected,'guard'.$i,'intent'.($i+1),$s,'guard'.($i+1),'done'.($i+1));
$check($events===$expected,'intent before each mutation; verified done afterward');
foreach(['',str_repeat('b',64),'OWNER-APPROVED'] as $bad){$events=[];$deny(fn()=>GateB603Policy::execute($bad,$report,$start,$guard,$checkpoint,$mutate),'approval mismatch');$check($events===[],'refusal before journal/mutation');}
foreach(range(1,5) as $failAt){
 $events=[];$cp=static function(string $kind,int $number,array $step)use(&$events,$failAt){$events[]=$kind.$number;if($kind==='intent'&&$number===$failAt)throw new RuntimeException('inert fsync refusal');};
 $deny(fn()=>GateB603Policy::execute($approved,$report,$start,$guard,$cp,$mutate),'intent durability failure');
 $actual=array_values(array_intersect($events,$sql));$check($actual===array_slice($sql,0,$failAt-1),'no mutation without intent; no next step');
}
$events=[];$lost=static function(string $s)use(&$events,$sql){$events[]=$s;if($s===$sql[1])throw new RuntimeException('inert unknown DDL outcome');};
$deny(fn()=>GateB603Policy::execute($approved,$report,$start,$guard,$checkpoint,$lost),'unknown DDL outcome');
$check(!in_array('done2',$events,true)&&!in_array($sql[2],$events,true),'unknown outcome never retried or followed');
$events=[];$failDone=static function(string $kind,int $number,array $step)use(&$events){$events[]=$kind.$number;if($kind==='done')throw new RuntimeException('inert done checkpoint failure');};
$deny(fn()=>GateB603Policy::execute($approved,$report,$start,$guard,$failDone,$mutate),'post-DDL checkpoint failure');
$check(array_values(array_intersect($events,$sql))===[$sql[0]],'checkpoint failure prevents later DDL');
$events=[];$badGuard=static function(int $done){throw new RuntimeException('inert activity or state change');};
$deny(fn()=>GateB603Policy::execute($approved,$report,$start,$badGuard,$checkpoint,$mutate),'new activity refused');$check($events===['start'],'guard before first intent');
foreach([[],['script','test'],['script','execute'],['script','execute','forged',$approved]] as $args)$deny(fn()=>GateB603Operator::main($args),'invalid invocation before runtime');
$safe=GateB603Operator::failure(new RuntimeException('private SQL/password/text'));
$check(!str_contains(json_encode($safe),'password')&&$safe['status']==='STOP_PRESERVE_NO_RETRY','exception details withheld');
$e=new PDOException('private SQL',23000);$safe=GateB603Operator::failure($e);$check($safe['sqlstate']==='23000'&&!str_contains(json_encode($safe),'private'),'PDO identifiers only');
$runtimeRefused=false;
try{GateB603Operator::main(['script','preflight']);}catch(RuntimeException $e){$runtimeRefused=$e->getMessage()==='B_RUNTIME';}
try{
 $check($runtimeRefused,'no-driver preflight refused before file or connection');
 $warned=false;try{trigger_error('PRIVATE_INERT_WARNING',E_USER_WARNING);}catch(RuntimeException $e){$warned=$e->getMessage()==='B_PHP_WARNING';}
 $check($warned,'warning converted to safe stop');
}finally{restore_error_handler();}
echo json_encode(['status'=>'PASS','checks'=>$n,'database_drivers'=>PDO::getAvailableDrivers(),'mutations'=>'inert callbacks only','native_cleanup_executed'=>false]),PHP_EOL;

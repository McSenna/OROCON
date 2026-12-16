<?php
declare(strict_types=1);
// Pure digest/ownership checks, NO PDO drivers or connection/inspection calls.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])throw new RuntimeException('No drivers required.');
require_once __DIR__.'/../../tools/synthetic-demo/native-r3-1/common.php';
require_once __DIR__.'/../../tools/synthetic-demo/inspect-r3-retained-603b5967.php';
$n=0;$check=static function(bool $ok)use(&$n):void{$n++;if(!$ok)throw new RuntimeException('Reconciliation assertion.');};
$schema=['fixture'=>'inert schema'];$rows=$empty=[];
foreach(DemoNativeScope::TABLES as $t){$rows[$t]=array_fill(0,['users'=>18,'residents'=>1993,'document_requests'=>1,'appointments'=>1][$t]??0,['fake'=>true]);$empty[$t]=[];}
$init=['status'=>'PASS','run_id'=>DemoRetained603Inspector::RUN,'synthetic_only'=>true,'schema_sha256'=>DemoNativeScope::hash($schema),'fixture_sha256'=>DemoNativeScope::hash($rows)];
DemoRetained603Inspector::assertBaseline($init,$schema,$rows,$schema,$empty);$check(true);
$deny=static function(array $i,array $s,array $r,array $rs,array $rr)use($check):void{$bad=false;try{DemoRetained603Inspector::assertBaseline($i,$s,$r,$rs,$rr);}catch(RuntimeException){$bad=true;}$check($bad);};
foreach(['status'=>'FAIL','run_id'=>str_repeat('0',32),'synthetic_only'=>false,'schema_sha256'=>'bad','fixture_sha256'=>str_repeat('0',64)] as $k=>$v){$bad=$init;$bad[$k]=$v;$deny($bad,$schema,$rows,$schema,$empty);}
$changed=$rows;$changed['residents'][0]=['changed'=>true];$deny($init,$schema,$changed,$schema,$empty);
$deny($init,['different'=>true],$rows,$schema,$empty);$deny($init,$schema,$rows,['different'=>true],$empty);
$changed=$empty;$changed['demo_identity_events'][]=['fake'=>true];$deny($init,$schema,$rows,$schema,$changed);
$wrong=$rows;$wrong['users']=[];$bad=$init;$bad['fixture_sha256']=DemoNativeScope::hash($wrong);$deny($bad,$schema,$wrong,$schema,$empty);
$wrong=$rows;unset($wrong['demo_identity_batches']);$bad=$init;$bad['fixture_sha256']=DemoNativeScope::hash($wrong);$deny($bad,$schema,$wrong,$schema,$empty);
echo json_encode(['status'=>'PASS','checks'=>$n,'database_drivers'=>PDO::getAvailableDrivers(),'native_inspection_executed'=>false]),PHP_EOL;

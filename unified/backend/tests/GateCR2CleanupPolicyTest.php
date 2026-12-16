<?php
declare(strict_types=1);
// Inert callbacks and fabricated metadata only. Never call Cleanup::main/runtime.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])throw new RuntimeException('NO_DRIVERS_ONLY');
require_once __DIR__.'/../../tools/synthetic-demo/gatec-r2-cleanup/Policy.php';
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{$checks++;if(!$ok)throw new RuntimeException($label);};
$deny=static function(callable $f)use($check):void{$caught=false;try{$f();}catch(RuntimeException){$caught=true;}$check($caught,'refusal required');};
$check(GateCR2CleanupPolicy::RUN==='91b007b426a4555bcc926cb2d82fc24d','exact failed run');
$check(count(GateCR2CleanupPolicy::RECEIPTS)===6,'six independently supplied pins');
foreach(GateCR2CleanupPolicy::RECEIPTS as $name=>$hash)$check(preg_match('/\A[a-f0-9]{64}\z/D',$hash)===1,'valid receipt fingerprint');
GateCR2CleanupPolicy::receipts(GateCR2CleanupPolicy::RECEIPTS);
foreach(array_keys(GateCR2CleanupPolicy::RECEIPTS) as $name){$pins=GateCR2CleanupPolicy::RECEIPTS;$pins[$name]=str_repeat('0',64);$deny(fn()=>GateCR2CleanupPolicy::receipts($pins));}
$deny(fn()=>GateCR2CleanupPolicy::receipts([]));
for($i=0;$i<=5;$i++){
    $r=GateCR2CleanupPolicy::expected($i);$check(count(array_filter($r['databases']))+count(array_filter($r['accounts']))===5-$i,'one resource removed per checkpoint');
    GateCR2CleanupPolicy::presence($r,$i);$bad=$r;$bad['databases']['oro_demo_r3_acceptance_20261122']=!$bad['databases']['oro_demo_r3_acceptance_20261122'];
    $deny(fn()=>GateCR2CleanupPolicy::presence($bad,$i));
}
$deny(fn()=>GateCR2CleanupPolicy::expected(-1));$deny(fn()=>GateCR2CleanupPolicy::expected(6));
$report=['status'=>'FABRICATED_PREFLIGHT','run_id'=>GateCR2CleanupPolicy::RUN];$approved=GateCR2CleanupPolicy::hash($report);
$trace=[];$sql=[];
GateCR2CleanupPolicy::execute($approved,$report,
    static function()use(&$trace):void{$trace[]='started';},
    static function(int $n)use(&$trace):void{$trace[]='guard'.$n;},
    static function(string $kind,int $n,array $step)use(&$trace):void{$trace[]=$kind.$n;},
    static function(string $s)use(&$sql,&$trace):void{$sql[]=$s;$trace[]='mutate'.count($sql);});
$check($sql===array_column(GateCR2CleanupPolicy::STEPS,2),'exactly five fixed DDL statements, correct order');
$check(count(array_filter($trace,static fn($s)=>str_starts_with($s,'intent')))===5&&count(array_filter($trace,static fn($s)=>str_starts_with($s,'done')))===5,'five intent/done pairs');
for($i=1;$i<=5;$i++){
    $at=array_search('mutate'.$i,$trace,true);$check($trace[$at-1]==='guard'.($i-1)&&$trace[$at-2]==='intent'.$i,'guard and durable intent precede each drop');
    $check($trace[$at+1]==='guard'.$i&&$trace[$at+2]==='done'.$i,'presence check precedes durable done');
}
// Fault every callback boundary; no mutation is retried or continued after failure.
for($failure=1;$failure<=count($trace);$failure++){
    $events=[];$mutations=[];$counter=0;
    $record=static function(string $label)use(&$events,&$counter,$failure):void{$events[]=$label;$counter++;if($counter===$failure)throw new RuntimeException('INJECTED_BOUNDARY_FAILURE');};
    $caught=false;
    try{GateCR2CleanupPolicy::execute($approved,$report,
        static fn()=>$record('started'),static fn(int $n)=>$record('guard'.$n),
        static fn(string $k,int $n,array $s)=>$record($k.$n),
        static function(string $s)use(&$mutations,$record):void{$mutations[]=$s;$record('mutate'.count($mutations));});
    }catch(RuntimeException){$caught=true;}
    $check($caught&&count($events)===$failure,'all failures stop at exact boundary');
    $check(count($mutations)===count(array_unique($mutations)),'no retry or duplicate mutation after failure');
}
$started=false;
$deny(static function()use(&$started,$report):void{GateCR2CleanupPolicy::execute(str_repeat('0',64),$report,static function()use(&$started):void{$started=true;},static fn()=>null,static fn()=>null,static fn()=>null);});
$check(!$started,'mismatched approval cannot create journal');
foreach(['oro_demo_r3_acceptance_20261122','oro_demo_r3_%','oro\_demo\_r3\_%','ORO_DEMO_R3_%','%'] as $p)$check(GateCR2CleanupPolicy::grantPattern($p,GateCR2CleanupPolicy::DATABASES[0]),'matching schema grant detected');
foreach(['unrelated_database','oro_demo_r3_other_20261122','oro\_demo\_r3\_restore\_20261122'] as $p)$check(!GateCR2CleanupPolicy::grantPattern($p,GateCR2CleanupPolicy::DATABASES[0]),'unrelated pattern does not match');
$source=file_get_contents(__DIR__.'/../../tools/synthetic-demo/gatec-r2-cleanup/Cleanup.php');
$check(str_contains($source,'C_EXTERNAL_OBJECT_REVIEW_REQUIRED')&&str_contains($source,"'VIEWS'=>'TABLE_SCHEMA','TRIGGERS'=>'TRIGGER_SCHEMA','ROUTINES'=>'ROUTINE_SCHEMA','EVENTS'=>'EVENT_SCHEMA'"),'all four object classes fail closed');
$check(!str_contains($source,'VIEW_DEFINITION')&&!str_contains($source,'ACTION_STATEMENT')&&!str_contains($source,'ROUTINE_DEFINITION')&&!str_contains($source,'EVENT_DEFINITION'),'no operational object definitions read');
$check(!str_contains($source,'oro_live_v2')&&!str_contains($source,'getenv(')&&!str_contains($source,'load-production.php'),'no application config/production target');
$check(str_contains($source,"self::path(GateCR2CleanupPolicy::STATE.'/credentials.json',true)")&&!str_contains($source,"file_get_contents(GateCR2CleanupPolicy::STATE.'/credentials.json')"),'credentials metadata only');
$check(str_contains($source,"'test-started.json','tested.json','restore-started.json'"),'backup excluded from JSON contents reader');
$check(strpos($source,'if(!chmod($file,0600))')<strpos($source,'fwrite($f,$b)'),'private mode checked before checkpoint write');
$check(str_contains($source,'!fflush($f)||!fsync($f)')&&str_contains($source,'self::sync(dirname(GateCR2CleanupPolicy::JOURNAL))'),'checkpoint file and parent durability');
$check(str_contains($source,"throw new RuntimeException('C_JOURNAL_EXISTS_NO_RETRY')")&&!preg_match('/\b(?:unlink|rmdir|rename)\s*\(/',$source),'existing journal never repaired/deleted');
echo json_encode(['status'=>'PASS','checks'=>$checks,'database_drivers'=>PDO::getAvailableDrivers(),'database_connections'=>false,'cleanup_executed'=>false,'callbacks_only'=>true]),PHP_EOL;

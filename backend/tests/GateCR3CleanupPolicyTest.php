<?php
declare(strict_types=1);
// Inert callbacks and fabricated metadata only. Never call Cleanup::main/runtime.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])throw new RuntimeException('NO_DRIVERS_ONLY');
require_once __DIR__.'/../../tools/synthetic-demo/gatec-r3-cleanup/Policy.php';
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{$checks++;if(!$ok)throw new RuntimeException($label);};
$deny=static function(callable $f)use($check):void{$caught=false;try{$f();}catch(RuntimeException){$caught=true;}$check($caught,'refusal required');};
$check(GateCR3CleanupPolicy::RUN==='e8b06ac611ad2cd3e6c5df557a92830e','exact accepted run');
$check(count(GateCR3CleanupPolicy::RECEIPTS)===7,'seven independently supplied pins');
foreach(GateCR3CleanupPolicy::RECEIPTS as $name=>$hash)$check(preg_match('/\A[a-f0-9]{64}\z/D',$hash)===1,'valid receipt fingerprint');
GateCR3CleanupPolicy::receipts(GateCR3CleanupPolicy::RECEIPTS);
foreach(array_keys(GateCR3CleanupPolicy::RECEIPTS) as $name){$pins=GateCR3CleanupPolicy::RECEIPTS;$pins[$name]=str_repeat('0',64);$deny(fn()=>GateCR3CleanupPolicy::receipts($pins));}
$deny(fn()=>GateCR3CleanupPolicy::receipts([]));
$oldPins=GateCR3CleanupPolicy::RECEIPTS;$oldPins['owner.json']='e98d433d58fb5335f299614265e157c937e0858c43c85ba1fba0b303e7e4ba02';
$deny(fn()=>GateCR3CleanupPolicy::receipts($oldPins));
$tested=['status'=>'PASS','production_access'=>false,'http_or_android_tested'=>false,
    'schema_sha256'=>GateCR3CleanupPolicy::SCHEMA,'rows_sha256'=>GateCR3CleanupPolicy::ROWS,
    'counts'=>['users'=>18,'residents'=>1993],'operational_sha256'=>str_repeat('a',64)];
$restored=['status'=>'PASS','schema_sha256'=>GateCR3CleanupPolicy::SCHEMA,'rows_sha256'=>GateCR3CleanupPolicy::ROWS,
    'backup_sha256'=>GateCR3CleanupPolicy::RECEIPTS['backup.json'],'original_target_refused_on_restore'=>true,
    'native_foreign_keys_and_checks_enabled'=>true,'production_backup_verified'=>false];
GateCR3CleanupPolicy::restored($tested,$restored,GateCR3CleanupPolicy::RECEIPTS['backup.json']);$check(true,'safe passed restore fields accepted');
foreach(['status'=>'FAILED','schema_sha256'=>str_repeat('0',64),'rows_sha256'=>str_repeat('0',64),
    'backup_sha256'=>str_repeat('0',64),'original_target_refused_on_restore'=>false,
    'native_foreign_keys_and_checks_enabled'=>false,'production_backup_verified'=>true] as $field=>$bad){
    $changed=$restored;$changed[$field]=$bad;$deny(fn()=>GateCR3CleanupPolicy::restored($tested,$changed,GateCR3CleanupPolicy::RECEIPTS['backup.json']));
    unset($changed[$field]);$deny(fn()=>GateCR3CleanupPolicy::restored($tested,$changed,GateCR3CleanupPolicy::RECEIPTS['backup.json']));
}
foreach(['status'=>'FAILED','production_access'=>true,'http_or_android_tested'=>true,'schema_sha256'=>str_repeat('0',64),'rows_sha256'=>str_repeat('0',64)] as $field=>$bad){
    $changed=$tested;$changed[$field]=$bad;$deny(fn()=>GateCR3CleanupPolicy::restored($changed,$restored,GateCR3CleanupPolicy::RECEIPTS['backup.json']));
}
$deny(fn()=>GateCR3CleanupPolicy::restored($tested,$restored,str_repeat('0',64)));
GateCR3CleanupPolicy::snapshot($tested,GateCR3CleanupPolicy::SCHEMA,GateCR3CleanupPolicy::ROWS,$tested['counts'],$tested['operational_sha256']);
$check(true,'identical restored and source snapshots accepted');
$deny(fn()=>GateCR3CleanupPolicy::snapshot($tested,GateCR3CleanupPolicy::SCHEMA,str_repeat('0',64),$tested['counts'],$tested['operational_sha256']));
$deny(fn()=>GateCR3CleanupPolicy::snapshot($tested,str_repeat('0',64),GateCR3CleanupPolicy::ROWS,$tested['counts'],$tested['operational_sha256']));
$deny(fn()=>GateCR3CleanupPolicy::snapshot($tested,GateCR3CleanupPolicy::SCHEMA,GateCR3CleanupPolicy::ROWS,[],$tested['operational_sha256']));
$deny(fn()=>GateCR3CleanupPolicy::snapshot($tested,GateCR3CleanupPolicy::SCHEMA,GateCR3CleanupPolicy::ROWS,$tested['counts'],str_repeat('0',64)));
for($i=0;$i<=5;$i++){
    $r=GateCR3CleanupPolicy::expected($i);$check(count(array_filter($r['databases']))+count(array_filter($r['accounts']))===5-$i,'one resource removed per checkpoint');
    GateCR3CleanupPolicy::presence($r,$i);$bad=$r;$bad['databases']['oro_demo_r3_acceptance_20261122']=!$bad['databases']['oro_demo_r3_acceptance_20261122'];
    $deny(fn()=>GateCR3CleanupPolicy::presence($bad,$i));
}
$deny(fn()=>GateCR3CleanupPolicy::expected(-1));$deny(fn()=>GateCR3CleanupPolicy::expected(6));
$report=['status'=>'FABRICATED_PREFLIGHT','run_id'=>GateCR3CleanupPolicy::RUN];$approved=GateCR3CleanupPolicy::hash($report);
$trace=[];$sql=[];
GateCR3CleanupPolicy::execute($approved,$report,
    static function()use(&$trace):void{$trace[]='started';},
    static function(int $n)use(&$trace):void{$trace[]='guard'.$n;},
    static function(string $kind,int $n,array $step)use(&$trace):void{$trace[]=$kind.$n;},
    static function(string $s)use(&$sql,&$trace):void{$sql[]=$s;$trace[]='mutate'.count($sql);});
$check($sql===array_column(GateCR3CleanupPolicy::STEPS,2),'exactly five fixed DDL statements, correct order');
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
    try{GateCR3CleanupPolicy::execute($approved,$report,
        static fn()=>$record('started'),static fn(int $n)=>$record('guard'.$n),
        static fn(string $k,int $n,array $s)=>$record($k.$n),
        static function(string $s)use(&$mutations,$record):void{$mutations[]=$s;$record('mutate'.count($mutations));});
    }catch(RuntimeException){$caught=true;}
    $check($caught&&count($events)===$failure,'all failures stop at exact boundary');
    $check(count($mutations)===count(array_unique($mutations)),'no retry or duplicate mutation after failure');
}
$started=false;
$deny(static function()use(&$started,$report):void{GateCR3CleanupPolicy::execute(str_repeat('0',64),$report,static function()use(&$started):void{$started=true;},static fn()=>null,static fn()=>null,static fn()=>null);});
$check(!$started,'mismatched approval cannot create journal');
foreach(['oro_demo_r3_acceptance_20261122','oro_demo_r3_%','oro\_demo\_r3\_%','ORO_DEMO_R3_%','%'] as $p)$check(GateCR3CleanupPolicy::grantPattern($p,GateCR3CleanupPolicy::DATABASES[0]),'matching schema grant detected');
foreach(['unrelated_database','oro_demo_r3_other_20261122','oro\_demo\_r3\_restore\_20261122'] as $p)$check(!GateCR3CleanupPolicy::grantPattern($p,GateCR3CleanupPolicy::DATABASES[0]),'unrelated pattern does not match');
$source=file_get_contents(__DIR__.'/../../tools/synthetic-demo/gatec-r3-cleanup/Cleanup.php');
$check(str_contains($source,'C_EXTERNAL_OBJECT_REVIEW_REQUIRED')&&str_contains($source,"'VIEWS'=>'TABLE_SCHEMA','TRIGGERS'=>'TRIGGER_SCHEMA','ROUTINES'=>'ROUTINE_SCHEMA','EVENTS'=>'EVENT_SCHEMA'"),'all four object classes fail closed');
$check(!str_contains($source,'VIEW_DEFINITION')&&!str_contains($source,'ACTION_STATEMENT')&&!str_contains($source,'ROUTINE_DEFINITION')&&!str_contains($source,'EVENT_DEFINITION'),'no operational object definitions read');
$check(!str_contains($source,'oro_live_v2')&&!str_contains($source,'getenv(')&&!str_contains($source,'load-production.php'),'no application config/production target');
$check(str_contains($source,"self::path(GateCR3CleanupPolicy::STATE.'/credentials.json',true)")&&!str_contains($source,"file_get_contents(GateCR3CleanupPolicy::STATE.'/credentials.json')"),'credentials metadata only');
$check(str_contains($source,"'test-started.json','tested.json','restore-started.json'"),'backup excluded from JSON contents reader');
$check(str_contains($source,"'restore-started.json','restored.json'")&&str_contains($source,'GateCR3CleanupPolicy::restored('),'restored receipt safely reconciled');
$check(str_contains($source,'GateCR3CleanupPolicy::snapshot(')&&!str_contains($source,'C_RESTORE_NOT_EMPTY'),'restore must retain matching rows instead of old empty-r2 baseline');
$check(strpos($source,'if(!chmod($file,0600))')<strpos($source,'fwrite($f,$b)'),'private mode checked before checkpoint write');
$check(str_contains($source,'!fflush($f)||!fsync($f)')&&str_contains($source,'self::sync(dirname(GateCR3CleanupPolicy::JOURNAL))'),'checkpoint file and parent durability');
$check(str_contains($source,"throw new RuntimeException('C_JOURNAL_EXISTS_NO_RETRY')")&&!preg_match('/\b(?:unlink|rmdir|rename)\s*\(/',$source),'existing journal never repaired/deleted');
echo json_encode(['status'=>'PASS','checks'=>$checks,'database_drivers'=>PDO::getAvailableDrivers(),'database_connections'=>false,'cleanup_executed'=>false,'callbacks_only'=>true]),PHP_EOL;

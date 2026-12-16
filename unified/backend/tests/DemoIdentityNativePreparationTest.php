<?php
declare(strict_types=1);
// Database-free: no drivers, no native entry-point invocation, no file writes.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])throw new RuntimeException('No-driver test required.');
require_once __DIR__.'/../../tools/synthetic-demo/native-r3-1/common.php';
require_once __DIR__.'/../../tools/synthetic-demo/native-r3-1/rehearsal.php';
$n=0;
$check=static function(bool $ok,string $label)use(&$n):void{$n++;if(!$ok)throw new RuntimeException($label);};
$deny=static function(callable $f,string $label)use($check):void{$bad=false;try{$f();}catch(Throwable){$bad=true;}$check($bad,$label);};
foreach([DemoNativeScope::LAB,DemoNativeScope::RESTORE] as $db)$check(DemoNativeScope::db($db)===$db,'fixed synthetic database');
foreach(['oro_live_v2','mysql','',DemoNativeScope::LAB.';DROP','oro_demo_other'] as $db)$deny(fn()=>DemoNativeScope::db($db),'unknown target refused');
$expected=['host'=>'srv2145834','server_id'=>1,'port'=>3306];
$actual=$expected+['db'=>DemoNativeScope::LAB,'identity'=>'oro_demo_r3_test@localhost','version'=>'10.11.14-MariaDB-0ubuntu0.24.04.1','role'=>null,'fk'=>1,'ck'=>1,'strict'=>1,'sql_mode'=>'STRICT_TRANS_TABLES'];
DemoNativeScope::identity($actual,$expected,DemoNativeScope::LAB,DemoNativeScope::USERS[0]);$check(true,'inert metadata accepted without connection');
foreach(['db'=>'oro_live_v2','identity'=>'root@localhost','host'=>'different','server_id'=>2,'port'=>3317,'version'=>'8.0-MySQL','role'=>'admin','fk'=>0,'ck'=>0,'strict'=>0,'sql_mode'=>''] as $key=>$value){$bad=$actual;$bad[$key]=$value;$deny(fn()=>DemoNativeScope::identity($bad,$expected,DemoNativeScope::LAB,DemoNativeScope::USERS[0]),'metadata mismatch '.$key);}
$bad=$actual;unset($bad['role']);$deny(fn()=>DemoNativeScope::identity($bad,$expected,DemoNativeScope::LAB,DemoNativeScope::USERS[0]),'missing role metadata');
foreach([[],['test'],['test','setup','forged']] as $args)$deny(fn()=>demoNativeMain($args),'no implicit action or environment authorization');
$deny(fn()=>DemoNativeScope::save('../escape.json',[]),'evidence path traversal');
$deny(fn()=>DemoNativeScope::read('../credentials.json'),'private read allowlist');
if(PHP_OS_FAMILY!=='Linux')$deny(fn()=>DemoNativeScope::environment(),'wrong runtime refused before credentials or DB');
$root=dirname(__DIR__,2);$source=file_get_contents($root.'/tools/synthetic-demo/native-r3-1/rehearsal.php');$common=file_get_contents($root.'/tools/synthetic-demo/native-r3-1/common.php');
foreach(['getenv(','.env','load-production.php','proc_open(','shell_exec(','curl_exec(','mail('] as $forbidden)$check(!str_contains($source.$common,$forbidden),'no transport/config/process dependency '.$forbidden);
$check(str_contains($source,"'test-started.json'")&&str_contains($source,"'restore-started.json'"),'unknown outcomes refuse repeat');
$check(str_contains($source,"'START TRANSACTION READ ONLY'")&&str_contains($source,'$from->rollBack()'),'consistent read-only synthetic snapshot');
$check(str_contains($source,'DemoNativeScope::rows($watch)!==$backup[\'rows\']'),'independent full-row restore check');
$check(str_contains($source,"'RESTORE_OLD_TARGET_NOT_REFUSED'"),'restored target cannot reuse original approval');
$check(str_contains($source,"'CLEANUP_CHANGED_OR_UNOWNED'")&&str_contains($source,"'cleanup-intent.json'"),'cleanup verifies receipt before fixed-name drops');
$sql=file_get_contents($root.'/tools/synthetic-demo/native-r3-1/fixture.sql');
$check(substr_count($sql,'CREATE TABLE ')===5&&!preg_match('/\b(?:USE|DROP|ALTER|GRANT|CALL)\b/i',preg_replace('/^--[^\r\n]*/m','',$sql)),'only five fixture DDL statements');
$check(!str_contains($source,'native_acceptance_passed'),'does not forge production operator prerequisite');
echo json_encode(['status'=>'PASS','checks'=>$n,'engine'=>'no PDO drivers; inert metadata and static contracts','native_executed'=>false,'credentials_or_authorization_created'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;

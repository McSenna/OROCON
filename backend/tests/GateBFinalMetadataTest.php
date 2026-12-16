<?php
declare(strict_types=1);
// Pure parsing/static contracts only; no PDO drivers, native action, receipts or files written.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])throw new RuntimeException('No-driver test only.');
require_once __DIR__.'/../../tools/synthetic-demo/gate-b-final-metadata.php';
$n=0;$check=static function(bool $ok,string $label)use(&$n):void{$n++;if(!$ok)throw new RuntimeException($label);};
$deny=static function(callable $f,string $label)use($check):void{$denied=false;try{$f();}catch(Throwable){$denied=true;}$check($denied,$label);};
$rows=array_map(static fn($kind)=>['kind'=>$kind,'objects'=>'0','unreadable_definitions'=>'0','direct_target_references'=>'0','target_account_definers'=>'0'],GateBFinalMetadata::KINDS);
$parsed=GateBFinalMetadata::rows($rows);$check(array_keys($parsed)===GateBFinalMetadata::KINDS,'explicit four kinds');
$live=$rows;$live[3]['objects']='7';$check(GateBFinalMetadata::rows($live)['VIEW']['objects']===7,'real object counts retained');
$deny(fn()=>GateBFinalMetadata::rows(array_slice($rows,1)),'absent group refused');
$deny(fn()=>GateBFinalMetadata::rows([...$rows,$rows[0]]),'duplicate refused');
$bad=$rows;$bad[0]['kind']='FORGED';$deny(fn()=>GateBFinalMetadata::rows($bad),'unknown refused');
foreach(['unreadable_definitions','direct_target_references','target_account_definers'] as $column){$bad=$rows;$bad[0][$column]='1';$deny(fn()=>GateBFinalMetadata::rows($bad),'dependency or visibility refused');}
foreach([null,true,false,-1,'-1','01','1.1','1e2',str_repeat('9',99)] as $v)$deny(fn()=>GateBFinalMetadata::count($v),'malformed count refused');
foreach([0,1,2,3,5,'0',null] as $v)$deny(fn()=>GateBFinalMetadata::visibility($v),'incomplete visibility refused');
GateBFinalMetadata::visibility('4');$check(true,'explicit four global privileges');
$sql=GateBFinalMetadata::sql();
$check(str_contains($sql,'LEFT JOIN')&&str_contains($sql,'COUNT(d.kind)'),'catalog counts not inferred from missing groups');
$check(substr_count($sql,'WHERE ')===4,'all four definitions are scoped');
$check(!preg_match('/\b(?:INSERT|UPDATE|DELETE|CREATE|ALTER|DROP|GRANT|REVOKE|CALL|INTO\s+OUTFILE)\b/i',$sql),'query SELECT only');
foreach(['information_schema.VIEWS','information_schema.ROUTINES','information_schema.TRIGGERS','information_schema.EVENTS','DEFINER'] as $s)$check(str_contains($sql,$s),'fixed catalog source');
foreach(['oro_demo_r3_test@localhost','oro_demo_r3_observer@localhost','oro_demo_r3_restore@localhost'] as $u)$check(str_contains($sql,$u),'definer dependency refused');
foreach([[],['script','forged']] as $args)$deny(fn()=>GateBFinalMetadata::main($args),'missing approval before runtime');
$deny(fn()=>GateBFinalMetadata::main(['script','OWNER-APPROVED-FINAL-DEPENDENCY-CHECK']),'no-driver runtime refuses before files/connection');
echo json_encode(['status'=>'PASS','checks'=>$n,'database_drivers'=>PDO::getAvailableDrivers(),'native_catalog_query_executed'=>false,'cleanup_executed'=>false]),PHP_EOL;

<?php
declare(strict_types=1);
// No drivers/credentials/PDO construction, no native entry point or filesystem write.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])throw new RuntimeException('No-driver execution only.');
$source=__DIR__.'/../../release-candidates/oroconnect-gatec-final-20261122-r2/tools/synthetic-demo/native-r3-1/';
require_once $source.'rehearsal.php';
$checks=0;
function warningCheck(bool $ok,string $label):void{global $checks;$checks++;if(!$ok)throw new RuntimeException($label);}
$caught=null;$swallowed=false;
set_error_handler('demoNativeWarning');
try{
    try{trigger_error('PRIVATE_SYNTHETIC_WARNING_MUST_NOT_ESCAPE',E_USER_WARNING);}catch(RuntimeException){$swallowed=true;}
}catch(Error $e){$caught=$e;}finally{restore_error_handler();}
warningCheck(!$swallowed,'warning does not count as expected RuntimeException refusal');
warningCheck($caught instanceof Error&&$caught->getMessage()==='SCOPE_PHP_WARNING','warning terminates native phase with fixed safe code');
$report=DemoNativeDiagnostics::report($caught);
warningCheck($report['status']==='STOP_PRESERVE_EVIDENCE'&&$report['code']==='SCOPE_PHP_WARNING','safe failure evidence');
warningCheck($report['failure_kind']==='php_error'&&!str_contains(json_encode($report),'PRIVATE_SYNTHETIC'),'warning content not exposed');
foreach([E_WARNING,E_NOTICE,E_USER_NOTICE,E_USER_DEPRECATED] as $severity){
    $error=null;try{demoNativeWarning($severity,'PRIVATE_MESSAGE','PRIVATE_PATH',123);}catch(Error $e){$error=$e;}
    warningCheck($error?->getMessage()==='SCOPE_PHP_WARNING','every PHP diagnostic fails closed');
}
$common=file_get_contents($source.'common.php');$driver=file_get_contents($source.'rehearsal.php');
warningCheck(strpos($driver,'DemoNativeScope::gateBCompleted();')<strpos($driver,'$root=DemoNativeScope::root();'),'receipt validation before database connection');
warningCheck(str_contains($common,'69ef011589bad95b82ee04affc91122336978c4b628d84f664ab75bbe7323666'),'actual owner-reported completion pinned');
warningCheck(str_contains($common,'self::syncDirectory(self::HOME);self::syncDirectory(dirname(self::HOME));'),'directory and parent durable before caller proceeds');
warningCheck(str_contains($common,"throw new RuntimeException('SCOPE_EVIDENCE_MODE')"),'receipt mode result checked');
echo json_encode(['status'=>'PASS','checks'=>$checks,'database_drivers'=>PDO::getAvailableDrivers(),'native_entry_point_executed'=>false,'database_connections'=>false]),PHP_EOL;

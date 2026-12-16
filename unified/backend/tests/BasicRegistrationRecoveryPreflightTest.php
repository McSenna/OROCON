<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(78);
require_once __DIR__.'/../services/BasicRegistrationProductionRuntime.php';
$n=0;$ok=function($v)use(&$n){$n++;if(!$v)throw new RuntimeException('BASIC_RECOVERY_PREFLIGHT_'.$n);};
$deny=function($f)use($ok){try{$f();}catch(RuntimeException){$ok(true);return;}$ok(false);};
$deny(fn()=>BasicRegistrationProductionRuntime::assertRecoveryReady([]));
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oro-basic-recovery-'.bin2hex(random_bytes(8));mkdir($root,0700);$root=realpath($root);
$journal=$root.DIRECTORY_SEPARATOR.'journal';mkdir($journal,0700);$key=$root.DIRECTORY_SEPARATOR.'key';file_put_contents($key,str_repeat('K',32));chmod($key,0600);
$dataset=str_repeat('e',32);$p=['execution_authorized'=>true,'dataset_id'=>$dataset,'directory'=>$journal,'key_file'=>$key,'minimum_sequence'=>0,'checkpoint_sha256'=>hash('sha256','oroconnect-recovery-v1:'.$dataset),'expires_at'=>time()+120,'approval_reference'=>'FICTIONAL TEST ONLY'];
$c=['retention_operator_user_id'=>2,'private_datadir'=>$root.DIRECTORY_SEPARATOR.'db','registration_recovery'=>['execution_authorized'=>true,'backup_directory'=>$root.DIRECTORY_SEPARATOR.'backup','journal'=>$p]];
try{
 $deny(fn()=>BasicRegistrationProductionRuntime::assertRecoveryReady($c)); // Initialization is never fabricated by a capability request.
 $j=RegistrationRecoveryRuntime::journal($c);$j->initialize();BasicRegistrationProductionRuntime::assertRecoveryReady($c);$ok($j->snapshot()['sequence']===0);
 foreach([['execution_authorized'=>false],['expires_at'=>time()-1],['minimum_sequence'=>1],['checkpoint_sha256'=>str_repeat('0',64)]]as $change){$b=$c;$b['registration_recovery']['journal']=array_replace($p,$change);$deny(fn()=>BasicRegistrationProductionRuntime::assertRecoveryReady($b));}
 $b=$c;$b['registration_recovery']['journal']['directory']=$root.DIRECTORY_SEPARATOR.'db'.DIRECTORY_SEPARATOR.'journal';$deny(fn()=>BasicRegistrationProductionRuntime::assertRecoveryReady($b));
 $before=$j->snapshot();$deny(fn()=>$j->initialize());$ok($j->snapshot()===$before);
 echo json_encode(['status'=>'BASIC_NATIVE_RECOVERY_PREFLIGHT_PASS','checks'=>$n,'scope'=>'real private journal; no registration/DB/provider execution','production_changed'=>false,'database_connections'=>0]),PHP_EOL;
}finally{foreach(new DirectoryIterator($journal)as $f)if(!$f->isDot()&&$f->isFile()&&!$f->isLink())unlink($f->getPathname());rmdir($journal);unlink($key);rmdir($root);}

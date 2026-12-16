<?php
declare(strict_types=1);
require_once __DIR__.'/../../tools/synthetic-demo/gate-b-ro-recovery/Metadata.php';
require_once __DIR__.'/../../tools/synthetic-demo/gate-b-ro-recovery/Inspect.php';
if(PDO::getAvailableDrivers()!==[])throw new RuntimeException('Database-free configuration required');
$n=0;
$check=static function(bool $ok,string $label)use(&$n):void{$n++;if(!$ok)throw new RuntimeException($label);};
$deny=static function(callable $fn,string $label)use($check):void{$denied=false;try{$fn();}catch(Throwable $e){$denied=true;}$check($denied,$label);};
$row=['kind'=>'VIEW','unreadable_definitions'=>'0','direct_target_references'=>'0'];
$good=GateBRoMetadata::rows([$row,['kind'=>'ROUTINE','unreadable_definitions'=>0,'direct_target_references'=>0]]);
$check(array_keys($good)===['VIEW','ROUTINE'],'actual kinds preserved');
$check(!array_key_exists('TRIGGER',$good)&&!array_key_exists('EVENT',$good),'missing kinds not inferred');
$check($good['VIEW']===['unreadable_definitions'=>0,'direct_target_references'=>0],'native string counts converted');
$check(GateBRoMetadata::rows([])===[],'empty result not fabricated');
foreach(['TRIGGER','EVENT'] as $kind){$r=$row;$r['kind']=$kind;$check(array_keys(GateBRoMetadata::rows([$r]))===[$kind],'all four supported kinds');}
foreach([null,true,false,-1,'-1','0.0','00','PRIVATE_SENTINEL','999999999999999999999999'] as $value){
 foreach(['unreadable_definitions','direct_target_references'] as $column){$r=$row;$r[$column]=$value;$deny(fn()=>GateBRoMetadata::rows([$r]),'invalid count');}
}
foreach(['unreadable_definitions','direct_target_references'] as $column){$r=$row;$r[$column]='1';$deny(fn()=>GateBRoMetadata::rows([$r]),'nonzero count refusal');}
$deny(fn()=>GateBRoMetadata::rows([$row,$row]),'duplicate kind');
$bad=$row;$bad['kind']='PRIVATE_SENTINEL';$deny(fn()=>GateBRoMetadata::rows([$bad]),'unknown kind');
$bad=$row;$bad['extra']='PRIVATE_SENTINEL';$deny(fn()=>GateBRoMetadata::rows([$bad]),'extra columns');
$bad=$row;unset($bad['kind']);$deny(fn()=>GateBRoMetadata::rows([$bad]),'missing columns');
foreach(['inspect','metadata'] as $a)$check(GateBRoRecovery::action(['script',$a])===$a,'read-only action');
foreach([[],['script'],['script','execute'],['script','cleanup'],['script','metadata','extra']] as $args)$deny(fn()=>GateBRoRecovery::action($args),'unsupported action');
$prefix='';foreach(['Policy.php','cleanup.php','inspect-r3-retained-603b5967.php','module-check.php','run.sh','MANIFEST.json'] as $f)$prefix.=$f.': OK'."\n";
$report=['status'=>'GATE_B_PREFLIGHT_PASS','original_run_id'=>GateBRoRecovery::RUN,'source_manifest_sha256'=>'d4ff7dd4953b4c9666e3fbc0895f224e9782b7e991fd14c373ca14aa175ff7c0','production_access'=>false,'gate_c_authorized'=>false];
$digest=static function(array $r):array{unset($r['preflight_sha256']);$r['preflight_sha256']=hash('sha256',json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));return $r;};
$report=$digest($report);$raw=$prefix.json_encode($report,JSON_THROW_ON_ERROR);
$check(GateBRoRecovery::decodeCapture($raw)===$report,'pure canonical report parser');
foreach(['bad prefix','PRIVATE_SENTINEL'] as $text)$deny(fn()=>GateBRoRecovery::decodeCapture($text),'prefix refused');
foreach(['status'=>'STOP','original_run_id'=>str_repeat('0',32),'source_manifest_sha256'=>str_repeat('0',64),'production_access'=>true,'gate_c_authorized'=>true] as $key=>$value){$r=$report;$r[$key]=$value;$r=$digest($r);$deny(fn()=>GateBRoRecovery::decodeCapture($prefix.json_encode($r)),'capture identity');}
$changed=$report;$changed['extra']='changed';$deny(fn()=>GateBRoRecovery::decodeCapture($prefix.json_encode($changed)),'digest drift');
$before=['status'=>'READ_ONLY_RECONCILED','run_id'=>GateBRoRecovery::RUN,'production_access'=>false,'receipts'=>GateBRoRecovery::RECEIPTS,'expired_now'=>false,'schemas'=>['fixture'=>'original']];
$now=$before;$now['expired_now']=true;GateBRoRecovery::current($now,$before);$check(true,'historical expiry not renewed');
$now['schemas']['fixture']='changed';$deny(fn()=>GateBRoRecovery::current($now,$before),'baseline drift');
$now=$before;$now['receipts']['owner.json']=str_repeat('0',64);$deny(fn()=>GateBRoRecovery::current($now,$before),'receipt drift');
$check(GateBRoRecovery::CANONICAL==='d2ba8cfe5113b35e503876c4828d953015cbee8dfcf21590f5e6b02775b1a46d','owner reported canonical bound');
$safe=GateBRoRecovery::failure(new RuntimeException('PRIVATE_SENTINEL password query'));
$check($safe['code']==='RO_REFUSED'&&!str_contains(json_encode($safe),'PRIVATE_SENTINEL'),'exception redacted');
$check($safe['cleanup_authorized']===false&&$safe['cleanup_performed']===false,'no cleanup approval or execution');
$e=new PDOException('PRIVATE_SENTINEL',23000);$safe=GateBRoRecovery::failure($e);$check(($safe['sqlstate']??null)==='23000'&&!str_contains(json_encode($safe),'PRIVATE_SENTINEL'),'SQLSTATE only');
$runtime=false;try{GateBRoRecovery::main(['script','inspect']);}catch(RuntimeException $e){$runtime=$e->getMessage()==='RO_RUNTIME';}finally{restore_error_handler();}
$check($runtime,'native path refused before filesystem/connection in no-driver test');
echo json_encode(['status'=>'PASS','checks'=>$n,'database_drivers'=>PDO::getAvailableDrivers(),'native_inspection_executed'=>false,'cleanup_executed'=>false]),PHP_EOL;

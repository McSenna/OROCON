<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/support/Phase7cReconciliation.php';
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);++$checks;};
$deny=static function(callable $f,string $label)use($check):void{try{$f();}catch(RuntimeException $e){$check(true,$label);return;}$check(false,$label);};
$check(PDO::getAvailableDrivers()===[],'no database driver');
Phase7cDiagnostic::at('anchor_loading');
$check(Phase7cDiagnostic::failure()===['verification'=>'FAIL','stage'=>'anchor_loading','code'=>'VERIFICATION_FAILED'],'safe known stage');
Phase7cDiagnostic::at('/private/token/password');
$check(Phase7cDiagnostic::failure()===['verification'=>'FAIL','stage'=>'internal','code'=>'VERIFICATION_FAILED'],'unknown diagnostic redacted');
$calls=0;
$deny(function()use(&$calls){Phase7cReconciliation::observerFiles('check',Phase7cReconciliation::REGRESSION,['old'=>'hash'],['old'=>'hash'],function()use(&$calls){++$calls;throw new RuntimeException('Frozen final evidence missing');});},'equal old map cannot bypass pinned policy');
$check($calls===1,'pinned policy invoked for equal maps');
$deny(fn()=>Phase7cReconciliation::observerFiles('check',str_repeat('0',64),[],[],fn()=>null),'unknown pinned anchor denied');
$real=realpath(__DIR__.'/../uploads_func_test');
$variant=str_replace('\\','/',$real).'/';
$check(Phase7cReconciliation::canonicalDirectory($variant,$real)===$real,'equivalent path spelling');
$deny(fn()=>Phase7cReconciliation::canonicalDirectory($real.'/../uploads_func_test',$real),'traversal refused');
$check(Phase7cReconciliation::assertPhysicalIdentity('C:/Safe/Uploads','c:\\safe\\uploads',false,0040755)==='c:\\safe\\uploads','Windows physical spelling');
$deny(fn()=>Phase7cReconciliation::assertPhysicalIdentity('C:/safe/uploads/link','C:/outside',false,0040755),'junction target escape refused');
$deny(fn()=>Phase7cReconciliation::assertPhysicalIdentity('C:/safe/uploads/link','C:/safe/uploads/link',true,0040755),'symlink refused');
$deny(fn()=>Phase7cReconciliation::assertPhysicalIdentity('C:/safe/uploads/link','C:/safe/uploads/link',false,0120777),'lstat link refused');
$check(Phase7cReconciliation::observerFiles('check',Phase7cReconciliation::LATEST,[],['new'=>'hash'],static function()use(&$calls){++$calls;})===true,'known anchor runs mandatory policy');
$check($calls===2,'mandatory policy call count');
$check(Phase7cReconciliation::observerFiles('snapshot-check','untrusted',[],[],fn()=>null)===false,'generic snapshot never claims pinned validation');
$deny(fn()=>Phase7cReconciliation::observerFiles('snapshot-check','untrusted',[],['new'=>'hash'],fn()=>null),'generic mode remains strict');
$deny(fn()=>Phase7cReconciliation::observerFiles('unknown',Phase7cReconciliation::LATEST,[],[],fn()=>null),'unknown mode refused');
foreach([$real.'/',str_replace('\\','/',$real).'/',strtolower($real)] as $variant)$check(Phase7cReconciliation::canonicalDirectory($variant,$real)===$real,'native equivalent root');
foreach([$real.'/./',dirname($real),$real.'/child','//server/share',"php://filter",$real."\0"] as $variant)$deny(fn()=>Phase7cReconciliation::canonicalDirectory($variant,$real),'unauthorized path refused');
foreach(['C:/safe/../outside','C:/safe/./uploads','//server/share','php://filter'] as $path)$deny(fn()=>Phase7cReconciliation::assertPhysicalIdentity($path,$path,false,0040755),'unsafe physical spelling refused');
$temp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oc_phase7c_verifier_'.bin2hex(random_bytes(8));
if(!mkdir($temp,0700))throw new RuntimeException('Owned test directory unavailable');
$asset=$temp.DIRECTORY_SEPARATOR.'fixture.json';$link=$temp.DIRECTORY_SEPARATOR.'link';
try{
    file_put_contents($asset,'{"tables":[],"files":[]}');
    $check(Phase7cReconciliation::canonicalDirectory(str_replace('\\','/',$temp).'/',$temp)===realpath($temp),'actual temporary root');
    $deny(fn()=>Phase7cReconciliation::readAnchorFile($asset,'regression'),'actual forged evidence file');
    $deny(fn()=>Phase7cReconciliation::readAnchorFile($asset,'unknown'),'actual unknown evidence kind');
    $deny(fn()=>Phase7cReconciliation::readAnchorFile($temp.DIRECTORY_SEPARATOR.'missing','regression'),'actual missing evidence file');
    $check(Phase7cReconciliation::assertPhysicalIdentity($asset,realpath($asset),false,(int)lstat($asset)['mode'])===realpath($asset),'actual file resolution');
    if(@symlink($asset,$link)){
        $deny(fn()=>Phase7cReconciliation::readAnchorFile($link,'regression'),'actual symlink evidence refused');
    }else echo "NOTE: native symlink creation unavailable; link/junction policy tested with explicit metadata.\n";
}finally{if(is_link($link))unlink($link);unlink($asset);rmdir($temp);}
foreach([['check','/private/password',str_repeat('0',64)],['unknown-mode','/private/otp','secret']] as $args){
    $pipes=[];$p=proc_open(array_merge([PHP_BINARY,'-n',__DIR__.'/support/Phase7cLiveReadOnly.php'],$args),[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($p))throw new RuntimeException('Read-only child unavailable');fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);$data=json_decode($stdout,true);
    $check($exit===2 && $data===['verification'=>'FAIL','stage'=>'observer_arguments','code'=>'VERIFICATION_FAILED'] && $stderr==='','real observer rejects unsafe input before database access without disclosure');
}
if(($argv[1]??'')==='--private-evidence'){
    $r=Phase7cReconciliation::load();$check(true,'actual pinned evidence files loaded');
    [$hashes,$paths]=Phase7cReconciliation::scan($real);$read=static fn($key)=>isset($paths[$key])?file_get_contents($paths[$key]):false;
    $r->assertFiles($r->originalFiles(),$hashes,$read);$check(true,'actual frozen files pass');
    $deny(fn()=>Phase7cReconciliation::observerFiles('check',Phase7cReconciliation::REGRESSION,$r->originalFiles(),$r->originalFiles(),fn()=>$r->assertFiles($r->originalFiles(),$r->originalFiles(),$read)),'actual restored old map cannot bypass frozen evidence');
    $r->verifyFiles(str_replace('\\','/',$real).'/', $r->originalFiles());$check(true,'actual configured-style spelling integration');
}elseif(isset($argv[1]))throw new RuntimeException('Unknown test mode');
echo "$checks database-free verifier integration checks passed.\n";

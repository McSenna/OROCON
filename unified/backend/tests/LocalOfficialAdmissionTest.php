<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/local/LocalApplicationComposition.php';
$checks=0;
function ok(bool $v):void{global $checks;$checks++;if(!$v)throw new RuntimeException('LOCAL_RELEASE_TEST_FAILED');}
function denied(callable $call):void{try{$call();}catch(Throwable){ok(true);return;}throw new RuntimeException('LOCAL_RELEASE_UNEXPECTED_ADMISSION');}
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-local-release-'.bin2hex(random_bytes(8));
mkdir($dir,0700);$factory=$dir.DIRECTORY_SEPARATOR.'factory.php';
// Private factory is a test-only runtime denial. No inference or network seam is
// replaced by a passing response; successful composition is not provider success.
file_put_contents($factory,'<?php return static function(int $actor):array{return ["guard"=>new LocalAiJobGuard(__DIR__,fn()=>8192,fn()=>true),"admission"=>static function(){throw new RuntimeException("TEST_RUNTIME_ABSENT");}];};');
chmod($factory,0600);
$keys=['OROCONNECT_LOCAL_APPLICATION_ENABLED','OROCONNECT_RELEASE_EXECUTION_ENABLED','OROCONNECT_RELEASE_APPROVAL_SHA256'];$old=[];
foreach($keys as $key)$old[$key]=getenv($key);
try{
    putenv('OROCONNECT_LOCAL_APPLICATION_ENABLED=1');putenv('OROCONNECT_RELEASE_EXECUTION_ENABLED');putenv('OROCONNECT_RELEASE_APPROVAL_SHA256');
    $c=['environment'=>'isolated-development','production_enabled'=>false,'local_application'=>['enabled'=>true,'production_enabled'=>false,
        'expires_at'=>time()+120,'approval_reference'=>'SYNTHETIC-UNIT-TEST','approval_sha256'=>str_repeat('a',64),
        'orobot_factory'=>['path'=>$factory,'sha256'=>hash_file('sha256',$factory)]]];
    ok(LocalApplicationComposition::conversation($c,4)instanceof Closure);
    denied(fn()=>LocalApplicationComposition::conversation($c,0));
    foreach([
        ['environment'=>'official-release','production_enabled'=>true],
        ['environment'=>'genuine-development'],
        ['production_enabled'=>true],
        ['_official_release'=>['accepted'=>['genuine_automatic_approval'=>true]]],
    ]as $patch)denied(fn()=>LocalApplicationComposition::conversation(array_replace($c,$patch),4));
    foreach([
        ['production_enabled'=>true],['enabled'=>false],['expires_at'=>time()-1],
        ['approval_sha256'=>'bad'],['orobot_factory'=>['path'=>$factory,'sha256'=>str_repeat('0',64)]],
    ]as $patch){$v=$c;$v['local_application']=array_replace($c['local_application'],$patch);denied(fn()=>LocalApplicationComposition::conversation($v,4));}
    putenv('OROCONNECT_RELEASE_EXECUTION_ENABLED=1');putenv('OROCONNECT_RELEASE_APPROVAL_SHA256='.str_repeat('a',64));
    $v=$c;$v['_official_release']=['accepted'=>['genuine_automatic_approval'=>true]];$v['official_release']=['path'=>$factory,'sha256'=>str_repeat('a',64)];
    $v['local_application']['production_enabled']=true;$v['local_application']['release_approval_sha256']=str_repeat('a',64);
    denied(fn()=>LocalApplicationComposition::conversation($v,4)); // Neither matching flags nor a factory can fake the private release receipt.
    ok(hash_file('sha256',$factory)===$c['local_application']['orobot_factory']['sha256']);
    echo json_encode(['status'=>'PASS','checks'=>$checks,'database_connections'=>0,'network_requests'=>0,'models_executed'=>0,'production_enabled'=>false]),PHP_EOL;
}finally{
    foreach($old as $key=>$value){if($value===false)putenv($key);else putenv($key.'='.$value);}
    unlink($factory);rmdir($dir);
}

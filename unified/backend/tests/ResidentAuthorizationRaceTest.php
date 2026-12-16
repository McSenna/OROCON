<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalDatabase.php';
require_once __DIR__.'/support/EnrichmentFixtures.php';
require_once __DIR__.'/../services/ResidentUpdateService.php';
require_once __DIR__.'/../helpers/credential_version.php';
$pdo=oc05FunctionalDatabase();$users=[];$residents=[];$bases=[];$jobs=[];$checks=0;$failures=[];
// SELECT-only observer of controlled lock edges on the same isolated server.
$observer=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',getenv('OROCONNECT_SNAPSHOT_DB_USER')?:'root',(string)(getenv('OROCONNECT_SNAPSHOT_DB_PASS')?:''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if(!CredentialVersion::enabled($observer))throw new RuntimeException('Lock observer target refused.');
$check=static function(bool $ok,string $label)use(&$checks,&$failures):void{$checks++;if(!$ok)$failures[]=$label;};
$directory=static function()use(&$bases):string{$base=sys_get_temp_dir().'/oc_res_race_'.bin2hex(random_bytes(10));mkdir($base,0700);$bases[]=$base;return $base;};
$start=static function(array $request)use(&$jobs):array{$file=$request['base'].'/request.json';file_put_contents($file,json_encode($request,JSON_THROW_ON_ERROR));$p=proc_open([PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','zend.exception_ignore_args=1',__DIR__.'/support/ResidentAuthorizationProcess.php',$file],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p))throw new RuntimeException('Cannot launch isolated resident worker.');fclose($pipes[0]);$job=[$p,$pipes];$jobs[]=$job;return $job;};
$finish=static function(array $job):array{[$p,$pipes]=$job;$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);if($exit===2||str_contains($out.$err,'Database unavailable; testing stopped.'))throw new RuntimeException('Database unavailable; testing stopped.');$r=json_decode($out,true);if($exit!==0||!is_array($r))throw new RuntimeException('Resident worker failed; diagnostics suppressed.');return $r;};
$edge=static function(int $waiting,int $blocking)use($observer):bool{$s=$observer->prepare('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX a ON a.trx_id=w.requesting_trx_id JOIN information_schema.INNODB_TRX b ON b.trx_id=w.blocking_trx_id WHERE a.trx_mysql_thread_id=? AND b.trx_mysql_thread_id=?');$s->execute([$waiting,$blocking]);return (int)$s->fetchColumn()>0;};
$wait=static function(callable $condition):void{$until=microtime(true)+12;do{clearstatcache();if($condition())return;if(microtime(true)>$until)throw new RuntimeException('Controlled resident race barrier unavailable.');usleep(20000);}while(true);};
$make=static function()use($pdo,&$users,&$residents):array{$admin=oc06User($pdo,'admin');$users[]=$admin;$pdo->exec("INSERT INTO residents(first_name,last_name,address,record_source,masterlist_status,verification_status) VALUES('Synthetic','Race','Synthetic address','admin_entry','active','verified')");$resident=(int)$pdo->lastInsertId();$residents[]=$resident;$row=$pdo->query('SELECT * FROM residents WHERE id='.$resident)->fetch(PDO::FETCH_ASSOC);return [$admin,$resident,$row];};
try{
    foreach(['suspend','demote','version']as$revocation){foreach(['profile','status']as$workflow){
        [$admin,$resident,$before]=$make();$base=$directory();$pdo->beginTransaction();
        $sql=match($revocation){'suspend'=>"UPDATE users SET verification_status='suspended' WHERE id=?",'demote'=>"UPDATE users SET role='resident' WHERE id=?",default=>'UPDATE users SET auth_version=auth_version+1 WHERE id=?'};
        $pdo->prepare($sql)->execute([$admin]);$parent=(int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
        $job=$start(['base'=>$base,'admin'=>$admin,'resident'=>$resident,'token'=>ResidentUpdateService::token($before),'workflow'=>$workflow]);
        $wait(static fn()=>is_file($base.'/actor_read') || (is_file($base.'/thread') && $edge((int)file_get_contents($base.'/thread'),$parent)));
        // Old code has already read stale role; locking code is waiting for
        // this revocation commit. No timing guess chooses the test outcome.
        $pdo->commit();file_put_contents($base.'/release','ready');$r=$finish($job);array_pop($jobs);
        $after=$pdo->query('SELECT * FROM residents WHERE id='.$resident)->fetch(PDO::FETCH_ASSOC);
        $check($r['status']===403,$revocation.' winning boundary denies '.$workflow.' update');
        $check($after===$before,'denied '.$workflow.' update leaves every resident field unchanged');
        $check((int)$pdo->query('SELECT COUNT(*) FROM resident_field_history WHERE resident_id='.$resident)->fetchColumn()===0,'denied update creates no field history');
        $check((int)$pdo->query('SELECT COUNT(*) FROM admin_action_audit_logs WHERE actor_user_id='.$admin)->fetchColumn()===0,'denied update creates no success audit');
    }}
    // Reverse ordering: an already locked authorization serializes before a
    // concurrent revocation. A third connection holds the resident row only.
    [$admin,$resident,$before]=$make();$base=$directory();$revokeBase=$directory();$pdo->beginTransaction();$pdo->query('SELECT id FROM residents WHERE id='.$resident.' FOR UPDATE');
    $job=$start(['base'=>$base,'admin'=>$admin,'resident'=>$resident,'token'=>ResidentUpdateService::token($before)]);
    $wait(static fn()=>is_file($base.'/actor_read'));file_put_contents($base.'/release','ready');
    $revoker=$start(['base'=>$revokeBase,'admin'=>$admin,'action'=>'revoke']);
    $wait(static fn()=>is_file($revokeBase.'/revoked') || (is_file($revokeBase.'/thread') && is_file($base.'/thread') && $edge((int)file_get_contents($revokeBase.'/thread'),(int)file_get_contents($base.'/thread'))));
    $check(!is_file($revokeBase.'/revoked'),'authorization lock prevents revocation committing during the resident write');
    $pdo->commit();$r=$finish($job);$v=$finish($revoker);array_pop($jobs);array_pop($jobs);
    $check($r['status']===200 && $v['status']===200,'authorization and later revocation serialize without a deadlock');
    $check($pdo->query('SELECT role FROM users WHERE id='.$admin)->fetchColumn()==='resident','later revocation becomes authoritative');
}finally{
    if($pdo->inTransaction())$pdo->rollBack();foreach($bases as$base)file_put_contents($base.'/release','ready');foreach($jobs as$job)$finish($job);
    foreach($residents as$id){$pdo->prepare('DELETE FROM resident_field_history WHERE resident_id=?')->execute([$id]);$pdo->prepare('DELETE FROM residents WHERE id=?')->execute([$id]);}
    foreach($users as$id){$pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=?')->execute([$id]);$pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);}
    foreach($bases as$base){foreach(glob($base.'/*')?:[]as$file)unlink($file);rmdir($base);}
}
foreach($failures as$label)fwrite(STDERR,'FAIL: '.$label.PHP_EOL);
echo "$checks resident authorization race checks, ",count($failures)," failures.\n";exit($failures?1:0);

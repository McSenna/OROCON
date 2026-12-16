<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalDatabase.php';
require_once __DIR__.'/support/EnrichmentFixtures.php';
require_once __DIR__.'/../services/PasswordChangeService.php';
$pdo=oc05FunctionalDatabase();$users=[];$checks=0;$jobs=[];
$base=sys_get_temp_dir().'/oc_pw_'.bin2hex(random_bytes(10));mkdir($base,0700);
$check=static function(bool $ok,string $name) use (&$checks): void {if (!$ok) throw new RuntimeException('FAIL: '.$name);$checks++;};
$seed=static function(string $role='resident') use ($pdo,&$users): array {$id=oc06User($pdo,$role);$users[]=$id;$current=bin2hex(random_bytes(20));$pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($current,PASSWORD_DEFAULT),$id]);return [$id,$current];};
$hash=static function(int $id) use ($pdo): string {$q=$pdo->prepare('SELECT password FROM users WHERE id=?');$q->execute([$id]);return $q->fetchColumn();};
$version=static function(int $id) use ($pdo): string {$q=$pdo->prepare('SELECT auth_version FROM users WHERE id=?');$q->execute([$id]);return (string)$q->fetchColumn();};
$proofs=static fn(): int=>is_file($base.'/proofs')?count(file($base.'/proofs')):0;
$open=static function(array $request) use ($base): array {
    $request['base']=$base;$path=$base.'/request_'.bin2hex(random_bytes(8)).'.json';file_put_contents($path,json_encode($request,JSON_THROW_ON_ERROR));
    $p=proc_open([PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','zend.exception_ignore_args=1',__DIR__.'/support/PasswordChangeProcess.php',$path],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($p)) throw new RuntimeException('Cannot launch guarded password process.');fclose($pipes[0]);return [$p,$pipes];
};
$finish=static function(array $job): array {
    [$p,$pipes]=$job;$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);
    if ($exit===2 || str_contains($out.$err,'[2002]') || str_contains($out.$err,'Database unavailable; testing stopped.')) throw new RuntimeException('Database unavailable; testing stopped.');
    $result=json_decode($out,true);if ($exit!==0 || !is_array($result) || str_contains($out.$err,'Synthetic sensitive failure.')) throw new RuntimeException('Password child failed; diagnostics suppressed.');return $result;
};
$wait=static function() use ($base): void {$deadline=microtime(true)+10;do{clearstatcache(true,$base.'/entered');if (is_file($base.'/entered')) return;if(microtime(true)>$deadline)throw new RuntimeException('Password barrier unavailable.');usleep(10000);}while(true);};
try {
    [$id,$current]=$seed();$next=bin2hex(random_bytes(20));$before=$proofs();
    file_put_contents($base.'/hold','hold');$jobs[]=$open(['user'=>$id,'current'=>'wrong-synthetic','next'=>$next,'barrier'=>true]);$wait();
    for ($i=1;$i<LoginThrottleService::MAX_FAILURES+2;$i++) $jobs[]=$open(['user'=>$id,'current'=>'wrong-synthetic','next'=>$next]);
    unlink($base.'/hold');$statuses=[];while($jobs)$statuses[]=$finish(array_shift($jobs))['status'];sort($statuses);
    $check($statuses===array_merge(array_fill(0,5,401),[429,429]) && $proofs()-$before===5,'seven concurrent guesses perform exactly five verifications');
    $r=$finish($open(['user'=>$id,'current'=>$current,'next'=>$next]));$check($r['status']===429 && password_verify($current,$hash($id)),'correct proof cannot bypass exhausted concurrent bucket');

    [$id,$current]=$seed();@unlink($base.'/entered');file_put_contents($base.'/hold','hold');
    $first=bin2hex(random_bytes(20));$second=bin2hex(random_bytes(20));
    $jobs[]=$open(['user'=>$id,'current'=>$current,'next'=>$first,'barrier'=>true]);$wait();$jobs[]=$open(['user'=>$id,'current'=>$current,'next'=>$second]);unlink($base.'/hold');
    $a=$finish(array_shift($jobs));$b=$finish(array_shift($jobs));
    $check($a['ok'] && !$b['ok'] && $b['status']===401,'concurrent replacement rejects stale current password');
    $check(password_verify($first,$hash($id)) && !password_verify($second,$hash($id)),'newer credential cannot be silently overwritten');
    $check($version($id)==='1','concurrent stale proof cannot lose or duplicate version increments');

    // Both valid replacements serialize, including a second request already
    // holding the replacement credential while the first request is pending.
    [$id,$current]=$seed();@unlink($base.'/entered');file_put_contents($base.'/hold','hold');
    $first=bin2hex(random_bytes(20));$second=bin2hex(random_bytes(20));
    $jobs[]=$open(['user'=>$id,'current'=>$current,'next'=>$first,'barrier'=>true]);$wait();
    $jobs[]=$open(['user'=>$id,'current'=>$first,'next'=>$second]);unlink($base.'/hold');
    $a=$finish(array_shift($jobs));$b=$finish(array_shift($jobs));
    $check($a['ok'] && $b['ok'] && $version($id)==='2' && password_verify($second,$hash($id)),'two serialized valid changes preserve both increments');

    foreach (['update_false','update_throw','reset','reserve','count','retire','commit_before','commit_lost'] as $fault) {
        [$id,$current]=$seed($fault==='retire'?'admin':'resident');$beforeHash=$hash($id);$before=$proofs();
        $r=$finish($open(['user'=>$id,'current'=>$current,'next'=>$next,'fault'=>$fault]));
        $check(!$r['ok'] && $r['status']===503,'database fault never reports success');
        $check($fault==='commit_lost'?password_verify($next,$hash($id)):$hash($id)===$beforeHash,'actual database state matches known failure or ambiguous committed outcome');
        $check($version($id)===($fault==='commit_lost'?'1':'0'),'hash and version share the fault outcome');
        if (in_array($fault,['commit_before','commit_lost'],true)) $check($r['unconfirmed']??false,'commit uncertainty is explicit, without false unchanged guarantee');
        if (in_array($fault,['reserve','count'],true)) $check($proofs()===$before,'storage failure before proof fails closed');
    }
    echo "$checks password change concurrency/failure checks passed.\n";
} finally {
    if (is_file($base.'/hold')) unlink($base.'/hold');foreach($jobs as $job)$finish($job);
    foreach ($users as $id) {$pdo->prepare("DELETE FROM rate_limit_events WHERE scope='password_change' AND subject_key=?")->execute([(string)$id]);$pdo->prepare('DELETE FROM admin_login_otps WHERE user_id=?')->execute([$id]);$pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);}
    foreach(glob($base.'/*')as$file)unlink($file);rmdir($base);
}

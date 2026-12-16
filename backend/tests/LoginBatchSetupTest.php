<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalCgiClient.php';
require_once __DIR__.'/support/EnrichmentFixtures.php';
require_once __DIR__.'/../services/LoginThrottleService.php';
$pdo=oc05FunctionalDatabase();$client=new FunctionalCgiClient();$id=oc06User($pdo);$password=bin2hex(random_bytes(20));$held=false;$job=null;$failed=false;
$email=$pdo->query('SELECT email FROM users WHERE id='.(int)$id)->fetchColumn();
$pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);
$name=LoginThrottleService::lockName('oroconnect_func_test',$email);
$lock=static function() use($pdo,$name,&$held): void {$s=$pdo->prepare('SELECT GET_LOCK(?,0)');$s->execute([$name]);if((int)$s->fetchColumn()!==1)throw new RuntimeException('Synthetic lock unavailable.');$held=true;};
$release=static function() use($pdo,$name,&$held): void {$s=$pdo->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$name]);$held=false;};
try {
    // Former setup order: the timed lock wait runs during other batch setup.
    $lock();$job=$client->open('login','POST',['email'=>$email,'password'=>$password],'',null,false,'login_lock_probe');
    $until=microtime(true)+10;do {clearstatcache(true,$client->sessionDir.'/login_lock_entered');if(is_file($client->sessionDir.'/login_lock_entered'))break;if(microtime(true)>$until)throw new RuntimeException('Lock probe unavailable.');usleep(10000);}while(true);
    usleep(5500000);$release();$r=$client->finish($job);$job=null;
    if($r['status']!==503 || is_file($client->sessionDir.'/login_verify_calls.txt'))throw new RuntimeException('FAIL: delayed held-lock setup did not reproduce pre-verification timeout.');
    echo "PASS: delayed held-lock batch setup reproduces a real 503 before verification.\n";
    // Finish possibly slow setup before taking the timed authentication mutex.
    $proof=$client->mutationProof();usleep(5500000);$lock();
    $job=$client->open('login','POST',['email'=>$email,'password'=>$password],'',null,false,'login_capture',preparedProof:$proof);
    $release();$r=$client->finish($job);$job=null;
    if($r['status']!==200 || !$r['json']['success'])throw new RuntimeException('FAIL: prepared proof did not survive delayed setup.');
    echo "2 login batch timing checks passed.\n";
} catch(Throwable $e) {fwrite(STDERR,str_starts_with($e->getMessage(),'FAIL:')?$e->getMessage()."\n":"Login batch setup test failed; diagnostics suppressed.\n");$failed=true;}
finally {
    if($held)$release();if($job!==null)$client->finish($job);
    $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='auth_login' AND subject_key=?")->execute([$email]);$pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    foreach(['login_verify_calls.txt','login_lock_entered']as$file)if(is_file($client->sessionDir.'/'.$file))unlink($client->sessionDir.'/'.$file);$client->cleanup();
}
exit($failed?1:0);

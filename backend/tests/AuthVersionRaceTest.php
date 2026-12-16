<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalCgiClient.php';
require_once __DIR__.'/support/EnrichmentFixtures.php';
require_once __DIR__.'/../services/PasswordChangeService.php';
$pdo=oc05FunctionalDatabase();$client=new FunctionalCgiClient();$users=[];$job=null;$checks=0;$failed=false;
$check=static function(bool $ok,string $label) use(&$checks): void {if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;};
try {
    foreach(['resident','admin']as$role){
        $id=oc06User($pdo,$role);$users[]=$id;$password=bin2hex(random_bytes(20));$next=bin2hex(random_bytes(20));
        $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);
        $email=$pdo->query('SELECT email FROM users WHERE id='.(int)$id)->fetchColumn();
        $proof=$client->mutationProof();file_put_contents($client->sessionDir.'/proof_hold','hold');
        $job=$client->open('login','POST',['email'=>$email,'password'=>$password],'',null,false,'login_delay',preparedProof:$proof);
        $until=microtime(true)+10;
        do{clearstatcache(true,$client->sessionDir.'/proof_entered');if(is_file($client->sessionDir.'/proof_entered'))break;if(microtime(true)>$until)throw new RuntimeException('Proof barrier unavailable.');usleep(10000);}while(true);
        $change=PasswordChangeService::change($pdo,$id,$password,$next);
        $check($change['ok'],'replacement commits while login holds old credential snapshot');
        unlink($client->sessionDir.'/proof_hold');$r=$client->finish($job);$job=null;
        $check($r['status']===401 && !$r['json']['success'],'delayed old-password proof cannot complete resident or admin login');
        $check($client->call('me','GET',[],$proof['session'])['status']===401,'delayed proof cannot restore authenticated session authority');
        $check(!is_file($client->sessionDir.'/admin_otp_capture.json'),'delayed administrator proof does not enter inert delivery');
        $s=$pdo->prepare('SELECT COUNT(*) FROM admin_login_otps WHERE user_id=?');$s->execute([$id]);
        $check((int)$s->fetchColumn()===0,'delayed proof creates no fresh OTP challenge');
        foreach(['proof_entered','login_verify_calls.txt']as$file)if(is_file($client->sessionDir.'/'.$file))unlink($client->sessionDir.'/'.$file);
    }
    echo "$checks separate-process delayed credential-proof checks passed.\n";
} catch(Throwable $e){fwrite(STDERR,str_starts_with($e->getMessage(),'FAIL:')?$e->getMessage()."\n":"Credential-proof race test failed; diagnostics suppressed.\n");$failed=true;}
finally{
    if(is_file($client->sessionDir.'/proof_hold'))unlink($client->sessionDir.'/proof_hold');if($job!==null)$client->finish($job);
    foreach($users as$id){$email=$pdo->query('SELECT email FROM users WHERE id='.(int)$id)->fetchColumn();$pdo->prepare("DELETE FROM rate_limit_events WHERE (scope='password_change' AND subject_key=?) OR (scope IN ('auth_login','admin_otp_issue') AND subject_key=?)")->execute([(string)$id,$email]);$pdo->prepare('DELETE FROM admin_login_otps WHERE user_id=?')->execute([$id]);$pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);}
    foreach(['proof_entered','login_verify_calls.txt','admin_otp_capture.json']as$file)if(is_file($client->sessionDir.'/'.$file))unlink($client->sessionDir.'/'.$file);$client->cleanup();
}
exit($failed?1:0);

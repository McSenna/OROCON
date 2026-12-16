<?php
/** Guarded behavioral login tests: real CGI/controller/native password checks, synthetic users only. */
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/../services/LoginThrottleService.php';
$pdo=oc05FunctionalDatabase(); $client=new FunctionalCgiClient(); $accounts=[]; $subjects=[]; $checks=0; $children=[]; $held=null;
$check=static function(bool $ok,string $label) use(&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); ++$checks; echo 'PASS: ' . $label . PHP_EOL; };
$make=static function(string $role='resident',string $status='verified',?string $email=null) use($pdo,&$accounts,&$subjects): int {
    $id=oc06User($pdo,$role,$status); $password=bin2hex(random_bytes(24));
    $email??=$pdo->query('SELECT email FROM users WHERE id=' . $id)->fetchColumn();
    $accounts[$id]=['email'=>$email,'password'=>$password]; $subjects[]=$email;
    $pdo->prepare('UPDATE users SET email=:email,password=:hash WHERE id=:id')->execute(['email'=>$email,'hash'=>password_hash($password,PASSWORD_DEFAULT),'id'=>$id]);
    return $id;
};
$clearProbe=static function() use($client): void { foreach(['login_verify_calls.txt','login_fault_reached.txt','admin_otp_capture.json'] as $name) { $file=$client->sessionDir . '/' . $name; if(is_file($file))unlink($file); } };
$calls=static function() use($client): int { $file=$client->sessionDir . '/login_verify_calls.txt'; return is_file($file)?count(file($file,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES)):0; };
$call=static function(string $email,string $password,string $mode='login_capture',array $identity=[]) use($pdo,$client): array {
    $pdo->query('SELECT 1');
    return $client->finish($client->open('login','POST',['email'=>$email,'password'=>$password],'',null,false,$mode,$identity));
};
$events=static function(string $email) use($pdo): int {
    $s=$pdo->prepare("SELECT COUNT(*) FROM rate_limit_events WHERE scope='auth_login' AND subject_key=:email AND created_at>=DATE_SUB(NOW(),INTERVAL 900 SECOND)"); $s->execute(['email'=>$email]); return (int)$s->fetchColumn();
};
$seed=static function(string $email,int $n=5,bool $expired=false) use($pdo): void {
    $sql="INSERT INTO rate_limit_events(scope,subject_key,created_at) VALUES ('auth_login',:email," . ($expired?'DATE_SUB(NOW(),INTERVAL 1000 SECOND)':'NOW()') . ')';
    $s=$pdo->prepare($sql); for($i=0;$i<$n;$i++)$s->execute(['email'=>$email]);
};
$me=static fn(string $sid): array=>$client->call('me','GET',[],$sid);
$hold=static function(string $email) use($pdo,&$held): void {
    $held=LoginThrottleService::lockName('oroconnect_func_test',$email); $s=$pdo->prepare('SELECT GET_LOCK(:name,0)'); $s->execute(['name'=>$held]);
    if((int)$s->fetchColumn()!==1)throw new RuntimeException('Could not establish isolated contention barrier.');
};
$release=static function() use($pdo,&$held): void { if($held!==null) { $s=$pdo->prepare('SELECT RELEASE_LOCK(:name)');$s->execute(['name'=>$held]);$held=null; } };
$batch=static function(string $email,string $password,int $n=6) use($pdo,$client,$hold,$release,&$children): array {
    // Bootstrap CSRF before starting any child's five-second GET_LOCK wait.
    $proofs=[];for($i=0;$i<$n;$i++)$proofs[]=$client->mutationProof();
    $hold($email); $children=[];
    for($i=0;$i<$n;$i++)$children[]=$client->open('login','POST',['email'=>$email,'password'=>$password],'',null,false,'login_capture',preparedProof:$proofs[$i]);
    usleep(300000); $release(); $out=[];
    foreach($children as $child)$out[]=$client->finish($child);
    $children=[];return $out;
};
try {
    $id=$make();$a=$accounts[$id];$clearProbe();$r=$call($a['email'],$a['password']);
    $check($r['status']===200 && $r['json']['success'] && $calls()===1,'valid resident login performs one native verification and succeeds before lockout');
    $check($events($a['email'])===0 && $r['session']!=='' && $me($r['session'])['json']['data']['user']['id']===$id,'successful login clears reservations and establishes a server-authenticated resident session');
    $check($client->call('complaints','GET',[],$r['session'])['status']===403,'resident session cannot authorize administrator-only actions');
    $check(str_contains($r['headers'],'no-store'),'login responses are not cacheable');
    $clearProbe();$r=$call($a['email'],'incorrect synthetic credential');
    $check($r['status']===200 && !$r['json']['success'] && $calls()===1 && $events($a['email'])===1,'incorrect password retains one committed failure and the compatible generic error');
    $seed($a['email'],4);$clearProbe();$r=$call($a['email'],$a['password']);
    $check($r['status']===429 && !$r['json']['success'] && $calls()===0,'correct password cannot bypass exhaustion and native password verification is skipped');
    $check($events($a['email'])===6 && $me($r['session'])['status']===401,'blocked request remains recorded without creating authenticated authority');

    $id=$make();$a=$accounts[$id];$clearProbe();
    for($i=1;$i<=5;$i++){ $r=$call($a['email'],'incorrect synthetic credential');$check($r['status']===200 && !$r['json']['success'] && $events($a['email'])===$i,'existing allowance admits and durably counts a failed check'); }
    $check($calls()===5,'exactly five password verifications occur before exhaustion');
    $clearProbe();$r=$call($a['email'],'incorrect synthetic credential');
    $check($r['status']===429 && $calls()===0 && $events($a['email'])===6,'sixth incorrect attempt is rejected before password verification');

    $id=$make();$a=$accounts[$id];$clearProbe();$out=$batch($a['email'],'incorrect synthetic credential');
    $codes=array_count_values(array_column($out,'status'));
    $check(($codes[200]??0)===5 && ($codes[429]??0)===1 && $calls()===5,'parallel incorrect attempts cannot exceed five actual verifications');
    $check($events($a['email'])===6 && !array_filter($out,static fn($r)=>$r['json']['success']),'parallel failures and denied reservations are persisted without authentication');
    $clearProbe();$out=$batch($a['email'],$a['password']);
    $check(count(array_filter($out,static fn($r)=>$r['status']===429 && !$r['json']['success']))===6 && $calls()===0,'parallel correct-password guesses during lockout are all blocked before verification');

    $id=$make();$a=$accounts[$id];$clearProbe();$out=$batch($a['email'],$a['password']);
    $check(count(array_filter($out,static fn($r)=>$r['status']===200 && $r['json']['success']))===6 && $calls()===6 && $events($a['email'])===0,'parallel allowed successful logins serialize and preserve the existing success-reset policy');
    $sessions=array_column($out,'session');
    $check(count(array_unique($sessions))===6 && $me($sessions[0])['json']['data']['user']['id']===$id,'parallel legitimate logins receive separate valid sessions');

    $id=$make();$a=$accounts[$id];$clearProbe();
    for($i=0;$i<5;$i++)$call($i%2?'  ' . strtoupper($a['email']) . '  ':$a['email'],'incorrect synthetic credential');
    $clearProbe();$r=$call(strtoupper($a['email']),$a['password']);
    $check($r['status']===429 && $calls()===0 && $events($a['email'])===6,'case and outer whitespace cannot split the account throttle bucket');
    $alias="\u{00f3}" . substr($a['email'],1);$clearProbe();$r=$call($alias,$a['password']);
    $check(!$r['json']['success'] && $calls()===0 && $me($r['session'])['status']===401,'non-ASCII database collation aliases cannot bypass the normalized mutex');
    $quoted='"quoted' . bin2hex(random_bytes(6)) . '"@example.invalid';$id=$make('resident','verified',$quoted);$a=$accounts[$id];
    $clearProbe();$r=$call(substr_replace($a['email'],"\x01",4,0),$a['password']);
    $check(!$r['json']['success'] && $calls()===0,'quoted control-byte identifiers are rejected before lookup or verification');
    $r=$call($a['email'],$a['password']);$check($r['status']===200 && $r['json']['success'],'valid printable quoted email remains compatible');

    $unknown='login-unknown-' . bin2hex(random_bytes(10)) . '@example.invalid';$subjects[]=$unknown;$id=$make();$a=$accounts[$id];
    $clearProbe();$known=$call($a['email'],'incorrect synthetic credential');$unknownResult=$call($unknown,'incorrect synthetic credential');
    $check($known['status']===$unknownResult['status'] && $known['json']===$unknownResult['json'] && $calls()===2,'known-invalid and unknown accounts share the response and both execute a native verifier');
    $seed($unknown,4);$clearProbe();$r=$call(strtoupper($unknown),'incorrect synthetic credential');
    $check($r['status']===429 && $calls()===0 && $events($unknown)===6,'unknown account restrictions are normalized and enforced before dummy verification');

    $admin=$make('admin');$a=$accounts[$admin];$clearProbe();$r=$call($a['email'],$a['password']);
    $check($r['status']===200 && $r['json']['data']['pending_2fa'] && $calls()===1 && $events($a['email'])===0,'administrator password success enters the existing challenge-bound second factor');
    $check($me($r['session'])['status']===401 && $client->call('complaints','GET',[],$r['session'])['status']===401,'password alone grants no administrator authority');
    $capture=json_decode(file_get_contents($client->sessionDir . '/admin_otp_capture.json'),true,512,JSON_THROW_ON_ERROR);unlink($client->sessionDir . '/admin_otp_capture.json');
    $verified=$client->call('admin/auth/verify-otp','POST',['otp'=>$capture['code']],$r['session']);unset($capture);
    $check($verified['status']===200 && $client->call('complaints','GET',[],$verified['session'])['status']===200,'administrator session still requires successful OTP consumption');
    $seed($a['email']);$clearProbe();$r=$call($a['email'],$a['password']);
    $check($r['status']===429 && $calls()===0 && !is_file($client->sessionDir . '/admin_otp_capture.json'),'administrator password is blocked before verification or OTP issuance during lockout');

    $id=$make();$a=$accounts[$id];$seed($a['email'],5,true);$clearProbe();$r=$call($a['email'],$a['password']);
    $check($r['status']===200 && $r['json']['success'] && $calls()===1 && $events($a['email'])===0,'expired rolling-window failures no longer block valid authentication');
    $id=$make();$a=$accounts[$id];$seed($a['email'],4);$clearProbe();$r=$call($a['email'],$a['password']);
    $check($r['status']===200 && $r['json']['success'] && $events($a['email'])===0,'allowed successful password verification clears preceding failures atomically');

    foreach(['login_count_failure','login_write_failure','login_reset_failure','login_lock_failure','login_release_failure','login_commit_failure'] as $mode){
        $id=$make();$a=$accounts[$id];$clearProbe();$r=$call($a['email'],$a['password'],$mode);
        $marker=$client->sessionDir . '/login_fault_reached.txt';
        $check($r['status']===503 && !$r['json']['success'] && is_file($marker) && file_get_contents($marker)===$mode,'injected storage or lock failure is reached and fails closed');
        $expected=in_array($mode,['login_reset_failure','login_release_failure'],true)?1:0;
        $check($calls()===$expected && $me($r['session'])['status']===401,'storage failures grant no session and skip password work until storage permits it');
        $expectedEvents=$mode==='login_reset_failure'?1:0;
        $check($events($a['email'])===$expectedEvents,'failed reservation commits roll back and unresolved authenticated outcomes remain conservative');
        $s=$pdo->prepare('SELECT IS_FREE_LOCK(:name)');$s->execute(['name'=>LoginThrottleService::lockName('oroconnect_func_test',$a['email'])]);
        $check((int)$s->fetchColumn()===1,'request teardown releases the scoped mutex even after release failure');
        $clearProbe();$r=$call($a['email'],$a['password']);
        $check($r['status']===200 && $r['json']['success'] && $events($a['email'])===0,'authentication recovers after transient storage failure');
    }

    $id=$make();$a=$accounts[$id];$clearProbe();
    $call($a['email'],'incorrect synthetic credential','login_capture',['REMOTE_ADDR'=>'phase3d-client-a','HTTP_X_FORWARDED_FOR'=>'198.51.100.11']);
    for($i=0;$i<4;$i++)$call($a['email'],'incorrect synthetic credential','login_capture',['REMOTE_ADDR'=>'phase3d-client-b','HTTP_FORWARDED'=>'for=203.0.113.20','HTTP_X_REAL_IP'=>'203.0.113.30']);
    $clearProbe();$r=$call($a['email'],$a['password'],'login_capture',['REMOTE_ADDR'=>'phase3d-client-c','HTTP_X_FORWARDED_FOR'=>'198.51.100.99']);
    $check($r['status']===429 && $calls()===0 && $events($a['email'])===6,'changing direct client identity or spoofed forwarding headers cannot evade an account restriction');
    $other=$make();$b=$accounts[$other];$r=$call($b['email'],$b['password'],'login_capture',['REMOTE_ADDR'=>'phase3d-client-c']);
    $check($r['status']===200 && $r['json']['success'],'different accounts on one client remain independent without inventing an IP quota');

    $id=$make();$a=$accounts[$id];$other=$make();$b=$accounts[$other];$clearProbe();$hold($a['email']);
    $children=[$client->open('login','POST',['email'=>$a['email'],'password'=>$a['password']],'',null,false,'login_capture')];
    $r=$call($b['email'],$b['password']);
    $check($r['status']===200 && $r['json']['success'] && $held!==null,'one held account mutex does not block another account login');
    $first=$client->finish($children[0]);$children=[];
    $check($first['status']===503 && !$first['json']['success'] && $calls()===1,'real mutex timeout fails closed before performing the blocked account password check');
    $release();$r=$call($a['email'],$a['password']);
    $check($r['status']===200 && $r['json']['success'],'contended account recovers once its own mutex is released');

    foreach(['pending','rejected','suspended'] as $status){
        $id=$make('resident',$status);$a=$accounts[$id];$clearProbe();$r=$call($a['email'],$a['password']);
        $check($r['status']===403 && ($r['json']['data']['status_only']??false) && $events($a['email'])===0,'restricted resident credentials retain status-only access and existing recovery behavior');
        $check($client->call('registration/status','GET',[],$r['session'])['status']===200 && $me($r['session'])['status']===401,'applicant status capability grants no normal resident or administrator authority');
    }
    $id=$make('admin','suspended');$a=$accounts[$id];$seed($a['email'],2);$clearProbe();$r=$call($a['email'],$a['password']);
    $check($r['status']===403 && !($r['json']['data']['status_only']??false) && $events($a['email'])===2,'correct suspended administrator password preserves preceding failures and grants no session');
} finally {
    if($held!==null)$release();
    foreach($children as $child){try{$client->finish($child);}catch(Throwable $ignored){}}
    foreach($subjects as $email)$pdo->prepare("DELETE FROM rate_limit_events WHERE scope IN ('auth_login','admin_otp_issue') AND subject_key=:email")->execute(['email'=>strtolower($email)]);
    foreach($accounts as $id=>$a){
        $pdo->prepare('DELETE FROM admin_login_otps WHERE user_id=:id')->execute(['id'=>$id]);
        $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=:actor OR target_user_id=:target')->execute(['actor'=>$id,'target'=>$id]);
        $pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$id]);
    }
    $clearProbe();$client->cleanup();
}
echo "$checks login throttle behavioral checks passed.\n";

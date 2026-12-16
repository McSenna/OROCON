<?php
/** Real controller/CGI tests. Only synthetic records, protected sessions and mocked delivery. */
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/../services/AdminLoginOtpService.php';
$pdo=oc05FunctionalDatabase(); $client=new FunctionalCgiClient(); $accounts=[]; $checks=0;
$check=static function(bool $ok,string $label) use(&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks; echo 'PASS: ' . $label . PHP_EOL;
};
$newAdmin=static function() use($pdo,&$accounts): int {
    $id=oc06User($pdo,'admin'); $password=bin2hex(random_bytes(24));
    $accounts[$id]=['password'=>$password,'email'=>$pdo->query('SELECT email FROM users WHERE id=' . $id)->fetchColumn()];
    $pdo->prepare('UPDATE users SET password=:hash WHERE id=:id')->execute(['hash'=>password_hash($password,PASSWORD_DEFAULT),'id'=>$id]);
    return $id;
};
$seed=static function(int $admin) use($pdo): array {
    $code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
    $pdo->prepare('UPDATE admin_login_otps SET used_at=NOW() WHERE user_id=:user AND used_at IS NULL')->execute(['user'=>$admin]);
    $s=$pdo->prepare('INSERT INTO admin_login_otps(user_id,otp_hash,expires_at) VALUES (:user,:hash,DATE_ADD(NOW(),INTERVAL 5 MINUTE))');
    $args=['user'=>$admin,'hash'=>password_hash($code,PASSWORD_DEFAULT)]; $s->execute($args); $id=(int)$pdo->lastInsertId();
    if ($id===$admin) { $pdo->prepare('UPDATE admin_login_otps SET used_at=NOW() WHERE id=:id')->execute(['id'=>$id]); $s->execute($args); $id=(int)$pdo->lastInsertId(); }
    return [$id,$code];
};
$cookie=static fn(int $admin,int $id): string=>$client->session(['pending_admin_2fa'=>['admin_id'=>$admin,'otp_id'=>$id,'created_at'=>time()]]);
$state=static function(int $id) use($pdo): array {
    return $pdo->query('SELECT user_id,attempts,used_at FROM admin_login_otps WHERE id=' . $id)->fetch(PDO::FETCH_ASSOC);
};
$binding=static function(string $sid) use($client): ?array {
    $file=$client->sessionDir . '/sess_' . $sid;
    if (!is_file($file)) return null;
    $raw=file_get_contents($file); $prefix='pending_admin_2fa|';
    if (!str_starts_with($raw,$prefix)) return null;
    return unserialize(substr($raw,strlen($prefix)),['allowed_classes'=>false]);
};
$capture=static function() use($client): string {
    $file=$client->sessionDir . '/admin_otp_capture.json';
    if (!is_file($file)) throw new RuntimeException('Expected synthetic delivery capture is missing.');
    $data=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR); unlink($file);
    if (!is_string($data['code']??null) || !preg_match('/^\d{6}$/D',$data['code'])) throw new RuntimeException('Invalid synthetic delivery capture.');
    return $data['code'];
};
$login=static function(int $id) use($client,&$accounts,$binding,$capture): array {
    $r=$client->adminOtp('login',$accounts[$id]);
    if ($r['status']!==200 || !($r['json']['data']['pending_2fa']??false)) throw new RuntimeException('Synthetic password-authenticated issuance failed.');
    return [$r['session'],$binding($r['session']),$capture(),$r];
};
$me=static fn(string $sid): array=>$client->call('me','GET',[],$sid);
$verify=static fn(string $sid,string $code,array $extra=[]): array=>$client->call('admin/auth/verify-otp','POST',array_merge($extra,['otp'=>$code]),$sid);
try {
    $admin=$newAdmin(); [$id,$code]=$seed($admin); $sid=$cookie($admin,$id); $wrong=$code==='000000'?'000001':'000000';
    $check($id!==$admin,'fixture deliberately separates administrator and challenge identifiers');
    $check($me($sid)['status']===401 && $client->call('complaints','GET',[],$sid)['status']===401,'pending session has no user or administrator authority');
    $r=$verify($sid,$wrong);
    $check($r['status']===422 && (int)$state($id)['attempts']===1 && $state($id)['used_at']===null,'wrong code increments only the exact bound challenge');
    $check($verify($sid,'1234567')['status']===422 && (int)$state($id)['attempts']===1,'malformed code is rejected without consuming a guess');
    $replay=$cookie($admin,$id); $r=$verify($sid,$code); $authenticated=$r['session'];
    $check($r['status']===200 && $r['json']['success'] && $state($id)['used_at']!==null,'correct code consumes the exact bound challenge');
    $check($authenticated!=='' && $authenticated!==$sid && $me($authenticated)['json']['data']['user']['id']===$admin,'administrator session rotates and authenticates only after consumption');
    $check($client->call('complaints','GET',[],$authenticated)['status']===200,'final session authorizes a real administrator-only endpoint');
    $check($verify($replay,$code)['status']===422 && $me($replay)['status']===401,'consumed code cannot be replayed through another pending session');
    $check(!isset($r['json']['data']['user']['otp_hash']) && !isset($r['json']['data']['user']['otp_id'])
        && $binding($authenticated)===null && str_contains($r['headers'],'no-store'),'response and authenticated session omit challenge secrets and disable caching');
    $legacy=$client->session(['pending_admin_2fa'=>['admin_id'=>$admin,'created_at'=>time()]]);
    $check($verify($legacy,$code)['status']===401,'legacy unbound pending session must authenticate again');
    $check($client->call('admin/auth/verify-otp','POST',['otp'=>$code,'otp_id'=>$id,'admin_id'=>$admin])['status']===401,'client-supplied challenge identifiers cannot replace password authentication');

    $admin=$newAdmin(); [$id,$code]=$seed($admin); $sid=$cookie($admin,$id); $wrong=$code==='000000'?'000001':'000000';
    for ($i=1;$i<=5;$i++) {
        $r=$verify($sid,$wrong);
        $check($r['status']===422 && (int)$state($id)['attempts']===$i,'failed attempt is durably counted on its challenge');
    }
    $check($state($id)['used_at']!==null && $binding($sid)===null && $verify($sid,$code)['status']===401,'fifth failure retires challenge and clears pending authentication');
    [$id,$code]=$seed($admin); $pdo->prepare('UPDATE admin_login_otps SET attempts=5 WHERE id=:id')->execute(['id'=>$id]); $sid=$cookie($admin,$id);
    $check($verify($sid,$code)['status']===429 && $state($id)['used_at']!==null,'pre-exhausted challenge cannot authenticate with its correct code');
    [$id,$code]=$seed($admin); $pdo->prepare('UPDATE admin_login_otps SET expires_at=DATE_SUB(NOW(),INTERVAL 1 SECOND) WHERE id=:id')->execute(['id'=>$id]); $sid=$cookie($admin,$id);
    $check($verify($sid,$code)['status']===410 && $state($id)['used_at']!==null && $me($sid)['status']===401,'expired challenge is retired by its own identifier without granting authority');

    $admin=$newAdmin();
    $bad=$client->adminOtp('login',['email'=>$accounts[$admin]['email'],'password'=>'incorrect synthetic credential']);
    $check(!$bad['json']['success'] && $binding($bad['session'])===null && (int)$pdo->query('SELECT COUNT(*) FROM admin_login_otps WHERE user_id=' . $admin)->fetchColumn()===0,'incorrect password never issues a challenge or pending authority');
    [$a,$pa,$ca]=$login($admin); [$b,$pb,$cb]=$login($admin);
    $check($pa['admin_id']===$admin && $pa['otp_id']!==$pb['otp_id'] && $state($pa['otp_id'])['used_at']!==null,'two password-authenticated pending sessions bind distinct challenges and newer login supersedes older');
    $check($verify($a,$cb,['otp_id'=>$pb['otp_id'],'admin_id'=>$admin])['status']===422 && $me($a)['status']===401,'older pending login cannot substitute the newer challenge');
    $check($client->adminOtp('admin/auth/resend-otp',[],$cookie($admin,$pa['otp_id']))['status']===422 && $state($pb['otp_id'])['used_at']===null,'superseded pending session cannot resend or invalidate the live challenge');
    $check($verify($b,$cb)['status']===200,'newest pending login remains usable after substitution attempts');

    $adminA=$newAdmin(); $adminB=$newAdmin(); [$idA,$codeA]=$seed($adminA); [$idB,$codeB]=$seed($adminB);
    $forged=$cookie($adminA,$idB);
    $check($verify($forged,$codeB)['status']===422 && (int)$state($idB)['attempts']===0 && $state($idB)['used_at']===null,'even mismatched server-side owner/challenge context cannot use another administrator challenge');
    $check($verify($cookie($adminB,$idB),$codeB)['status']===200,'foreign substitution leaves the rightful challenge available');

    $admin=$newAdmin(); [$sid,$pending,$code]=$login($admin); $oldClone=$cookie($admin,$pending['otp_id']);
    $cool=$client->adminOtp('admin/auth/resend-otp',[],$sid);
    $check($cool['status']===429 && $state($pending['otp_id'])['used_at']===null,'existing sixty-second resend cooldown preserves the live challenge');
    $pdo->prepare('UPDATE admin_login_otps SET created_at=DATE_SUB(NOW(),INTERVAL 61 SECOND) WHERE id=:id')->execute(['id'=>$pending['otp_id']]);
    $resend=$client->adminOtp('admin/auth/resend-otp',[],$sid); $newCode=$capture(); $newPending=$binding($sid);
    $check($resend['status']===200 && $newPending['otp_id']!==$pending['otp_id'] && $state($pending['otp_id'])['used_at']!==null,'resend atomically replaces the bound challenge and retires its predecessor');
    $check($verify($oldClone,$code)['status']===422 && $verify($sid,$newCode)['status']===200,'resent challenge works while the earlier challenge cannot authenticate');

    $admin=$newAdmin(); [$id,$code]=$seed($admin); $one=$cookie($admin,$id); $two=$cookie($admin,$id);
    $pdo->beginTransaction(); $pdo->query('SELECT id FROM users WHERE id=' . $admin . ' FOR UPDATE');
    $first=$client->open('admin/auth/verify-otp','POST',['otp'=>$code],$one);
    $second=$client->open('admin/auth/verify-otp','POST',['otp'=>$code],$two);
    usleep(300000); $pdo->commit();
    $a=$client->finish($first); $b=$client->finish($second); $codes=[$a['status'],$b['status']]; sort($codes);
    $check($codes===[200,422] && $state($id)['used_at']!==null,'independent concurrent verification requests produce exactly one committed success');
    $winner=$a['status']===200?$a:$b; $loser=$a['status']===200?$two:$one;
    $check($me($winner['session'])['status']===200 && $me($loser)['status']===401,'only the concurrent winner receives authenticated authority');

    $admin=$newAdmin(); [$sid,$pending]=$login($admin); $one=$cookie($admin,$pending['otp_id']); $two=$cookie($admin,$pending['otp_id']);
    $pdo->prepare('UPDATE admin_login_otps SET created_at=DATE_SUB(NOW(),INTERVAL 61 SECOND) WHERE id=:id')->execute(['id'=>$pending['otp_id']]);
    $pdo->beginTransaction(); $pdo->query('SELECT id FROM users WHERE id=' . $admin . ' FOR UPDATE');
    $first=$client->open('admin/auth/resend-otp','POST',[],$one,null,false,'capture');
    $second=$client->open('admin/auth/resend-otp','POST',[],$two,null,false,'capture');
    usleep(300000); $pdo->commit();
    $a=$client->finish($first); $b=$client->finish($second); $codes=[$a['status'],$b['status']]; sort($codes); $newCode=$capture();
    $check($codes===[200,422] && (int)$pdo->query('SELECT COUNT(*) FROM admin_login_otps WHERE user_id=' . $admin . ' AND used_at IS NULL')->fetchColumn()===1,'concurrent resends of one bound challenge issue exactly one replacement');
    $check($verify($a['status']===200?$one:$two,$newCode)['status']===200,'only the successful resend session binds the usable replacement');

    $admin=$newAdmin(); $replacement=null;
    $failed=AdminLoginOtpService::issue($pdo,$admin,null,
        static function(string $to,#[SensitiveParameter] string $code) use($login,$admin,&$replacement): bool {
            $replacement=$login($admin); return false;
        },null,'0');
    $check(!$failed['ok'] && $failed['status']===503 && $state($replacement[1]['otp_id'])['used_at']===null,'an earlier delivery failure cannot retire a newer interleaved login challenge');
    $check($verify($replacement[0],$replacement[2])['status']===200,'newer password-authenticated login survives another delivery failure');

    foreach (['consume_failure','commit_failure','attempt_failure'] as $mode) {
        $admin=$newAdmin(); [$id,$code]=$seed($admin); $sid=$cookie($admin,$id); $submitted=$mode==='attempt_failure'?($code==='000000'?'000001':'000000'):$code;
        $failed=$client->adminOtp('admin/auth/verify-otp',['otp'=>$submitted],$sid,$mode);
        $check($failed['status']===503 && $state($id)['used_at']===null && (int)$state($id)['attempts']===0,'database failure rolls back consumption or attempts');
        $check($me($sid)['status']===401 && $binding($sid)['otp_id']===$id,'database failure never grants authority and retains retry context');
        $check($verify($sid,$code)['status']===200,'rolled-back challenge can authenticate after persistence recovers');
    }
    $admin=$newAdmin(); [$sid,$pending,$code]=$login($admin);
    $pdo->prepare('UPDATE admin_login_otps SET created_at=DATE_SUB(NOW(),INTERVAL 61 SECOND) WHERE id=:id')->execute(['id'=>$pending['otp_id']]);
    $failed=$client->adminOtp('admin/auth/resend-otp',[],$sid,'issue_failure');
    $check($failed['status']===503 && $state($pending['otp_id'])['used_at']===null && $binding($sid)['otp_id']===$pending['otp_id'],'failed resend insertion rolls back predecessor retirement and retains binding');
    $check($verify($sid,$code)['status']===200,'predecessor remains valid after rolled-back resend');
    $admin=$newAdmin(); $failed=$client->adminOtp('login',$accounts[$admin],'','delivery_failure');
    $check($failed['status']===503 && $binding($failed['session'])===null && (int)$pdo->query('SELECT COUNT(*) FROM admin_login_otps WHERE user_id=' . $admin . ' AND used_at IS NULL')->fetchColumn()===0,'mocked delivery failure retires only its issued challenge and grants no pending authority');

    $admin=$newAdmin(); [$id,$code]=$seed($admin); $sid=$cookie($admin,$id);
    $pdo->prepare("UPDATE users SET verification_status='suspended' WHERE id=:id")->execute(['id'=>$admin]);
    $check($verify($sid,$code)['status']===403 && $state($id)['used_at']===null && $me($sid)['status']===401,'administrator suspension between password and code is revalidated before consumption');
    $pdo->prepare("UPDATE users SET verification_status='verified' WHERE id=:id")->execute(['id'=>$admin]);

    $admin=$newAdmin(); [$sid,$pending]=$login($admin);
    for ($i=0;$i<5;$i++) {
        $pdo->prepare('UPDATE admin_login_otps SET created_at=DATE_SUB(NOW(),INTERVAL 61 SECOND) WHERE id=:id')->execute(['id'=>$pending['otp_id']]);
        $r=$client->adminOtp('admin/auth/resend-otp',[],$sid); $capture(); $pending=$binding($sid);
        $check($r['status']===200,'existing resend allowance accepts an eligible request');
    }
    $pdo->prepare('UPDATE admin_login_otps SET created_at=DATE_SUB(NOW(),INTERVAL 61 SECOND) WHERE id=:id')->execute(['id'=>$pending['otp_id']]);
    $check($client->adminOtp('admin/auth/resend-otp',[],$sid)['status']===429 && $state($pending['otp_id'])['used_at']===null,'sixth resend is blocked without destroying the current challenge');
    $admin=$newAdmin();
    for ($i=0;$i<5;$i++) $login($admin);
    $check($client->adminOtp('login',$accounts[$admin])['status']===429,'existing five-per-window issuance limit remains enforced');
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    foreach ($accounts as $admin=>$account) {
        $pdo->prepare('DELETE FROM admin_login_otps WHERE user_id=:id')->execute(['id'=>$admin]);
        $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=:actor OR target_user_id=:target')->execute(['actor'=>$admin,'target'=>$admin]);
        $pdo->prepare("DELETE FROM rate_limit_events WHERE subject_key=:email OR (scope='admin_otp_resend' AND subject_key=:id)")->execute(['email'=>strtolower($account['email']),'id'=>(string)$admin]);
        $pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$admin]);
    }
    $captureFile=$client->sessionDir . '/admin_otp_capture.json'; if (is_file($captureFile)) unlink($captureFile);
    $client->cleanup();
}
echo "$checks administrator OTP behavioral checks passed.\n";

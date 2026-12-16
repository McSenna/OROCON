<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalCgiClient.php';
require_once __DIR__.'/support/EnrichmentFixtures.php';
require_once __DIR__.'/../services/PasswordChangeService.php';
require_once __DIR__.'/../services/AdminLoginOtpService.php';
$pdo=oc05FunctionalDatabase();$client=new FunctionalCgiClient();$users=[];$checks=0;$failed=false;
$check=static function(bool $ok,string $label) use (&$checks): void {if (!$ok) throw new RuntimeException('FAIL: '.$label);$checks++;};
$make=static function(string $role='resident',string $status='verified') use($pdo,&$users): array {
    $id=oc06User($pdo,$role,$status);$users[]=$id;$password=bin2hex(random_bytes(20));
    $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);
    $email=$pdo->query('SELECT email FROM users WHERE id='.(int)$id)->fetchColumn();return [$id,$email,$password];
};
$version=static function(int $id) use($pdo): string {$s=$pdo->prepare('SELECT auth_version FROM users WHERE id=?');$s->execute([$id]);return (string)$s->fetchColumn();};
$login=static fn(string $email,string $password): array=>$client->call('login','POST',['email'=>$email,'password'=>$password]);
try {
    [$id,$email,$password]=$make();
    $legacy=$client->session(['user_id'=>$id],false);
    $check($client->call('me','GET',[],$legacy)['status']===401,'legacy unversioned authority must be denied');
    $a=$login($email,$password);$b=$login($email,$password);
    $check($a['status']===200 && $b['status']===200 && $client->call('me','GET',[],$a['session'])['status']===200,'resident proof creates restorable current-version authority');
    $check(!str_contains(json_encode($a['json']),'auth_version'),'public login excludes internal credential version');
    foreach ([-1,true,[],1.5,'00','-1','1e0','18446744073709551616',null] as $bad) {
        $sid=$client->session(['user_id'=>$id,'auth_version'=>$bad],false);
        $check($client->call('me','GET',[],$sid)['status']===401,'malformed session version fails closed');
    }
    $next=bin2hex(random_bytes(20));
    $changed=$client->call('profile/change-password','POST',['current_password'=>$password,'new_password'=>$next],$a['session']);
    $check($changed['status']===200 && $changed['json']['success'] && $version($id)==='1','password replacement increments credential version');
    $check($changed['json']['data']['other_sessions_revoked']===true,'success reports enforced other-session revocation');
    $check($client->call('me','GET',[],$a['session'])['status']===401 && $client->call('me','GET',[],$b['session'])['status']===401,'both caller and second device lose authority');
    $stale=$client->session(['user_id'=>$id,'auth_version'=>'0'],false);
    $denied=$client->call('profile/change-password','POST',['current_password'=>$next,'new_password'=>bin2hex(random_bytes(20))],$stale);
    $check($denied['status']===401 && $version($id)==='1','valid CSRF never authorizes stale state-changing request');
    $fresh=$login($email,$next);$check($fresh['status']===200 && $client->call('me','GET',[],$fresh['session'])['status']===200,'fresh new-password login restores current authority');
    $client->call('logout','POST',[],$fresh['session']);$check($client->call('me','GET',[],$fresh['session'])['status']===401,'logout still invalidates versioned caller');
    [$restricted,$restrictedEmail,$restrictedPassword]=$make('resident','pending');
    $r=$login($restrictedEmail,$restrictedPassword);
    $check($r['status']===403 && $client->call('registration/status','GET',[],$r['session'])['status']===200,'restricted proof creates only versioned status capability');
    $pdo->prepare('UPDATE users SET auth_version=auth_version+1 WHERE id=?')->execute([$restricted]);
    $check($client->call('registration/status','GET',[],$r['session'])['status']===401,'restricted capability is rejected after version changes');
    $raw=$client->session(['registration_status_user_id'=>$restricted,'registration_status_issued_at'=>time()],false);
    $check($client->call('registration/status','GET',[],$raw)['status']===401,'legacy restricted capability cannot adopt live version');
    [$admin,$adminEmail,$adminPassword]=$make('admin');
    $pending=$client->adminOtp('login',['email'=>$adminEmail,'password'=>$adminPassword],'','login_capture');
    $check($pending['status']===200 && $pending['json']['data']['pending_2fa'] && $client->call('me','GET',[],$pending['session'])['status']===401,'admin password creates only pending versioned proof');
    $capture=json_decode(file_get_contents($client->sessionDir.'/admin_otp_capture.json'),true,16,JSON_THROW_ON_ERROR);unlink($client->sessionDir.'/admin_otp_capture.json');
    $complete=$client->adminOtp('admin/auth/verify-otp',['otp'=>$capture['code']],$pending['session']);unset($capture);
    $check($complete['status']===200 && $client->call('me','GET',[],$complete['session'])['status']===200,'admin OTP completion creates current-version final authority');
    $check(!str_contains(json_encode($complete['json']),'auth_version'),'public admin response excludes version');
    $code='';$issued=AdminLoginOtpService::issue($pdo,$admin,null,static function(string $to,#[SensitiveParameter] string $value) use(&$code): bool {$code=$value;return true;},null,'0');
    $otpCookie=$client->session(['pending_admin_2fa'=>$issued['pending']],false);
    $result=PasswordChangeService::change($pdo,$admin,$adminPassword,$next);
    $check($result['ok'] && $version($admin)==='1','administrator password change increments atomically');
    $otp=$client->adminOtp('admin/auth/verify-otp',['otp'=>$code],$otpCookie);
    $check(!$otp['json']['success'] && $client->call('me','GET',[],$complete['session'])['status']===401,'stale pending and final admin authority are rejected');
    $calls=0;$delivery=static function() use(&$calls): bool {$calls++;return true;};
    $late=AdminLoginOtpService::issue($pdo,$admin,null,$delivery,null,'0');
    $check(!$late['ok'] && $calls===0,'old proved version cannot issue a new challenge');
    $missing=AdminLoginOtpService::issue($pdo,$admin,null,$delivery);
    $check(!$missing['ok'] && $calls===0,'missing proof version cannot silently adopt latest');
    $resend=AdminLoginOtpService::issue($pdo,$admin,$issued['pending'],$delivery,static fn(): bool=>true);
    $check(!$resend['ok'] && $calls===0,'stale pending resend cannot deliver');
    // A valid challenge ID alone cannot rescue an unversioned pending login.
    $freshPending=$client->adminOtp('login',['email'=>$adminEmail,'password'=>$next],'','login_capture');
    $capture=json_decode(file_get_contents($client->sessionDir.'/admin_otp_capture.json'),true,16,JSON_THROW_ON_ERROR);unlink($client->sessionDir.'/admin_otp_capture.json');
    $latest=$pdo->query('SELECT id FROM admin_login_otps WHERE user_id='.(int)$admin.' ORDER BY id DESC LIMIT 1')->fetchColumn();
    $legacyPending=$client->session(['pending_admin_2fa'=>['admin_id'=>$admin,'otp_id'=>(int)$latest,'created_at'=>time()]],false);
    $legacyOtp=$client->adminOtp('admin/auth/verify-otp',['otp'=>$capture['code']],$legacyPending);
    $check($legacyOtp['status']===401 && !$legacyOtp['json']['success'],'legacy pending challenge cannot adopt current version');
    $state=$pdo->query('SELECT used_at,attempts FROM admin_login_otps WHERE id='.(int)$latest)->fetch(PDO::FETCH_ASSOC);
    $check($state['used_at']===null && (int)$state['attempts']===0,'denied legacy pending proof cannot mutate the current challenge');
    $completed=$client->adminOtp('admin/auth/verify-otp',['otp'=>$capture['code']],$freshPending['session']);unset($capture);
    $check($completed['status']===200 && $client->call('me','GET',[],$completed['session'])['status']===200,'new-password administrator proof authenticates at replacement version');
    // Exhaustion must refuse rather than wrap an unsigned credential version.
    [$max,$maxEmail,$maxPassword]=$make();$pdo->prepare('UPDATE users SET auth_version=18446744073709551615 WHERE id=?')->execute([$max]);
    $maxLogin=$login($maxEmail,$maxPassword);
    $check($maxLogin['status']===200 && $client->call('me','GET',[],$maxLogin['session'])['status']===200,'unsigned BIGINT maximum remains exact during session restoration');
    $overflow=false;try {PasswordChangeService::change($pdo,$max,$maxPassword,$next);} catch(Throwable $e) {$overflow=true;}
    $check($overflow && $version($max)==='18446744073709551615','credential version exhaustion cannot wrap');
    echo "$checks credential-version HTTP/service security checks passed.\n";
} catch(Throwable $e) {
    if (str_starts_with($e->getMessage(),'FAIL:')) fwrite(STDERR,$e->getMessage()."\n");
    else fwrite(STDERR,"Credential-version test failed; raw diagnostics suppressed.\n");
    $failed=true;
} finally {
    foreach($users as $id){
        $email=$pdo->query('SELECT email FROM users WHERE id='.(int)$id)->fetchColumn();
        $pdo->prepare("DELETE FROM rate_limit_events WHERE (scope='password_change' AND subject_key=?) OR (scope IN ('auth_login','admin_otp_issue') AND subject_key=?)")->execute([(string)$id,$email]);
        $pdo->prepare('DELETE FROM admin_login_otps WHERE user_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=? OR target_user_id=?')->execute([$id,$id]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    }
    foreach(['admin_otp_capture.json','login_verify_calls.txt'] as $file)if(is_file($client->sessionDir.'/'.$file))unlink($client->sessionDir.'/'.$file);
    $client->cleanup();
}
exit($failed?1:0);

<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalCgiClient.php';
require_once __DIR__.'/support/EnrichmentFixtures.php';
require_once __DIR__.'/../services/AdminLoginOtpService.php';
require_once __DIR__.'/../services/LoginThrottleService.php';
$pdo=oc05FunctionalDatabase();$client=new FunctionalCgiClient();$users=[];$checks=0;
$check=static function(bool $ok,string $name) use (&$checks): void {if (!$ok) throw new RuntimeException('FAIL: '.$name);$checks++;};
$seed=static function(string $role='resident') use ($pdo,&$users): array {$id=oc06User($pdo,$role);$users[]=$id;$password=bin2hex(random_bytes(20));$pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);return [$id,$password];};
$hash=static function(int $id) use ($pdo): string {$q=$pdo->prepare('SELECT password FROM users WHERE id=?');$q->execute([$id]);return $q->fetchColumn();};
try {
    [$user,$current]=$seed();$next=bin2hex(random_bytes(20));$sid=$client->session(['user_id'=>$user]);$other=$client->session(['user_id'=>$user]);$before=$hash($user);
    $r=$client->call('profile/change-password','POST',['current_password'=>'wrong-synthetic','new_password'=>$next],$sid);
    $check($r['status']===401 && $r['json']['message']==='Current password is incorrect.','incorrect proof response preserved');
    $check($client->call('me','GET',[],$sid)['status']===200 && $hash($user)===$before,'incorrect proof does not revoke valid session or modify credential');
    $r=$client->call('profile/change-password','POST',['current_password'=>[],'new_password'=>$next],$sid);
    $check($r['status']===422 && $hash($user)===$before,'malformed proof rejects safely');
    for($i=0;$i<5;$i++) $r=$client->call('profile/change-password','POST',['current_password'=>'wrong-synthetic','new_password'=>$next],$sid);
    $r=$client->call('profile/change-password','POST',['current_password'=>$current,'new_password'=>$next],$sid);
    $check($r['status']===429 && $r['json']['data']['retry_after']===900 && str_contains($r['headers'],'Retry-After: 900'),'HTTP throttling before correct proof provides retry guidance');
    $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='password_change' AND subject_key=?")->execute([(string)$user]);
    $r=$client->call('profile/change-password','POST',['current_password'=>$current,'new_password'=>$next,'user_id'=>999999],$sid);
    $check($r['status']===200 && $r['json']['success'] && $r['json']['data']['reauthenticate'] && $r['json']['data']['current_session_revoked'],'confirmed change invalidates caller and ignores submitted identity');
    $check($client->call('me','GET',[],$sid)['status']===401 && password_verify($next,$hash($user)),'old current cookie cannot authorize after success');
    $check($client->call('me','GET',[],$other)['status']===401 && $r['json']['data']['other_sessions_revoked']===true,'synthetic version enforcement revokes other-device authority');
    $r=$client->call('profile/change-password','POST',['current_password'=>$next,'new_password'=>bin2hex(random_bytes(20))]);
    $check($r['status']===401,'expired anonymous session cannot change password with valid CSRF bootstrap');

    // Actual authenticated mutation without the proof header must stop at router.
    $entry=dirname(__DIR__).'/func_test.php';$body=json_encode(['current_password'=>$next,'new_password'=>bin2hex(random_bytes(20))],JSON_THROW_ON_ERROR);
    $env=array_merge(getenv(),['REDIRECT_STATUS'=>'200','REQUEST_METHOD'=>'POST','SCRIPT_FILENAME'=>$entry,'SCRIPT_NAME'=>'/oroconnect/backend/func_test.php','PATH_INFO'=>'/profile/change-password','REQUEST_URI'=>'/oroconnect/backend/func_test.php/profile/change-password','CONTENT_TYPE'=>'application/json','CONTENT_LENGTH'=>(string)strlen($body),'HTTP_COOKIE'=>'oroconnect_func_session='.$other,'OROCONNECT_ENV'=>'testing']);unset($env['HTTP_X_CSRF_TOKEN']);
    $p=proc_open([dirname(PHP_BINARY).'/php-cgi.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','zend.exception_ignore_args=1','-d','session.save_path='.$client->sessionDir,'-f',$entry],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    if(!is_resource($p))throw new RuntimeException('Cannot launch proof denial test.');fwrite($pipes[0],$body);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);
    $check($exit===0 && str_contains($out,'403 Forbidden') && str_contains($out,'CSRF_INVALID') && password_verify($next,$hash($user)),'CSRF denial blocks authenticated mutation');
    $check(!str_contains($out.$err,$next) && !str_contains($out.$err,$hash($user)),'failure output excludes submitted credentials and stored hash');

    [$admin,$password]=$seed('admin');$adminSid=$client->session(['user_id'=>$admin]);$code='';
    $challenge=AdminLoginOtpService::issue($pdo,$admin,null,static function(string $to,#[SensitiveParameter] string $value) use (&$code): bool {$code=$value;return true;},null,'0');
    $pending=$client->session(['pending_admin_2fa'=>$challenge['pending']]);
    $r=$client->call('profile/change-password','POST',['current_password'=>$password,'new_password'=>$next],$adminSid);
    $otp=$client->adminOtp('admin/auth/verify-otp',['otp'=>$code],$pending);
    $check($r['json']['success'] && !$otp['json']['success'] && $client->call('me','GET',[],$pending)['status']===401,'pre-existing pending administrator challenge cannot authenticate after password change');
    foreach (['update','commit_before','commit_lost'] as $fault) {
        [$id,$password]=$seed();$session=$client->session(['user_id'=>$id]);$before=$hash($id);
        $r=$client->passwordFault(['current_password'=>$password,'new_password'=>$next],$session,$fault);
        $check($r['status']===503 && !$r['json']['success'] && !str_contains(json_encode($r['json']),$password) && !str_contains(json_encode($r['json']),$before),'controller storage failure is safe and never reports success');
        $check($fault==='commit_lost'?password_verify($next,$hash($id)):$hash($id)===$before,'controller failure classification matches actual database state');
        $after=$client->call('me','GET',[],$session)['status'];
        $check($fault==='update'?$after===200:($after===401 && $r['json']['data']['reauthenticate']===true && $r['json']['data']['code']==='PASSWORD_CHANGE_UNCONFIRMED'),'uncertain completion clears authority while known update rejection preserves valid session');
    }
    echo "$checks password change HTTP/session checks passed.\n";
} finally {
    foreach($users as$id){$pdo->prepare("DELETE FROM rate_limit_events WHERE scope='password_change' AND subject_key=?")->execute([(string)$id]);$pdo->prepare('DELETE FROM admin_login_otps WHERE user_id=?')->execute([$id]);$pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);}
    $client->cleanup();
}

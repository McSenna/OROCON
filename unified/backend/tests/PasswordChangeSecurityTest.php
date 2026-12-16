<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalDatabase.php';
$pdo=oc05FunctionalDatabase();
if (!is_file(__DIR__.'/../services/PasswordChangeService.php')) {fwrite(STDERR,"FAIL: atomic throttled password change is unavailable.\n");exit(1);}
require_once __DIR__.'/../services/PasswordChangeService.php';
require_once __DIR__.'/support/EnrichmentFixtures.php';
$users=[];$checks=0;
$check=static function(bool $ok,string $name) use (&$checks): void {if (!$ok) throw new RuntimeException('FAIL: '.$name);$checks++;};
$seed=static function(string $role='resident') use ($pdo,&$users): array {$id=oc06User($pdo,$role);$users[]=$id;$password=bin2hex(random_bytes(20));$pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);return [$id,$password];};
$hash=static function(int $id) use ($pdo): string {$q=$pdo->prepare('SELECT password FROM users WHERE id=?');$q->execute([$id]);return $q->fetchColumn();};
$events=static function(int $id) use ($pdo): int {$q=$pdo->prepare("SELECT COUNT(*) FROM rate_limit_events WHERE scope='password_change' AND subject_key=?");$q->execute([(string)$id]);return (int)$q->fetchColumn();};
try {
    [$id,$current]=$seed();$next=bin2hex(random_bytes(20));$before=$hash($id);$calls=0;
    $verify=static function(#[SensitiveParameter] string $value,#[SensitiveParameter] string $stored) use (&$calls): bool {$calls++;return password_verify($value,$stored);};
    $r=PasswordChangeService::change($pdo,$id,'wrong-synthetic',$next,$verify);
    $check(!$r['ok'] && $r['status']===401 && $r['message']==='Current password is incorrect.','wrong proof preserves contract');
    $check($hash($id)===$before && $events($id)===1 && $calls===1,'wrong proof counted without credential change');
    $r=PasswordChangeService::change($pdo,$id,$current,'short',$verify);
    $check(!$r['ok'] && $r['status']===422 && $calls===1 && $events($id)===1,'policy rejection before expensive verification');
    $r=PasswordChangeService::change($pdo,$id,$current,$current,$verify);
    $check(!$r['ok'] && $r['status']===422 && $hash($id)===$before,'different-password rule preserved');
    $r=PasswordChangeService::change($pdo,$id,$current,$next,$verify);
    $check($r['ok'] && password_verify($next,$hash($id)) && !password_verify($current,$hash($id)),'correct proof updates approved hash');
    $check($events($id)===0 && !$pdo->inTransaction(),'successful change commits and clears own failures');
    [$id,$current]=$seed();$before=$hash($id);$calls=0;
    for ($i=0;$i<LoginThrottleService::MAX_FAILURES;$i++) PasswordChangeService::change($pdo,$id,'wrong-synthetic',$next,$verify);
    $r=PasswordChangeService::change($pdo,$id,$current,$next,$verify);
    $check(!$r['ok'] && $r['status']===429 && $calls===LoginThrottleService::MAX_FAILURES,'correct guess after exhausted threshold is not verified');
    $check($r['retry_after']===LoginThrottleService::WINDOW_SECONDS && $hash($id)===$before,'existing wait and unchanged credential enforced');
    $pdo->prepare("UPDATE rate_limit_events SET created_at=DATE_SUB(NOW(),INTERVAL 901 SECOND) WHERE scope='password_change' AND subject_key=?")->execute([(string)$id]);
    $r=PasswordChangeService::change($pdo,$id,$current,$next,$verify);
    $check($r['ok'],'existing rolling window expires');
    [$admin,$password]=$seed('admin');
    $pdo->prepare('INSERT INTO admin_login_otps(user_id,otp_hash,expires_at) VALUES (?,?,DATE_ADD(NOW(),INTERVAL 5 MINUTE))')->execute([$admin,password_hash(bin2hex(random_bytes(8)),PASSWORD_DEFAULT)]);
    $r=PasswordChangeService::change($pdo,$admin,$password,$next);
    $q=$pdo->prepare('SELECT COUNT(*) FROM admin_login_otps WHERE user_id=? AND used_at IS NULL');$q->execute([$admin]);
    $check($r['ok'] && (int)$q->fetchColumn()===0,'existing pending administrator challenges retired with credential change');
    echo "$checks password change database checks passed.\n";
} finally {
    foreach ($users as $id) {
        $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='password_change' AND subject_key=?")->execute([(string)$id]);
        $pdo->prepare('DELETE FROM admin_login_otps WHERE user_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    }
}

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/../services/RegistrationEmailOtpService.php';
$pdo=oc05FunctionalDatabase();
$config=oroconnect_func_load_config();
$pdoB=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
    $config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdoB->exec('SET SESSION innodb_lock_wait_timeout=2');
$_SERVER['REMOTE_ADDR']='oc04-resend-race-' . bin2hex(random_bytes(8));
$email='oc04-resend-race-' . bin2hex(random_bytes(8)) . '@example.invalid';
$code='';
$mailer=static function(string $to,string $value) use (&$code): bool { $code=$value; return true; };
$check=static function(bool $ok,string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
};
try {
    $pdo->beginTransaction();
    $old=RegistrationEmailOtpService::requestOtp($pdo,$email,$mailer); $oldCode=$code;
    $check($old['ok'],'initial race challenge issued');
    $pdo->prepare('UPDATE registration_email_otps SET created_at=DATE_SUB(NOW(),INTERVAL 61 SECOND) WHERE id=:id')
        ->execute(['id'=>$old['registration_challenge_id']]);
    $pdo->commit();
    $pdo->beginTransaction();
    $new=RegistrationEmailOtpService::requestOtp($pdo,$email,$mailer,$old); $newCode=$code;
    $check($new['ok'],'first resend obtains email range lock');
    $pdoB->beginTransaction(); $blocked=false;
    try { RegistrationEmailOtpService::requestOtp($pdoB,$email,$mailer,$old); }
    catch(PDOException $e) { $blocked=(int)($e->errorInfo[1]??0)===1205; }
    $pdoB->rollBack();
    $check($blocked,'parallel resend waits for issuance transaction');
    $pdo->commit();
    $pdoB->beginTransaction();
    $check(!RegistrationEmailOtpService::requestOtp($pdoB,$email,$mailer,$old)['ok'],'stale resend binding rejected after winner commits');
    $check(!RegistrationEmailOtpService::verifyOtp($pdoB,$email,$oldCode,$old)['ok'],'retired code and binding cannot verify after concurrent resend');
    $check(RegistrationEmailOtpService::verifyOtp($pdoB,$email,$newCode,$new)['ok'],'only newest challenge verifies');
    $pdoB->rollBack();
} finally {
    if ($pdoB->inTransaction()) { $pdoB->rollBack(); }
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    $pdo->prepare('DELETE FROM registration_email_otps WHERE email=:email')->execute(['email'=>$email]);
    $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='registration_email' AND subject_key=:email")->execute(['email'=>$email]);
    $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='registration_submit' AND subject_key=:ip")
        ->execute(['ip'=>RegistrationEmailOtpService::clientIpKey()]);
}

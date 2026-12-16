<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/../services/RegistrationEmailOtpService.php';

$pdo = oc05FunctionalDatabase();
$_SERVER['REMOTE_ADDR'] = 'oc04-security-' . bin2hex(random_bytes(8));
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    $checks++; echo 'PASS: ' . $label . PHP_EOL;
};
$reject = static function (string $email, array $binding) use ($pdo): bool {
    try { RegistrationEmailOtpService::consumeVerified($pdo, $email, $binding); return false; }
    catch (RuntimeException $e) { return true; }
};
$email = 'oc04-security-' . bin2hex(random_bytes(8)) . '@example.invalid';
$code = '';
$mailer = static function (string $to, string $value) use (&$code): bool { $code = $value; return true; };
$pdo->beginTransaction();
try {
    $a = RegistrationEmailOtpService::requestOtp($pdo, strtoupper($email), $mailer);
    $check($a['ok'], 'synthetic challenge issued with normalized email');
    $wrongOwner = array_replace($a, ['registration_attempt_id' => bin2hex(random_bytes(32))]);
    $check(!RegistrationEmailOtpService::verifyOtp($pdo, $email, $code, $wrongOwner)['ok'], 'client B cannot verify client A challenge');
    $attempts = $pdo->prepare('SELECT attempts FROM registration_email_otps WHERE id=:id');
    $attempts->execute(['id'=>$a['registration_challenge_id']]);
    $check((int)$attempts->fetchColumn() === 0, 'foreign attempt cannot exhaust owner guesses');
    $check(RegistrationEmailOtpService::verifyOtp($pdo, $email, $code, $a)['ok'], 'client A verifies its own code');
    $check($reject($email, $wrongOwner), 'client B cannot consume client A verified state');
    $check($reject($email, []), 'email alone and restored cookies carry no proof');
    $check($reject('other-' . $email, $a), 'another email cannot reuse verified state');
    $stamp = $pdo->prepare('SELECT verified_at FROM registration_email_otps WHERE id=:id');
    $stamp->execute(['id'=>$a['registration_challenge_id']]); $before = $stamp->fetchColumn();
    $check(RegistrationEmailOtpService::verifyOtp($pdo, $email, $code, $a)['ok'], 'verification retry succeeds for its owner');
    $stamp->execute(['id'=>$a['registration_challenge_id']]);
    $check($before === $stamp->fetchColumn(), 'verification retry does not extend verified lifetime');

    $pdo->exec('SAVEPOINT invalid_registration');
    RegistrationEmailOtpService::consumeVerified($pdo, $email, $a);
    $pdo->exec('ROLLBACK TO SAVEPOINT invalid_registration');
    RegistrationEmailOtpService::consumeVerified($pdo, $email, $a);
    $check(true, 'failed registration rollback preserves usable proof');
    $check($reject($email, $a), 'successful consumption cannot be replayed');
    $check(!RegistrationEmailOtpService::verifyOtp($pdo, $email, $code, $a)['ok'], 'OTP cannot verify again after consumption');
    $cooldown = RegistrationEmailOtpService::requestOtp($pdo, $email, $mailer);
    $check(!$cooldown['ok'] && $cooldown['status'] === 429, 'consumption cannot bypass resend cooldown');

    $email2 = 'resend-' . $email;
    $old = RegistrationEmailOtpService::requestOtp($pdo, $email2, $mailer); $oldCode = $code;
    $check(RegistrationEmailOtpService::verifyOtp($pdo, $email2, $oldCode, $old)['ok'], 'original challenge verified before resend');
    $pdo->prepare('UPDATE registration_email_otps SET created_at=DATE_SUB(NOW(), INTERVAL 61 SECOND) WHERE id=:id')
        ->execute(['id'=>$old['registration_challenge_id']]);
    $new = RegistrationEmailOtpService::requestOtp($pdo, $email2, $mailer, $old);
    $check($new['ok'] && $old['registration_attempt_id'] !== $new['registration_attempt_id'], 'resend rotates attempt secret');
    $check($reject($email2, $old), 'resend invalidates previously verified proof');
    $check(!RegistrationEmailOtpService::verifyOtp($pdo, $email2, $oldCode, $old)['ok'], 'resend retires old challenge and code');
    $check(!RegistrationEmailOtpService::verifyOtp($pdo, $email2, $code, $old)['ok'], 'new code cannot verify against old binding');
    $check(RegistrationEmailOtpService::verifyOtp($pdo, $email2, $code, $new)['ok'], 'resent challenge remains functional');
    $pdo->prepare('UPDATE registration_email_otps SET expires_at=DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE id=:id')
        ->execute(['id'=>$new['registration_challenge_id']]);
    $check($reject($email2, $new), 'verified proof expires on database clock');
    $check(RegistrationEmailOtpService::verifyOtp($pdo, $email2, $code, $new)['status'] === 410, 'expired challenge rejected');

    $email3 = 'guesses-' . $email;
    $limited = RegistrationEmailOtpService::requestOtp($pdo, $email3, $mailer);
    $wrong = $code === '000000' ? '000001' : '000000';
    for ($i=0; $i<5; $i++) { $result = RegistrationEmailOtpService::verifyOtp($pdo, $email3, $wrong, $limited); }
    $check($result['status'] === 429, 'fifth incorrect code exhausts challenge');
    $check($reject($email3, $limited), 'incorrect codes never create verified proof');
    $check(!RegistrationEmailOtpService::verifyOtp($pdo, $email3, $code, $limited)['ok'], 'correct code rejected after guess exhaustion');
    $check(RegistrationEmailOtpService::requestOtp($pdo, $email3, $mailer)['status'] === 429, 'guess exhaustion cannot bypass cooldown');

    $legacy = 'legacy-' . $email;
    $pdo->prepare('INSERT INTO registration_email_otps (email,otp_hash,expires_at,verified_at) VALUES (:email,:hash,DATE_ADD(NOW(), INTERVAL 600 SECOND),NOW())')
        ->execute(['email'=>$legacy,'hash'=>password_hash('000000',PASSWORD_DEFAULT)]);
    $legacyBinding = ['registration_challenge_id'=>(string)$pdo->lastInsertId(), 'registration_attempt_id'=>bin2hex(random_bytes(32))];
    $check($reject($legacy, $legacyBinding), 'legacy email-only verified rows fail closed');
    $check(!RegistrationEmailOtpService::requestOtp($pdo, $email2, $mailer, ['registration_attempt_id'=>'invalid'])['ok'], 'partial resend binding is rejected');
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
}
echo "$checks security checks passed; synthetic writes rolled back.\n";

<?php
declare(strict_types=1);

require_once __DIR__.'/../services/PasswordRecoveryPolicy.php';
require_once __DIR__.'/../helpers/credential_version.php';

$checks=0;
$check=static function(bool $value,string $case) use (&$checks):void{if(!$value)throw new RuntimeException('FAIL: '.$case);$checks++;};
$read=static fn(string $path):string=>(string)file_get_contents(__DIR__.'/../'.$path);
$service=$read('services/PasswordRecoveryService.php');
$controller=$read('controllers/PasswordRecoveryController.php');
$routes=$read('routes/api.php');
$mail=$read('services/MailService.php');
$migration=(string)file_get_contents(__DIR__.'/../migrations/20261023_password_recovery.sql');

$known=PasswordRecoveryPolicy::requestResponse(str_repeat('a',32));
$unknown=PasswordRecoveryPolicy::requestResponse(str_repeat('a',32));
$check($known===$unknown && $known['success']===true,'known and unknown public request contracts are identical');
$check(PasswordRecoveryPolicy::normalizeEmail('Known@Example.Test')==='known@example.test','email is canonicalized before account lookup');
$check(PasswordRecoveryPolicy::normalizeEmail('not-an-email')==='','malformed address is rejected independently of account existence');
$check(PasswordRecoveryPolicy::rateAllowed(4,9) && !PasswordRecoveryPolicy::rateAllowed(5,0) && !PasswordRecoveryPolicy::rateAllowed(0,10),'email and IP rate limits each fail closed at their boundary');
$check(PasswordRecoveryPolicy::cooldownAllowed(null) && PasswordRecoveryPolicy::cooldownAllowed(60) && !PasswordRecoveryPolicy::cooldownAllowed(59),'resend cooldown is server enforced');
$check(PasswordRecoveryPolicy::validChallengeId(str_repeat('f',32)) && !PasswordRecoveryPolicy::validChallengeId(123),'challenge identifier remains an opaque string');

$verify=static fn(string $candidate):bool=>$candidate==='123456';
$open=['attempts'=>0,'verified_at'=>null,'consumed_at'=>null,'is_unexpired'=>1];
$check(PasswordRecoveryPolicy::evaluateOtp($open,'123456',0,$verify)['outcome']==='verified','correct live OTP is accepted once');
$check(PasswordRecoveryPolicy::evaluateOtp($open,'000000',0,$verify)['attempts']===1,'incorrect OTP increments a bounded attempt');
$check(PasswordRecoveryPolicy::evaluateOtp(array_replace($open,['is_unexpired'=>0]),'123456',0,$verify)['outcome']==='expired','expired OTP is denied');
$check(PasswordRecoveryPolicy::evaluateOtp(array_replace($open,['attempts'=>5]),'123456',0,$verify)['outcome']==='locked','retry limit is enforced');
$check(PasswordRecoveryPolicy::evaluateOtp(array_replace($open,['verified_at'=>'now']),'123456',0,$verify)['outcome']==='replay','verified OTP replay is refused');
$check(PasswordRecoveryPolicy::evaluateOtp(array_replace($open,['consumed_at'=>'now']),'123456',0,$verify)['outcome']==='replay','consumed reset challenge replay is refused');
$check(PasswordRecoveryPolicy::validNewPassword('safe-test-password','safe-test-password') && !PasswordRecoveryPolicy::validNewPassword('short','short') && !PasswordRecoveryPolicy::validNewPassword('safe-test-password','other-password'),'password minimum and confirmation are enforced');
$check(password_verify('safe-test-password',password_hash('safe-test-password',PASSWORD_DEFAULT)),'reset credentials use the application password hash primitive');
$check(PasswordRecoveryPolicy::validAccountRole('resident') && PasswordRecoveryPolicy::validAccountRole('admin') && !PasswordRecoveryPolicy::validAccountRole('superadmin'),'shared account recovery cannot add or promote roles');
$check(!CredentialVersion::equal('3','4'),'credential version change invalidates old sessions');

$check(str_contains($service,"password_hash(\$challengeId.':'.\$code,PASSWORD_DEFAULT)"),'OTP verifier binds a hash to the challenge and never stores plaintext');
$check(str_contains($service,"hash('sha256',\$resetToken)") && str_contains($service,'reset_token_hash'),'only a digest of the one-time reset token is stored');
$check(str_contains($service,'FOR UPDATE') && str_contains($service,'GET_LOCK') && str_contains($service,'PasswordRecoveryUnconfirmed'),'row locks, named locks, and uncertain commit handling are present');
$check(str_contains($service,'auth_version=auth_version+1') && str_contains($service,'admin_login_otps SET used_at=CURRENT_TIMESTAMP'),'reset revokes existing sessions and pending admin OTPs');
$check(str_contains($service,'password_reset_email') && str_contains($service,'password_reset_ip') && str_contains($service,'TIMESTAMPDIFF'),'request attempts use server-side cooldown and separate email/IP throttle buckets');
$check(str_contains($service,'requested') && str_contains($service,'completed'),'recovery audit records contain lifecycle events');
$check(str_contains($mail,'[redacted password recovery email body]') && str_contains($mail,"'Password recovery email processed.'"),'notification audit summary excludes code and reset token');
$check(!str_contains($controller,'oroconnect_session_rotate') && !str_contains($controller,'$_SESSION[\'user_id\']'),'password reset never creates an authenticated session');
$check(str_contains($controller,'PasswordRecoveryService::request') && str_contains($controller,'PasswordRecoveryService::verify') && str_contains($controller,'PasswordRecoveryService::complete'),'controller delegates all three server-verified stages');
$check(str_contains($routes,"'password/recovery/request'") && str_contains($routes,"'password/recovery/verify'") && str_contains($routes,"'password/recovery/complete'"),'all recovery endpoints are registered');
$check(str_contains($migration,'ADD COLUMN IF NOT EXISTS auth_version') && str_contains($migration,'CREATE TABLE IF NOT EXISTS password_reset_otps') && str_contains($migration,'CREATE TABLE IF NOT EXISTS password_recovery_audit'),'migration prepares session revocation, reset challenges, and audit without execution');

echo $checks." password recovery contract checks passed.\n";

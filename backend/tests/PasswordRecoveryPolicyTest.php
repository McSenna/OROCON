<?php
declare(strict_types=1);

require_once __DIR__.'/../services/PasswordRecoveryPolicy.php';

$checks=0;
$check=static function(bool $condition,string $message) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: '.$message);
    $checks++;
};

$known=PasswordRecoveryPolicy::requestResponse('a'.str_repeat('b',31));
$unknown=PasswordRecoveryPolicy::requestResponse('a'.str_repeat('b',31));
$check($known===$unknown,'known and unknown emails use the identical public request result');
$check(PasswordRecoveryPolicy::normalizeEmail(' Person@Example.Test ')==='person@example.test','email normalization is stable');
$check(PasswordRecoveryPolicy::normalizeEmail(['email'=>'person@example.test'])==='','non-scalar email is rejected');
$check(PasswordRecoveryPolicy::rateAllowed(4,9),'request is allowed below both buckets');
$check(!PasswordRecoveryPolicy::rateAllowed(5,0),'email bucket refuses at its limit');
$check(!PasswordRecoveryPolicy::rateAllowed(0,10),'IP bucket refuses at its limit');
$check(PasswordRecoveryPolicy::cooldownAllowed(null) && PasswordRecoveryPolicy::cooldownAllowed(60) && !PasswordRecoveryPolicy::cooldownAllowed(59),'server resend cooldown is enforced at its boundary');

$verify=static fn(string $candidate): bool=>$candidate==='123456';
$base=['expires_at'=>2000,'attempts'=>0,'verified_at'=>null,'consumed_at'=>null];
$check(PasswordRecoveryPolicy::evaluateOtp($base,'123456',1999,$verify)['outcome']==='verified','valid unexpired OTP verifies');
$check(PasswordRecoveryPolicy::evaluateOtp($base,'123456',2000,$verify)['outcome']==='expired','OTP expires at its deadline');
$wrong=PasswordRecoveryPolicy::evaluateOtp($base,'000000',1999,$verify);
$check($wrong['outcome']==='invalid' && $wrong['attempts']===1,'wrong OTP consumes an attempt');
$check(PasswordRecoveryPolicy::evaluateOtp($base,'123456',2001,$verify)['outcome']==='expired','expired OTP is rejected');
$check(PasswordRecoveryPolicy::evaluateOtp(array_replace($base,['attempts'=>5]),'123456',1999,$verify)['outcome']==='locked','attempt limit locks challenge');
$check(PasswordRecoveryPolicy::evaluateOtp(array_replace($base,['verified_at'=>1]),'123456',1999,$verify)['outcome']==='replay','verified OTP cannot be replayed');
$check(PasswordRecoveryPolicy::evaluateOtp(array_replace($base,['consumed_at'=>1]),'123456',1999,$verify)['outcome']==='replay','consumed challenge cannot be replayed');
$check(PasswordRecoveryPolicy::validChallengeId('0123456789abcdef0123456789abcdef'),'opaque challenge identifiers remain strings');
$check(!PasswordRecoveryPolicy::validChallengeId(123),'numeric challenge identifiers are rejected');
$check(PasswordRecoveryPolicy::validNewPassword('long-password-123','long-password-123'),'matching strong password pair is accepted');
$check(!PasswordRecoveryPolicy::validNewPassword('short','short'),'short password is rejected');
$check(!PasswordRecoveryPolicy::validNewPassword('long-password-123','long-password-124'),'password mismatch is rejected');
$check(PasswordRecoveryPolicy::validAccountRole('resident') && PasswordRecoveryPolicy::validAccountRole('admin'),'shared recovery accepts only established account roles');
$check(!PasswordRecoveryPolicy::validAccountRole('superadmin') && !PasswordRecoveryPolicy::validAccountRole(''),'recovery cannot create or promote roles');

echo $checks." password recovery policy checks passed.\n";

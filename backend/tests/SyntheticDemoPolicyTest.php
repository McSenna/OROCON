<?php
declare(strict_types=1);
require_once __DIR__.'/../services/DemoAccountPolicy.php';
require_once __DIR__.'/../services/LoginThrottleService.php';
require_once __DIR__.'/../services/PasswordRecoveryService.php';
require_once __DIR__.'/../services/RegistrationEmailOtpService.php';
require_once __DIR__.'/../services/MailService.php';
// No PDO constructor, network, filesystem mutation, credentials or application entry point.
final class DemoInertPdo extends PDO { public function __construct() {} public function query(string $query, ?int $fetchMode=null, mixed ...$args): PDOStatement|false { throw new RuntimeException('Database access forbidden.'); } }
$checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void {if (!$ok) throw new RuntimeException($label);$checks++;};
$batch=str_repeat('a',32);$emails=[];
for ($i=1;$i<=357;$i++) {
    $email=DemoAccountPolicy::email($batch,$i);$emails[]=$email;
    $check(DemoAccountPolicy::reserved($email),'reserved recipient');
    $check(LoginThrottleService::normalizeAccount($email)==='','demo authentication denied');
    $check(RegistrationEmailOtpService::normalizeEmail($email)==='','demo public OTP denied');
    $response=PasswordRecoveryService::request(new DemoInertPdo(),$email,'synthetic',static function(){throw new RuntimeException('Delivery forbidden.');});
    $check($response['status']===202 && $response['success']===true,'generic recovery with no storage or delivery');
}
$check(count(array_unique($emails))===357,'unique email identities');
$check(LoginThrottleService::normalizeAccount('normal@example.test')==='normal@example.test','normal authentication normalization preserved');
$check(!password_verify('any-password',DemoAccountPolicy::DISABLED_PASSWORD),'no usable password hash');
$check(count(DemoAccountPolicy::ID_TYPES)===3 && in_array('postal_id',DemoAccountPolicy::ID_TYPES,true),'actual supported types');
$check(DemoAccountPolicy::reserved(' USER@DEMO.INVALID '),'case/space aliases denied');
$check(!DemoAccountPolicy::reserved('user@otherdemo.invalid'),'unrelated domains preserved');
$check(MailService::send('USER@DEMO.INVALID','Synthetic','Never delivered')===false,'mail refusal precedes configuration, capture, provider and audit');
foreach (['',str_repeat('x',32),'../../bad'] as $bad) {
    try {DemoAccountPolicy::batch($bad);throw new LogicException('accepted invalid batch');} catch (InvalidArgumentException $e) {$checks++;}
}
echo "$checks database-free demo policy checks passed.\n";

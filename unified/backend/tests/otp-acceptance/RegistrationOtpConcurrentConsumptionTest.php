<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

require_once __DIR__ . '/UnifiedOtpDatabase.php';
require_once __DIR__ . '/../../services/RegistrationEmailOtpService.php';

$pdoA = UnifiedOtpDatabase::connect();
$pdoB = UnifiedOtpDatabase::connect();

$email = 'otp-race-' . bin2hex(random_bytes(8)) . '@example.invalid';
$ip = 'synthetic-otp-race-' . bin2hex(random_bytes(8));
$_SERVER['REMOTE_ADDR'] = $ip;
$ipSubject = RegistrationEmailOtpService::clientIpKey();
$challengeId = null;
$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$checks;
    echo 'PASS: ' . $label . PHP_EOL;
};

try {
    $code = '';
    $pdoA->beginTransaction();
    $issued = RegistrationEmailOtpService::requestOtp(
        $pdoA,
        $email,
        static function (string $recipient, string $value) use (&$code): bool {
            $code = $value;
            return true;
        }
    );
    if (!$issued['ok']) {
        throw new RuntimeException('Synthetic OTP challenge issuance failed.');
    }
    $challengeId = (int) $issued['registration_challenge_id'];
    $verified = RegistrationEmailOtpService::verifyOtp($pdoA, $email, $code, $issued);
    if (!$verified['ok']) {
        throw new RuntimeException('Synthetic OTP verification failed.');
    }
    $pdoA->commit();

    $pdoA->beginTransaction();
    RegistrationEmailOtpService::consumeVerified($pdoA, $email, $issued);

    $pdoB->exec('SET SESSION innodb_lock_wait_timeout = 2');
    $pdoB->beginTransaction();
    $concurrentRequestBlocked = false;
    try {
        RegistrationEmailOtpService::consumeVerified($pdoB, $email, $issued);
    } catch (PDOException $e) {
        $concurrentRequestBlocked = (int) ($e->errorInfo[1] ?? 0) === 1205;
    } finally {
        if ($pdoB->inTransaction()) {
            $pdoB->rollBack();
        }
    }
    $check($concurrentRequestBlocked, 'a second concurrent registration cannot pass the locked OTP challenge');

    $pdoA->commit();
    $pdoB->beginTransaction();
    $replayRejected = false;
    try {
        RegistrationEmailOtpService::consumeVerified($pdoB, $email, $issued);
    } catch (RuntimeException $e) {
        $replayRejected = true;
    } finally {
        if ($pdoB->inTransaction()) {
            $pdoB->rollBack();
        }
    }
    $check($replayRejected, 'the second registration remains rejected after the first commits');
} finally {
    if ($pdoA->inTransaction()) {
        $pdoA->rollBack();
    }
    if ($pdoB->inTransaction()) {
        $pdoB->rollBack();
    }
    // Preserve committed synthetic rows in the disposable datadir as evidence.
}

echo "{$checks} synthetic OTP concurrency checks passed; disposable evidence retained." . PHP_EOL;

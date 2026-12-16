<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/../services/RegistrationEmailOtpService.php';

$pdoA = oc05FunctionalDatabase();
$config = oroconnect_func_load_config();
$pdoB = new PDO(
    'mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
    $config['db_user'],
    $config['db_pass'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);
$identity = $pdoB->query(
    'SELECT DATABASE() AS database_name, @@port AS port, @@datadir AS data_directory'
)->fetch(PDO::FETCH_ASSOC);
if (($identity['database_name'] ?? null) !== 'oroconnect_func_test'
    || (int) ($identity['port'] ?? 0) !== 3307
    || strtolower(str_replace('\\', '/', (string) ($identity['data_directory'] ?? '')))
        !== 'c:/users/user/documents/oroconnect_recovery_isolated_3307/data/'
) {
    throw new RuntimeException('Second synthetic connection identity refused.');
}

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
    if ($challengeId !== null) {
        $pdoA->prepare('DELETE FROM registration_email_otps WHERE id = :id')->execute([':id' => $challengeId]);
    }
    $pdoA->prepare(
        "DELETE FROM rate_limit_events
         WHERE (scope = 'registration_submit' AND subject_key = :ip)
            OR (scope = 'registration_email' AND subject_key = :email)"
    )->execute([
        ':ip' => $ipSubject,
        ':email' => $email,
    ]);
}

echo "{$checks} synthetic OTP concurrency checks passed; challenge and rate-limit fixtures removed." . PHP_EOL;

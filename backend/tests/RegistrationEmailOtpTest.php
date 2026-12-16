<?php
/**
 * OROCONNECT - registration email-ownership OTP checks (synthetic only).
 *
 * DB-RECOVERY-13C.3: proves control of an email address only, never identity.
 * Uses fictional @example.invalid addresses and an injected fake mailer, so no
 * real email is ever sent. Database phases run inside rolled-back transactions
 * on the isolated functional database; rate-limit probe rows are deleted.
 *
 * Run with the func_test environment, e.g.:
 *   OROCONNECT_TEST_DB_HOST=127.0.0.1 OROCONNECT_TEST_DB_PORT=3307 \
 *   OROCONNECT_TEST_DB_NAME=oroconnect_func_test \
 *   OROCONNECT_TEST_DB_USER=oroconnect_func OROCONNECT_TEST_DB_PASS=... \
 *   php backend/tests/RegistrationEmailOtpTest.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/RegistrationEmailOtpService.php';
require_once __DIR__ . '/../services/RegistrationAutoApprovalPolicy.php';
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';

$passed = 0;
$failed = 0;

function checkOtp(string $case, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: {$case}\n";
        return;
    }
    $failed++;
    echo 'FAIL: ' . $case . ($detail !== '' ? ' - ' . $detail : '') . "\n";
}

/** @var array<string, string> */
$capturedCodes = [];
$fakeMailer = static function (string $to, string $code) use (&$capturedCodes): bool {
    $capturedCodes[$to] = $code;
    return true;
};
$failingMailer = static function (string $to, string $code): bool {
    return false;
};

function synthEmail(string $label): string
{
    return 'otp13c3-' . $label . '-' . bin2hex(random_bytes(4)) . '@example.invalid';
}

$pdo = oc05FunctionalDatabase();
$_SERVER['REMOTE_ADDR'] = 'oc04-otp-regression-' . bin2hex(random_bytes(8));
$startingOtpCount = (int) $pdo->query('SELECT COUNT(*) FROM registration_email_otps')->fetchColumn();
$rateProbeKeys = [];

/** Existing scenarios now carry the real issue response through the lifecycle. */
$bindings = [];
function requestBoundOtp(PDO $pdo, string $email, callable $mailer): array
{
    global $bindings;
    $result = RegistrationEmailOtpService::requestOtp($pdo, $email, $mailer);
    if ($result['ok']) { $bindings[$email] = $result; }
    return $result;
}
function verifyBoundOtp(PDO $pdo, string $email, string $code): array
{
    global $bindings;
    return RegistrationEmailOtpService::verifyOtp($pdo, $email, $code, $bindings[$email] ?? []);
}
function consumeBoundOtp(PDO $pdo, string $email): void
{
    global $bindings;
    RegistrationEmailOtpService::consumeVerified($pdo, $email, $bindings[$email] ?? []);
}

function txn(callable $fn): void
{
    global $pdo;
    $pdo->beginTransaction();
    try {
        $fn();
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// 1: valid OTP round-trip + hash storage (never plaintext).
$emailValid = synthEmail('valid');
$capturedCodes = [];
try {
    txn(static function () use ($pdo, $emailValid, $fakeMailer, &$capturedCodes): void {
        $req = requestBoundOtp($pdo, $emailValid, $fakeMailer);
        checkOtp('valid OTP request is accepted', ($req['ok'] ?? false) === true);
        $code = $capturedCodes[$emailValid] ?? '';
        checkOtp('OTP code is 6 digits', preg_match('/^\d{6}$/', $code) === 1);
        $hashStmt = $pdo->prepare('SELECT otp_hash FROM registration_email_otps WHERE email = :email ORDER BY id DESC LIMIT 1');
        $hashStmt->execute([':email' => $emailValid]);
        $storedHash = (string) $hashStmt->fetchColumn();
        $parts = explode(':', $storedHash, 3);
        checkOtp('only protected OTP and attempt verifiers are stored', count($parts) === 3
            && strlen($storedHash) <= 255 && !str_contains($storedHash, $req['registration_attempt_id'])
            && $parts[1] === hash('sha256', $req['registration_attempt_id'])
            && password_verify(hash_hmac('sha256', $code, $req['registration_attempt_id']), $parts[2]));
        $verify = verifyBoundOtp($pdo, $emailValid, $code);
        checkOtp('valid OTP verifies', ($verify['ok'] ?? false) === true);
        consumeBoundOtp($pdo, $emailValid);
        checkOtp('verified OTP is consumable once', true);
        try {
            consumeBoundOtp($pdo, $emailValid);
            checkOtp('consumed OTP cannot be reused', false);
        } catch (RuntimeException $e) {
            checkOtp('consumed OTP cannot be reused', true);
        }
    });
} catch (Throwable $e) {
    checkOtp('valid OTP round-trip completes', false, $e->getMessage());
}

// 2: invalid OTP decrements attempts without locking out immediately.
$emailInvalid = synthEmail('invalid');
try {
    txn(static function () use ($pdo, $emailInvalid, $fakeMailer, &$capturedCodes): void {
        $capturedCodes = [];
        requestBoundOtp($pdo, $emailInvalid, $fakeMailer);
        $wrong = ($capturedCodes[$emailInvalid] ?? '000000') === '000000' ? '000001' : '000000';
        $first = verifyBoundOtp($pdo, $emailInvalid, $wrong);
        checkOtp('invalid OTP is rejected', ($first['ok'] ?? true) === false && (int) ($first['status'] ?? 0) === 422);
        checkOtp('invalid OTP reports remaining attempts', (int) ($first['attempts_remaining'] ?? 0) === 4);
        $attemptStmt = $pdo->prepare('SELECT attempts FROM registration_email_otps WHERE email = :email ORDER BY id DESC LIMIT 1');
        $attemptStmt->execute([':email' => $emailInvalid]);
        $attempts = (int) $attemptStmt->fetchColumn();
        checkOtp('invalid attempt is counted', $attempts === 1);
    });
} catch (Throwable $e) {
    checkOtp('invalid OTP handling completes', false, $e->getMessage());
}

// 3: expired OTP is rejected and retired.
$emailExpired = synthEmail('expired');
try {
    txn(static function () use ($pdo, $emailExpired, $fakeMailer, &$capturedCodes): void {
        $capturedCodes = [];
        requestBoundOtp($pdo, $emailExpired, $fakeMailer);
        $code = $capturedCodes[$emailExpired] ?? '000000';
        // NOTE: the isolated MariaDB clock runs hours ahead of PHP here, so the
        // backdate margin must exceed that skew (production clocks agree).
        $pdo->prepare('UPDATE registration_email_otps SET expires_at = DATE_SUB(NOW(), INTERVAL 7 HOUR) WHERE email = :email')
            ->execute([':email' => $emailExpired]);
        $result = verifyBoundOtp($pdo, $emailExpired, $code);
        checkOtp('expired OTP is rejected as expired', ($result['ok'] ?? true) === false && (int) ($result['status'] ?? 0) === 410);
        try {
            consumeBoundOtp($pdo, $emailExpired);
            checkOtp('expired OTP cannot back registration', false);
        } catch (RuntimeException $e) {
            checkOtp('expired OTP cannot back registration', true);
        }
    });
} catch (Throwable $e) {
    checkOtp('expired OTP handling completes', false, $e->getMessage());
}

// 4: resend cooldown blocks immediate re-request.
$emailCooldown = synthEmail('cooldown');
try {
    txn(static function () use ($pdo, $emailCooldown, $fakeMailer): void {
        $first = requestBoundOtp($pdo, $emailCooldown, $fakeMailer);
        checkOtp('first code request succeeds', ($first['ok'] ?? false) === true);
        $second = requestBoundOtp($pdo, $emailCooldown, $fakeMailer);
        checkOtp('immediate re-request hits cooldown', ($second['ok'] ?? true) === false && (int) ($second['status'] ?? 0) === 429 && (int) ($second['retry_after'] ?? 0) > 0);
    });
} catch (Throwable $e) {
    checkOtp('resend cooldown handling completes', false, $e->getMessage());
}

// 5: attempt exhaustion locks the code; the real code then fails too.
$emailExhaust = synthEmail('exhaust');
try {
    txn(static function () use ($pdo, $emailExhaust, $fakeMailer, &$capturedCodes): void {
        $capturedCodes = [];
        requestBoundOtp($pdo, $emailExhaust, $fakeMailer);
        $real = $capturedCodes[$emailExhaust] ?? '000000';
        $wrong = $real === '000000' ? '000001' : '000000';
        $last = [];
        for ($i = 0; $i < 5; $i++) {
            $last = verifyBoundOtp($pdo, $emailExhaust, $wrong);
        }
        checkOtp('fifth wrong attempt exhausts the code', ($last['ok'] ?? true) === false && (int) ($last['status'] ?? 0) === 429);
        $after = verifyBoundOtp($pdo, $emailExhaust, $real);
        checkOtp('correct code fails after exhaustion', ($after['ok'] ?? true) === false);
        try {
            consumeBoundOtp($pdo, $emailExhaust);
            checkOtp('exhausted code cannot back registration', false);
        } catch (RuntimeException $e) {
            checkOtp('exhausted code cannot back registration', true);
        }
    });
} catch (Throwable $e) {
    checkOtp('attempt exhaustion handling completes', false, $e->getMessage());
}

// 6: concurrent registrations serialize on the row lock; no double consume.
$emailRace = synthEmail('race');
try {
    $capturedCodes = [];
    $pdo->beginTransaction();
    requestBoundOtp($pdo, $emailRace, $fakeMailer);
    $raceCode = $capturedCodes[$emailRace] ?? '000000';
    verifyBoundOtp($pdo, $emailRace, $raceCode);
    $pdo->commit();

    $pdo->beginTransaction();
    consumeBoundOtp($pdo, $emailRace); // holds the row lock

    $pdoB = new PDO(
        'mysql:host=' . (getenv('OROCONNECT_TEST_DB_HOST') ?: '127.0.0.1')
        . ';port=' . (getenv('OROCONNECT_TEST_DB_PORT') ?: '3307')
        . ';dbname=' . (getenv('OROCONNECT_TEST_DB_NAME') ?: 'oroconnect_func_test') . ';charset=utf8mb4',
        (string) getenv('OROCONNECT_TEST_DB_USER'),
        (string) getenv('OROCONNECT_TEST_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $pdoB->exec('SET SESSION innodb_lock_wait_timeout = 3');
    $pdoB->beginTransaction();
    $serialized = false;
    try {
        consumeBoundOtp($pdoB, $emailRace);
    } catch (PDOException $e) {
        $serialized = (int) $e->errorInfo[1] === 1205; // lock wait timeout: loser waited on the lock
    } catch (RuntimeException $e) {
        $serialized = false; // must not reach here while A holds an unconsumed row
    }
    if ($pdoB->inTransaction()) {
        $pdoB->rollBack();
    }
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkOtp('concurrent consume serializes on the row lock', $serialized);
    // Cleanup the fixture row so counts are pristine.
    $pdo->prepare('DELETE FROM registration_email_otps WHERE email = :email')->execute([':email' => $emailRace]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkOtp('concurrent verification handling completes', false, $e->getMessage());
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    $pdo->prepare('DELETE FROM registration_email_otps WHERE email=:email')->execute(['email'=>$emailRace]);
    $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='registration_email' AND subject_key=:email")->execute(['email'=>$emailRace]);
    $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='registration_submit' AND subject_key=:ip")
        ->execute(['ip'=>RegistrationEmailOtpService::clientIpKey()]);
}

// 7: mail failure fails closed (no live code left behind).
$emailMailFail = synthEmail('mailfail');
try {
    txn(static function () use ($pdo, $emailMailFail, $failingMailer): void {
        $result = requestBoundOtp($pdo, $emailMailFail, $failingMailer);
        checkOtp('mail failure reports 503', ($result['ok'] ?? true) === false && (int) ($result['status'] ?? 0) === 503);
        try {
            consumeBoundOtp($pdo, $emailMailFail);
            checkOtp('unsent code cannot back registration', false);
        } catch (RuntimeException $e) {
            checkOtp('unsent code cannot back registration', true);
        }
    });
} catch (Throwable $e) {
    checkOtp('mail failure handling completes', false, $e->getMessage());
}

// 8: unknown email can never back registration (no bypass).
try {
    txn(static function () use ($pdo): void {
        try {
            consumeBoundOtp($pdo, 'otp13c3-nobody-' . bin2hex(random_bytes(4)) . '@example.invalid');
            checkOtp('unknown email cannot back registration', false);
        } catch (RuntimeException $e) {
            checkOtp('unknown email cannot back registration', true);
        }
    });
} catch (Throwable $e) {
    checkOtp('unknown email handling completes', false, $e->getMessage());
}

// 9: rate-limit semantics on an isolated probe scope (real helper, no DDL).
$probeSubject = 'otp13c3-probe-' . bin2hex(random_bytes(4));
$probeResults = [];
for ($i = 0; $i < 6; $i++) {
    $probeResults[] = oroconnect_rate_limit_allow('registration_email_otp_selftest', $probeSubject, 5, 900, true);
}
checkOtp('rate helper allows 5 then denies fail-closed', $probeResults === [true, true, true, true, true, false]);
$rateProbeKeys[] = $probeSubject;
$otpServiceSource = (string) file_get_contents(__DIR__ . '/../services/RegistrationEmailOtpService.php');
checkOtp(
    'registration scopes are wired fail-closed in the OTP service',
    str_contains($otpServiceSource, "'registration_submit'") && str_contains($otpServiceSource, "'registration_email'")
);
checkOtp(
    'registration throttles deny on storage failure',
    str_contains($otpServiceSource, "self::RATE_IP_WINDOW_SECONDS,\n            true")
    && str_contains($otpServiceSource, "self::RATE_EMAIL_WINDOW_SECONDS,\n            true")
);
checkOtp(
    'register entry point enforces throttling before account state',
    str_contains((string) file_get_contents(__DIR__ . '/../controllers/AuthController.php'), 'RegistrationEmailOtpService::throttleAllows')
);
checkOtp(
    'register consumes email proof with no bypass path',
    str_contains((string) file_get_contents(__DIR__ . '/../controllers/AuthController.php'), 'RegistrationEmailOtpService::consumeVerified($pdo, $email, $input)')
);

// 10: behavioral store isolation. Administrator lifecycle coverage lives in AdminOtpSecurityTest.
txn(static function () use ($pdo, $fakeMailer, &$capturedCodes): void {
    $admin = oc06User($pdo, 'admin');
    $s = $pdo->prepare('INSERT INTO admin_login_otps(user_id,otp_hash,expires_at) VALUES (:user,:hash,DATE_ADD(NOW(),INTERVAL 5 MINUTE))');
    $s->execute(['user' => $admin, 'hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
    $challenge = (int)$pdo->lastInsertId();
    $select = $pdo->prepare('SELECT * FROM admin_login_otps WHERE id=:id');
    $select->execute(['id' => $challenge]); $before = $select->fetch(PDO::FETCH_ASSOC);
    $email = synthEmail('store-isolation');
    $issued = requestBoundOtp($pdo, $email, $fakeMailer);
    $verified = verifyBoundOtp($pdo, $email, $capturedCodes[$email]);
    consumeBoundOtp($pdo, $email);
    $registration = $pdo->prepare('SELECT consumed_at FROM registration_email_otps WHERE id=:id');
    $registration->execute(['id' => $issued['registration_challenge_id']]);
    $consumedAt = $registration->fetchColumn();
    checkOtp('registration proof lifecycle uses its own persisted challenge', $issued['ok'] && $verified['ok'] && is_string($consumedAt) && $consumedAt !== '');
    $select->execute(['id' => $challenge]);
    checkOtp('registration proof lifecycle leaves administrator challenge unchanged', $select->fetch(PDO::FETCH_ASSOC) === $before);
});

// 11: automatic approval still disabled.
checkOtp('automatic approval remains disabled', RegistrationAutoApprovalPolicy::AUTOMATIC_APPROVAL_ENABLED === false);

// Cleanup probe rows (rate helper writes are real); OTP rows were all rolled back.
try {
    if ($rateProbeKeys !== []) {
        $placeholders = implode(',', array_fill(0, count($rateProbeKeys), '?'));
        $cleanup = $pdo->prepare("DELETE FROM rate_limit_events WHERE scope = 'registration_email_otp_selftest' AND subject_key IN ({$placeholders})");
        $cleanup->execute($rateProbeKeys);
        // Six probe calls each record one throttling event (denied calls included).
        checkOtp('rate probe rows cleaned up', $cleanup->rowCount() === 6);
    }
    $leftover = (int) $pdo->query('SELECT COUNT(*) FROM registration_email_otps')->fetchColumn();
    checkOtp('no additional synthetic OTP rows remain', $leftover === $startingOtpCount);
} catch (Throwable $e) {
    checkOtp('test cleanup completes', false, $e->getMessage());
}

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);

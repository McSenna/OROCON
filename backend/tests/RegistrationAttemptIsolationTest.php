<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/../services/RegistrationEmailOtpService.php';

$pdo = oc05FunctionalDatabase();
$pdo->beginTransaction();
try {
    $email = 'oc04_isolation_' . bin2hex(random_bytes(8)) . '@example.invalid';
    $code = '';
    $issued = RegistrationEmailOtpService::requestOtp($pdo, $email, static function (string $to, string $value) use (&$code): bool {
        $code = $value; return true;
    });
    if (!$issued['ok']) { throw new RuntimeException('Fixture challenge could not be issued.'); }
    // The fallback permits reproducing the original email-only implementation;
    // fixed code supplies both binding fields in its actual issue response.
    $challenge = $issued['registration_challenge_id'] ?? (string)$pdo->lastInsertId();
    $owner = ['registration_challenge_id'=>$challenge, 'registration_attempt_id'=>$issued['registration_attempt_id'] ?? bin2hex(random_bytes(32))];
    $verified = RegistrationEmailOtpService::verifyOtp($pdo, $email, $code, $owner);
    if (!$verified['ok']) { throw new RuntimeException('Fixture verification failed.'); }
    $outsider = ['registration_challenge_id'=>$challenge, 'registration_attempt_id'=>bin2hex(random_bytes(32))];
    $rejected = false;
    try { RegistrationEmailOtpService::consumeVerified($pdo, $email, $outsider); }
    catch (RuntimeException $e) { $rejected = true; }
    if (!$rejected) { throw new RuntimeException('FAIL: another client consumed the verified email state without owning the attempt.'); }
    RegistrationEmailOtpService::consumeVerified($pdo, $email, $owner);
    echo "PASS: attempt owner can consume; another client with the same email/challenge cannot.\n";
} catch (Throwable $e) {
    fwrite(STDERR, str_starts_with($e->getMessage(),'FAIL:') ? $e->getMessage() . PHP_EOL : 'Isolation test failed: ' . get_class($e) . PHP_EOL);
    $failed = true;
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
}
exit(isset($failed) ? 1 : 0);

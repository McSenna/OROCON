<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/../services/RegistrationEmailOtpService.php';

// Database-independent regression: the old implementation accepts an arbitrary
// client's binding when an email has verified state. No sockets or mail used.
final class Oc04ProofStatement extends PDOStatement
{
    public function execute(?array $params = null): bool { return true; }
    public function fetchColumn(int $column = 0): mixed { return 1; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return ['id' => 1, 'otp_hash' => password_hash('synthetic', PASSWORD_DEFAULT), 'fresh' => 1, 'attempts' => 0];
    }
    public function rowCount(): int { return 1; }
}
final class Oc04ProofDatabase extends PDO
{
    public function __construct() {}
    public function inTransaction(): bool { return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false { return new Oc04ProofStatement(); }
}

$pdo = new Oc04ProofDatabase();
$failed = 0;
foreach ([[], ['registration_challenge_id' => '1', 'registration_attempt_id' => bin2hex(random_bytes(32))]] as $binding) {
    try {
        RegistrationEmailOtpService::consumeVerified($pdo, 'oc04@example.invalid', $binding);
        echo "FAIL: email-only or unrelated-attempt proof authorized registration.\n";
        $failed++;
    } catch (RuntimeException $e) {
        echo "PASS: email-only or unrelated-attempt proof rejected.\n";
    }
}
// Even installations that include arguments in exception traces must redact
// the OTP and bearer credential before controller exception logging runs.
final class Oc04FailingDatabase extends PDO
{
    public function __construct() {}
    public function inTransaction(): bool { return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false { throw new RuntimeException('Injected storage fault.'); }
}
ini_set('zend.exception_ignore_args', '0');
$code = '947261';
$binding = ['registration_challenge_id'=>'1', 'registration_attempt_id'=>bin2hex(random_bytes(32))];
try { RegistrationEmailOtpService::verifyOtp(new Oc04FailingDatabase(), 'oc04@example.invalid', $code, $binding); }
catch (RuntimeException $e) {
    $trace = $e->getTraceAsString();
    if (str_contains($trace, $code) || str_contains($trace, $binding['registration_attempt_id'])) {
        echo "FAIL: exception traces expose registration credentials.\n"; $failed++;
    } else { echo "PASS: exception traces redact registration credentials.\n"; }
}
exit($failed ? 1 : 0);

<?php
/**
 * OROCONNECT - registration email-ownership OTP challenge.
 *
 * DB-RECOVERY-13C.3: prerequisite for future automatic approval. An OTP here
 * proves control of an email address ONLY — never ownership of a masterlist
 * identity. Callers own the surrounding transaction; every method runs on the
 * given PDO with SELECT/INSERT/UPDATE only (no DDL). Codes are generated with
 * random_int(), stored as password hashes (never plaintext), expire quickly,
 * and authorize only the holder of a random attempt secret. Consumption is
 * single-use. Attempt counting and resend cooldown mirror the admin
 * OTP flow. The mail sender is injectable so synthetic tests never touch SMTP.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/rate_limit.php';
require_once __DIR__ . '/RegistrationRateLimiter.php';
require_once __DIR__ . '/DemoAccountPolicy.php';

final class RegistrationEmailOtpService
{
    public const CODE_EXPIRY_SECONDS = 600;
    public const VERIFIED_WINDOW_SECONDS = 1800;
    public const MAX_ATTEMPTS = 5;
    public const RESEND_COOLDOWN_SECONDS = 60;
    public const RATE_IP_MAX_PER_HOUR = 10;
    public const RATE_IP_WINDOW_SECONDS = 3600;
    public const RATE_EMAIL_MAX_PER_WINDOW = 5;
    public const RATE_EMAIL_WINDOW_SECONDS = 900;

    // Versioned verifier fits the existing VARCHAR(255). Legacy, unbound
    // password hashes deliberately fail closed; no schema migration is needed.
    private const VERIFIER_PREFIX = 'oc04:';

    private static function requireTransaction(PDO $pdo): void
    {
        if (!$pdo->inTransaction()) {
            throw new LogicException('Registration OTP operations require a transaction.');
        }
    }

    private static function validBinding(#[SensitiveParameter] array $binding): bool
    {
        return is_string($binding['registration_challenge_id'] ?? null)
            && preg_match('/^[1-9][0-9]{0,19}$/D', $binding['registration_challenge_id']) === 1
            && is_string($binding['registration_attempt_id'] ?? null)
            && preg_match('/^[a-f0-9]{64}$/D', $binding['registration_attempt_id']) === 1;
    }

    private static function ownsVerifier(#[SensitiveParameter] string $verifier, #[SensitiveParameter] array $binding): bool
    {
        $parts = explode(':', $verifier, 3);
        return self::validBinding($binding) && count($parts) === 3
            && $parts[0] === 'oc04'
            && hash_equals($parts[1], hash('sha256', $binding['registration_attempt_id']));
    }

    private static function invalidAttempt(): array
    {
        return ['ok' => false, 'error' => 'Verification attempt is invalid or expired. Please request a new code.', 'status' => 422];
    }

    public static function normalizeEmail(mixed $value): string
    {
        if (DemoAccountPolicy::reserved($value)) return '';
        if (!is_scalar($value)) { return ''; }
        $email = strtolower(trim((string) ($value ?? '')));

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '';
    }

    public static function clientIpKey(): string
    {
        $remoteAddress = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

        return 'ip:' . hash('sha256', $remoteAddress !== '' ? $remoteAddress : 'unknown');
    }

    /**
     * Fail-closed registration throttles (IP + normalized email). Returns true
     * when the attempt may proceed; storage failure denies.
     */
    private static array $throttleResult = [];

    public static function throttleFailure(): array
    {
        return self::$throttleResult;
    }

    public static function throttleAllows(string $email, string $operation = 'submit'): bool
    {
        try { self::$throttleResult=RegistrationRateLimiter::check(getDatabase(),$email,self::clientIpKey(),$operation); }
        catch (Throwable) { self::$throttleResult=['ok'=>false,'status'=>503,'retry_after'=>5,'error'=>'Registration protection is temporarily unavailable. Please try again shortly.']; }
        return self::$throttleResult['ok'];
    }

    public static function acquireIssueLock(PDO $pdo,string $email): ?string
    {
        $database=$pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($pdo->inTransaction() || !is_string($database) || $database==='') return null;
        $name=substr('ocregissue:'.hash('sha256',$database.'|'.$email),0,64);
        $s=$pdo->prepare('SELECT GET_LOCK(:name,2)');
        return $s->execute(['name'=>$name]) && (string)$s->fetchColumn()==='1' ? $name : null;
    }

    public static function releaseIssueLock(PDO $pdo,string $name): void
    {
        $s=$pdo->prepare('SELECT RELEASE_LOCK(:name)');
        if (!$s->execute(['name'=>$name]) || (string)$s->fetchColumn()!=='1') throw new PDOException('OTP issue mutex release unconfirmed.');
    }

    /**
     * Issue a code. Caller enforces throttleAllows(email, 'otp') BEFORE
     * opening the transaction, then owns this transaction. No quota lock is
     * held during mail delivery; the public controller is the only HTTP caller.
     *
     * @param callable(string,string):bool $mailer Receives (email, code).
     * @return array{ok:bool, error?:string, status?:int, retry_after?:int, registration_challenge_id?:string, registration_attempt_id?:string, expires_in?:int}
     */
    public static function requestOtp(PDO $pdo, string $email, callable $mailer, #[SensitiveParameter] array $binding = []): array
    {
        self::requireTransaction($pdo);
        $email = self::normalizeEmail($email);
        if ($email === '') {
            return ['ok' => false, 'error' => 'Enter a valid email address.', 'status' => 422];
        }

        // DB-RECOVERY-13C.4: all time comparisons run on the database clock
        // (NOW()) so OTP lifetimes are identical regardless of any
        // PHP/database clock skew. Never compare stored times with PHP time().
        $cooldownStmt = $pdo->prepare(
            'SELECT id, otp_hash, consumed_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_s
              FROM registration_email_otps
              WHERE email = :email
              ORDER BY created_at DESC, id DESC LIMIT 1 FOR UPDATE'
        );
        $cooldownStmt->execute([':email' => $email]);
        $previous = $cooldownStmt->fetch(PDO::FETCH_ASSOC);
        if ($binding !== [] && (!$previous || $previous['consumed_at'] !== null
            || (string) $previous['id'] !== ($binding['registration_challenge_id'] ?? null)
            || !self::ownsVerifier((string) $previous['otp_hash'], $binding))) {
            return self::invalidAttempt();
        }
        $ageSeconds = $previous ? (int) $previous['age_s'] : null;
        // Include retired challenges: exhausting attempts must not bypass cooldown.
        if ($ageSeconds !== null && $ageSeconds < self::RESEND_COOLDOWN_SECONDS) {
            $wait = self::RESEND_COOLDOWN_SECONDS - (int) $ageSeconds;
            return ['ok' => false, 'error' => 'Please wait ' . $wait . ' seconds before requesting another code.', 'status' => 429, 'retry_after' => $wait];
        }

        // A fresh code voids any prior unverified/unconsumed code for this email.
        $pdo->prepare(
            'UPDATE registration_email_otps SET consumed_at = CURRENT_TIMESTAMP
              WHERE email = :email AND consumed_at IS NULL'
        )->execute([':email' => $email]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $attempt = bin2hex(random_bytes(32));
        // The OTP verifier is keyed by the unpersisted attempt secret, which
        // also prevents offline enumeration of the six-digit code from a DB dump.
        $verifier = self::VERIFIER_PREFIX . hash('sha256', $attempt) . ':'
            . password_hash(hash_hmac('sha256', $code, $attempt), PASSWORD_DEFAULT);
        $insert = $pdo->prepare(
            'INSERT INTO registration_email_otps (email, otp_hash, expires_at)
              VALUES (:email, :otp_hash, DATE_ADD(NOW(), INTERVAL 600 SECOND))'
        );
        $insert->execute([
            ':email' => $email,
            ':otp_hash' => $verifier,
        ]);
        $otpId = (int) $pdo->lastInsertId();

        try {
            $sent = $mailer($email, $code);
        } catch (\Throwable $e) {
            $sent = false;
        }
        if (!$sent) {
            $pdo->prepare(
                'UPDATE registration_email_otps SET consumed_at = CURRENT_TIMESTAMP WHERE id = :id'
            )->execute([':id' => $otpId]);
            return ['ok' => false, 'error' => 'Could not send the verification code. Please try again later.', 'status' => 503];
        }

        return [
            'ok' => true, 'retry_after' => self::RESEND_COOLDOWN_SECONDS,
            'registration_challenge_id' => (string) $otpId,
            'registration_attempt_id' => $attempt,
            'expires_in' => self::CODE_EXPIRY_SECONDS,
        ];
    }

    /**
     * Check a code. Caller owns the transaction (row is locked). Marks the
     * row verified on success; never reveals whether the email is registered.
     *
     * @return array{ok:bool, error?:string, status?:int, attempts_remaining?:int, retry_after?:int}
     */
    public static function verifyOtp(PDO $pdo, string $email, #[SensitiveParameter] string $otp, #[SensitiveParameter] array $binding = []): array
    {
        self::requireTransaction($pdo);
        if (!self::validBinding($binding)) {
            return self::invalidAttempt();
        }
        $email = self::normalizeEmail($email);
        $otp = trim((string) $otp);
        if ($email === '' || !preg_match('/^\d{6}$/', $otp)) {
            return ['ok' => false, 'error' => 'Enter the 6-digit verification code.', 'status' => 422];
        }

        $stmt = $pdo->prepare(
            'SELECT id, otp_hash, expires_at, attempts, verified_at, (expires_at > NOW()) AS fresh
              FROM registration_email_otps
              WHERE id = :id AND email = :email AND consumed_at IS NULL FOR UPDATE'
        );
        $stmt->execute([':id' => $binding['registration_challenge_id'], ':email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || !self::ownsVerifier((string) $row['otp_hash'], $binding)) {
            return self::invalidAttempt();
        }

        if ((int) ($row['fresh'] ?? 0) !== 1) {
            $pdo->prepare('UPDATE registration_email_otps SET consumed_at = CURRENT_TIMESTAMP WHERE id = :id')
                ->execute([':id' => (int) $row['id']]);
            return ['ok' => false, 'error' => 'Verification code expired. Please request a new code.', 'status' => 410];
        }

        if ((int) $row['attempts'] >= self::MAX_ATTEMPTS) {
            $pdo->prepare('UPDATE registration_email_otps SET consumed_at = CURRENT_TIMESTAMP WHERE id = :id')
                ->execute([':id' => (int) $row['id']]);
            return ['ok' => false, 'error' => 'Too many incorrect codes. Please request a new code.', 'status' => 429];
        }

        $parts = explode(':', (string) $row['otp_hash'], 3);
        if (!password_verify(hash_hmac('sha256', $otp, $binding['registration_attempt_id']), $parts[2])) {
            $nextAttempts = (int) $row['attempts'] + 1;
            $pdo->prepare('UPDATE registration_email_otps SET attempts = :attempts WHERE id = :id')
                ->execute([':attempts' => $nextAttempts, ':id' => (int) $row['id']]);
            if ($nextAttempts >= self::MAX_ATTEMPTS) {
                $pdo->prepare('UPDATE registration_email_otps SET consumed_at = CURRENT_TIMESTAMP WHERE id = :id')
                    ->execute([':id' => (int) $row['id']]);
            }
            $remaining = max(0, self::MAX_ATTEMPTS - $nextAttempts);
            if ($remaining === 0) {
                return ['ok' => false, 'error' => 'Too many incorrect codes. Please request a new code.', 'status' => 429];
            }
            return ['ok' => false, 'error' => 'Invalid verification code. Attempts remaining: ' . $remaining . '.', 'status' => 422, 'attempts_remaining' => $remaining];
        }

        // Retrying the same verification never extends its lifetime.
        $pdo->prepare('UPDATE registration_email_otps SET verified_at = COALESCE(verified_at, CURRENT_TIMESTAMP) WHERE id = :id')
            ->execute([':id' => (int) $row['id']]);

        return ['ok' => true];
    }

    /**
     * Consume a verified code inside the registration transaction (row locked).
     * Single-use: concurrent registrations for the same challenge serialize here;
     * the loser finds no consumable row. Throws when no valid proof exists, so
     * registration cannot bypass verification through direct API calls.
     *
     * @throws RuntimeException When email ownership is unproven.
     */
    public static function consumeVerified(PDO $pdo, string $email, #[SensitiveParameter] array $binding = []): void
    {
        self::requireTransaction($pdo);
        $email = self::normalizeEmail($email);
        if ($email === '' || !self::validBinding($binding)) {
            throw new RuntimeException('Email ownership verification is required.');
        }

        $stmt = $pdo->prepare(
            'SELECT id, otp_hash FROM registration_email_otps
              WHERE id = :id AND email = :email
                AND consumed_at IS NULL
                AND verified_at IS NOT NULL
                AND verified_at >= (NOW() - INTERVAL 1800 SECOND)
                AND expires_at > NOW()
              FOR UPDATE'
        );
        $stmt->execute([':id' => $binding['registration_challenge_id'], ':email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || !self::ownsVerifier((string) $row['otp_hash'], $binding)) {
            throw new RuntimeException('Email ownership verification is required.');
        }

        $update = $pdo->prepare(
            'UPDATE registration_email_otps SET consumed_at = CURRENT_TIMESTAMP
              WHERE id = :id AND consumed_at IS NULL LIMIT 1'
        );
        $update->execute([':id' => (int) $row['id']]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Email ownership verification is required.');
        }
    }
}

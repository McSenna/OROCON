<?php
declare(strict_types=1);
require_once __DIR__.'/../helpers/credential_version.php';

/** Administrator challenges are selected by server-side session state only. */
final class AdminLoginOtpService
{
    public static function pending(mixed $value): ?array
    {
        if (!is_array($value) || !is_int($value['admin_id'] ?? null)
            || !is_int($value['otp_id'] ?? null) || $value['admin_id'] < 1 || $value['otp_id'] < 1) {
            return null;
        }
        if (array_key_exists('auth_version',$value) && CredentialVersion::normalize($value['auth_version'])===null) return null;
        return $value;
    }

    private static function transaction(PDO $pdo, callable $work): array
    {
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Administrator authentication requires its own transaction.');
        }
        if (!$pdo->beginTransaction()) throw new RuntimeException('Administrator transaction unavailable.');
        try {
            $result = $work();
            if (!$pdo->commit()) throw new RuntimeException('Administrator persistence unconfirmed.');
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                try { $pdo->rollBack(); } catch (Throwable $ignored) { error_log('[admin OTP] Rollback confirmation unavailable.'); }
            }
            throw $e;
        }
    }

    private static function actor(PDO $pdo, int $id): ?array
    {
        $s = $pdo->prepare('SELECT id,name,email,phone_number,role,profile_photo,verification_status,
            verification_updated_at,verification_notes,created_at'.CredentialVersion::projection($pdo).' FROM users WHERE id=:id FOR UPDATE');
        $s->execute(['id' => $id]);
        $actor = $s->fetch(PDO::FETCH_ASSOC);
        return $actor && $actor['role'] === 'admin' && $actor['verification_status'] !== 'suspended' ? $actor : null;
    }

    private static function challenge(PDO $pdo, array $pending): ?array
    {
        $s = $pdo->prepare('SELECT id,otp_hash,attempts,used_at,expires_at<=NOW() AS expired,
            TIMESTAMPDIFF(SECOND,created_at,NOW()) AS age
            FROM admin_login_otps WHERE id=:id AND user_id=:user FOR UPDATE');
        $s->execute(['id' => $pending['otp_id'], 'user' => $pending['admin_id']]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['used_at'] !== null) { return null; }
        // Include retired rows: a consumed newer challenge must never revive an older one.
        $s = $pdo->prepare('SELECT id FROM admin_login_otps WHERE user_id=:user ORDER BY id DESC LIMIT 1 FOR UPDATE');
        $s->execute(['user' => $pending['admin_id']]);
        return (int)$s->fetchColumn() === $pending['otp_id'] ? $row : null;
    }

    private static function denied(string $message, int $status = 422, bool $clear = true, array $data = []): array
    {
        return ['ok' => false, 'message' => $message, 'status' => $status, 'clear_pending' => $clear, 'data' => $data];
    }

    private static function retire(PDO $pdo, int $admin, int $challenge): void
    {
        $s = $pdo->prepare('UPDATE admin_login_otps SET used_at=CURRENT_TIMESTAMP
            WHERE id=:id AND user_id=:user AND used_at IS NULL');
        $s->execute(['id' => $challenge, 'user' => $admin]);
    }

    /** The caller must have verified the password, or supply its existing bound pending session. */
    public static function issue(PDO $pdo, int $admin, ?array $pending, callable $deliver, ?callable $resendGate = null, mixed $provedVersion = null): array
    {
        if ($pending !== null && (self::pending($pending) === null || $pending['admin_id'] !== $admin)) {
            return self::denied('Administrator verification is not pending.', 401);
        }
        $code = '';
        $issued = self::transaction($pdo, static function () use ($pdo, $admin, $pending, $resendGate, $provedVersion, &$code): array {
            $actor = self::actor($pdo, $admin);
            if ($actor === null) { return self::denied('Administrator verification is not available.', 403); }
            if (CredentialVersion::available($pdo) && !CredentialVersion::equal($pending===null?$provedVersion:($pending['auth_version']??null),$actor['auth_version']??null)) {
                return self::denied('Credentials changed. Please log in again.',401);
            }
            if ($pending !== null) {
                $old = self::challenge($pdo, $pending);
                if ($old === null || (int)$old['attempts'] >= 5) {
                    return self::denied('This login challenge is no longer available. Please log in again.');
                }
                if ((int)$old['age'] < 60) {
                    $wait = max(1, 60 - (int)$old['age']);
                    return self::denied('Please wait before requesting another code.', 429, false, ['retry_after' => $wait]);
                }
                if ($resendGate === null || !$resendGate()) {
                    return self::denied('Too many resend requests. Please try again later.', 429, false);
                }
            }
            $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $hash = password_hash($code, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE admin_login_otps SET used_at=CURRENT_TIMESTAMP WHERE user_id=:user AND used_at IS NULL')
                ->execute(['user' => $admin]);
            $s = $pdo->prepare('INSERT INTO admin_login_otps(user_id,otp_hash,expires_at)
                VALUES (:user,:hash,DATE_ADD(NOW(),INTERVAL 5 MINUTE))');
            $s->execute(['user' => $admin, 'hash' => $hash]);
            return ['ok' => true, 'otp_id' => (int)$pdo->lastInsertId(), 'email' => $actor['email'], 'auth_version'=>$actor['auth_version']??null];
        });
        if (!$issued['ok']) { return $issued; }
        // Delivery is outside the write transaction. Failure can retire only this exact issue.
        try { $delivered = $deliver($issued['email'], $code); }
        catch (Throwable $e) { $delivered = false; }
        if (!$delivered) {
            self::transaction($pdo, static function () use ($pdo, $admin, $issued): array {
                $s = $pdo->prepare('SELECT id FROM users WHERE id=:id FOR UPDATE');
                $s->execute(['id' => $admin]);
                self::retire($pdo, $admin, $issued['otp_id']);
                return [];
            });
            return self::denied('Could not send the administrator verification code.', 503);
        }
        $binding=['admin_id' => $admin, 'otp_id' => $issued['otp_id'], 'created_at' => time()];
        if ($issued['auth_version']!==null) $binding['auth_version']=CredentialVersion::normalize($issued['auth_version']);
        return ['ok' => true, 'pending' => $binding];
    }

    public static function verify(PDO $pdo, array $pending, #[SensitiveParameter] string $code): array
    {
        if (self::pending($pending) === null) { return self::denied('Administrator verification is not pending.', 401); }
        if (!preg_match('/^\d{6}$/D', $code)) { return self::denied('Enter the 6-digit verification code.', 422, false); }
        return self::transaction($pdo, static function () use ($pdo, $pending, $code): array {
            $actor = self::actor($pdo, $pending['admin_id']);
            if ($actor === null) { return self::denied('Administrator verification is not available.', 403); }
            if (CredentialVersion::available($pdo) && !CredentialVersion::equal($pending['auth_version']??null,$actor['auth_version']??null)) {
                return self::denied('Credentials changed. Please log in again.',401);
            }
            $row = self::challenge($pdo, $pending);
            if ($row === null) { return self::denied('Invalid or expired verification code. Please log in again.'); }
            if ((int)$row['expired'] === 1) {
                self::retire($pdo, $pending['admin_id'], $pending['otp_id']);
                return self::denied('Verification code expired. Please log in again.', 410);
            }
            if ((int)$row['attempts'] >= 5) {
                self::retire($pdo, $pending['admin_id'], $pending['otp_id']);
                return self::denied('Too many incorrect codes. Please log in again.', 429);
            }
            if (!password_verify($code, $row['otp_hash'])) {
                $attempts = (int)$row['attempts'] + 1;
                $s = $pdo->prepare('UPDATE admin_login_otps SET attempts=:attempts WHERE id=:id AND user_id=:user AND used_at IS NULL');
                $s->execute(['attempts' => $attempts, 'id' => $pending['otp_id'], 'user' => $pending['admin_id']]);
                if ($s->rowCount() !== 1) { throw new RuntimeException('Challenge attempt update was not confirmed.'); }
                if ($attempts >= 5) { self::retire($pdo, $pending['admin_id'], $pending['otp_id']); }
                $remaining = max(0, 5 - $attempts);
                return self::denied($remaining ? 'Invalid verification code. Attempts remaining: ' . $remaining . '.'
                    : 'Too many incorrect codes. Please log in again.', 422, $remaining === 0);
            }
            $s = $pdo->prepare('UPDATE admin_login_otps SET used_at=CURRENT_TIMESTAMP
                WHERE id=:id AND user_id=:user AND used_at IS NULL AND attempts<5 AND expires_at>NOW()');
            $s->execute(['id' => $pending['otp_id'], 'user' => $pending['admin_id']]);
            if ($s->rowCount() !== 1) { throw new RuntimeException('Challenge consumption was not confirmed.'); }
            return ['ok' => true, 'user' => $actor];
        });
    }
}

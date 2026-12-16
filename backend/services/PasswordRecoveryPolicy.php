<?php
declare(strict_types=1);

/** Pure validation and state decisions shared by the reset service and tests. */
final class PasswordRecoveryPolicy
{
    public const EMAIL_LIMIT = 5;
    public const EMAIL_WINDOW_SECONDS = 900;
    public const IP_LIMIT = 10;
    public const IP_WINDOW_SECONDS = 3600;
    public const MAX_OTP_ATTEMPTS = 5;
    public const OTP_TTL_SECONDS = 600;
    public const RESET_TOKEN_TTL_SECONDS = 600;
    public const RESEND_COOLDOWN_SECONDS = 60;

    public static function normalizeEmail(mixed $value): string
    {
        if (!is_string($value)) return '';
        $email = strtolower(trim($value));
        return strlen($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '';
    }

    public static function validChallengeId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{32}$/D', $value) === 1;
    }

    public static function rateAllowed(int $emailEvents, int $ipEvents): bool
    {
        return $emailEvents < self::EMAIL_LIMIT && $ipEvents < self::IP_LIMIT;
    }

    public static function cooldownAllowed(?int $secondsSinceLastRequest): bool
    {
        return $secondsSinceLastRequest === null || $secondsSinceLastRequest >= self::RESEND_COOLDOWN_SECONDS;
    }

    /** @return array{success:true,message:string,data:array{challenge_id:string,expires_in:int,retry_after:int}} */
    public static function requestResponse(string $challengeId): array
    {
        if (!self::validChallengeId($challengeId)) throw new InvalidArgumentException('Invalid internal challenge identifier.');
        return [
            'success' => true,
            'message' => 'If an account matches that address, recovery instructions have been sent.',
            'data' => ['challenge_id' => $challengeId, 'expires_in' => self::OTP_TTL_SECONDS, 'retry_after' => self::RESEND_COOLDOWN_SECONDS],
        ];
    }

    /** @param array<string,mixed> $row @return array{outcome:string,attempts:int} */
    public static function evaluateOtp(array $row, string $otp, int $now, callable $verify): array
    {
        $attempts = filter_var($row['attempts'] ?? null, FILTER_VALIDATE_INT);
        if ($attempts === false || $attempts < 0) return ['outcome' => 'invalid', 'attempts' => 0];
        if (!empty($row['consumed_at']) || !empty($row['verified_at'])) return ['outcome' => 'replay', 'attempts' => $attempts];
        $unexpired = array_key_exists('is_unexpired', $row)
            ? (bool) $row['is_unexpired']
            : (is_numeric($row['expires_at'] ?? null) && (int) $row['expires_at'] > $now);
        if (!$unexpired) return ['outcome' => 'expired', 'attempts' => $attempts];
        if ($attempts >= self::MAX_OTP_ATTEMPTS) return ['outcome' => 'locked', 'attempts' => $attempts];
        if ($otp === '' || !$verify($otp)) return ['outcome' => 'invalid', 'attempts' => $attempts + 1];
        return ['outcome' => 'verified', 'attempts' => $attempts];
    }

    public static function validNewPassword(string $password, string $confirmation): bool
    {
        return strlen($password) >= 8 && strlen($password) <= 4096 && hash_equals($password, $confirmation);
    }

    public static function validAccountRole(mixed $role): bool
    {
        return is_string($role) && in_array($role, ['resident', 'admin'], true);
    }
}

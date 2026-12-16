<?php
declare(strict_types=1);
require_once __DIR__.'/../helpers/credential_version.php';
require_once __DIR__.'/DemoAccountPolicy.php';

/** Preserve the existing account-scoped failed-login policy, before verification. */
final class LoginThrottleService
{
    public const MAX_FAILURES = 5;
    public const WINDOW_SECONDS = 900;
    public const LOCK_WAIT_SECONDS = 5;
    // Public dummy verifier for nonexistent accounts; it never represents an account.
    private const DUMMY_HASH = '$2y$10$SYEgKgYNzdW9IQyYHLweNu12nqD4nkMHKeIC0W7WRY90j8CE4zpqy';

    public static function normalizeAccount(mixed $value): string
    {
        if (!is_string($value) || DemoAccountPolicy::reserved($value)) return '';
        $email = strtolower(trim($value));
        // Match the registration email contract and the users.email column capacity.
        // Reject non-ASCII collation aliases instead of giving one account different locks.
        return strlen($email) <= 150 && !preg_match('/[^\x20-\x7e]/', $email)
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '';
    }

    public static function lockName(string $database, string $account): string
    {
        return 'oc_login_' . substr(hash('sha256', $database . "\0" . $account), 0, 55);
    }

    private static function transaction(PDO $pdo, callable $work): mixed
    {
        if (!$pdo->beginTransaction()) throw new RuntimeException('Could not reserve authentication attempt.');
        try {
            $result = $work();
            if (!$pdo->commit()) throw new RuntimeException('Authentication persistence was not confirmed.');
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                try { $pdo->rollBack(); } catch (Throwable $ignored) { error_log('[login] Rollback confirmation unavailable.'); }
            }
            throw $e;
        }
    }

    public static function authenticate(PDO $pdo, string $account, #[SensitiveParameter] string $password, callable $verify): array
    {
        if ($pdo->inTransaction() || self::normalizeAccount($account) !== $account || $account === '') {
            throw new RuntimeException('Invalid authentication context.');
        }
        $database = $pdo->query('SELECT DATABASE()')->fetchColumn();
        if (!is_string($database) || $database === '') throw new RuntimeException('Authentication storage is unavailable.');
        $name = self::lockName($database, $account);
        $lock = $pdo->prepare('SELECT GET_LOCK(:name,:wait)');
        $lock->bindValue(':name', $name); $lock->bindValue(':wait', self::LOCK_WAIT_SECONDS, PDO::PARAM_INT);
        $lock->execute();
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Authentication is busy.');
        try {
            // A committed reservation survives worker failure. The mutex protects the
            // whole decision until a wrong attempt is retained or a correct one clears it.
            $reservation = self::transaction($pdo, static function () use ($pdo, $account): array {
                $s = $pdo->prepare("INSERT INTO rate_limit_events(scope,subject_key,created_at) VALUES ('auth_login',:account,NOW())");
                $s->execute(['account' => $account]); $id = (int)$pdo->lastInsertId();
                $s = $pdo->prepare("SELECT COUNT(*) FROM rate_limit_events WHERE scope='auth_login'
                    AND subject_key=:account AND created_at >= DATE_SUB(NOW(),INTERVAL :window SECOND)");
                $s->bindValue(':account', $account);
                $s->bindValue(':window', self::WINDOW_SECONDS, PDO::PARAM_INT);
                $s->execute();
                $count = filter_var($s->fetchColumn(), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($count === false || $id < 1) throw new RuntimeException('Authentication reservation was not confirmed.');
                return ['id' => $id, 'allowed' => $count <= self::MAX_FAILURES];
            });
            if (!$reservation['allowed']) {
                // Denied requests remain recorded, matching the existing rolling window.
                return ['ok' => false, 'status' => 429, 'message' => 'Too many login attempts. Please wait and try again.'];
            }
            $s = $pdo->prepare('SELECT id,name,email,phone_number,password,role,profile_photo,verification_status,
                verification_updated_at,verification_notes,created_at'.CredentialVersion::projection($pdo).' FROM users WHERE email=:email LIMIT 1');
            $s->execute(['email' => $account]); $user = $s->fetch(PDO::FETCH_ASSOC);
            $matches = $verify($password, $user === false ? self::DUMMY_HASH : $user['password']);
            if (!$matches || $user === false) {
                return ['ok' => false, 'status' => 200, 'message' => 'Invalid email or password.'];
            }
            // The old flow clears failures for valid resident credentials (including
            // status-only access) and eligible administrators, but not suspended admins.
            if ($user['role'] === 'resident' || $user['verification_status'] !== 'suspended') {
                $s = $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='auth_login' AND subject_key=:account");
                $s->execute(['account' => $account]);
            } else {
                $s = $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='auth_login' AND subject_key=:account AND id=:id");
                $s->execute(['account' => $account, 'id' => $reservation['id']]);
            }
            unset($user['password']);
            return ['ok' => true, 'user' => $user];
        } finally {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(:name)');
            $release->execute(['name' => $name]);
            if ((int)$release->fetchColumn() !== 1) throw new RuntimeException('Authentication lock release was not confirmed.');
        }
    }
}

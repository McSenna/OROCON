<?php
declare(strict_types=1);
require_once __DIR__.'/LoginThrottleService.php';

final class PasswordChangeUnconfirmed extends RuntimeException {}

/** Existing failed-proof policy applied to the authenticated account's own action. */
final class PasswordChangeService
{
    private static function query(PDO $pdo,string $sql,array $args=[]): PDOStatement
    {
        $s=$pdo->prepare($sql);
        if (!$s || !$s->execute($args)) throw new RuntimeException('Password operation not acknowledged.');
        return $s;
    }
    private static function rollback(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            try { if (!$pdo->rollBack()) error_log('[password change] Rollback unavailable.'); }
            catch (Throwable $e) {error_log('[password change] Rollback unavailable.');}
        }
    }
    private static function result(bool $ok,int $status,string $message): array {return ['ok'=>$ok,'status'=>$status,'message'=>$message];}

    public static function change(PDO $pdo,int $user,#[SensitiveParameter] string $current,#[SensitiveParameter] string $next,?callable $verify=null): array
    {
        if ($user<1 || $pdo->inTransaction()) throw new RuntimeException('Invalid password operation context.');
        if ($current==='' || $next==='') return self::result(false,422,'Current password and new password are required.');
        if (strlen($next)<8) return self::result(false,422,'New password must be at least 8 characters.');
        if (hash_equals($current,$next)) return self::result(false,422,'New password must be different from the current password.');
        $verify??=static fn(#[SensitiveParameter] string $value,#[SensitiveParameter] string $hash): bool=>password_verify($value,$hash);
        $database=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($database==='') throw new RuntimeException('Authentication storage unavailable.');
        $name='oc_password_change_'.substr(hash('sha256',$database."\0".$user),0,44);
        $s=$pdo->prepare('SELECT GET_LOCK(:name,:wait)');
        $s->bindValue(':name',$name);$s->bindValue(':wait',LoginThrottleService::LOCK_WAIT_SECONDS,PDO::PARAM_INT);
        if (!$s->execute() || (int)$s->fetchColumn()!==1) throw new RuntimeException('Password operation is busy.');
        try {
            $versioned=CredentialVersion::available($pdo);
            // Durable reservation survives process failure before verification.
            if (!$pdo->beginTransaction()) throw new RuntimeException('Password reservation unavailable.');
            try {
                self::query($pdo,"INSERT INTO rate_limit_events(scope,subject_key,created_at) VALUES ('password_change',?,NOW())",[(string)$user]);
                $count=self::query($pdo,"SELECT COUNT(*) FROM rate_limit_events WHERE scope='password_change' AND subject_key=? AND created_at>=DATE_SUB(NOW(),INTERVAL ".LoginThrottleService::WINDOW_SECONDS.' SECOND)',[(string)$user])->fetchColumn();
                if (!is_numeric($count) || (int)$count<1 || !$pdo->commit()) throw new RuntimeException('Password reservation not confirmed.');
            } catch (Throwable $e) {self::rollback($pdo);throw $e;}
            if ((int)$count>LoginThrottleService::MAX_FAILURES) return self::result(false,429,'Too many password attempts. Please wait and try again.')+['retry_after'=>LoginThrottleService::WINDOW_SECONDS];

            if (!$pdo->beginTransaction()) throw new RuntimeException('Password update unavailable.');
            $changed=false;$committing=false;
            try {
                $row=self::query($pdo,'SELECT password,role,verification_status'.($versioned?',auth_version':'').' FROM users WHERE id=? FOR UPDATE',[$user])->fetch(PDO::FETCH_ASSOC);
                if (!$row) $result=self::result(false,404,'Account not found.');
                elseif ($row['verification_status']==='suspended' || ($row['role']==='resident' && $row['verification_status']!=='verified') || !in_array($row['role'],['resident','admin'],true)) $result=self::result(false,401,'Unauthorized session.');
                elseif (!$verify($current,$row['password'])) $result=self::result(false,401,'Current password is incorrect.');
                else {
                    if ($versioned && (CredentialVersion::normalize($row['auth_version'])===null || (string)$row['auth_version']===CredentialVersion::MAX)) throw new RuntimeException('Credential version exhausted.');
                    $hash=password_hash($next,PASSWORD_DEFAULT);
                    if (!is_string($hash) || $hash==='') throw new RuntimeException('Password hashing unavailable.');
                    $update=self::query($pdo,'UPDATE users SET password=:next'.($versioned?',auth_version=auth_version+1':'').' WHERE id=:id AND BINARY password=:previous'.($versioned?' AND auth_version<18446744073709551615':''), ['next'=>$hash,'id'=>$user,'previous'=>$row['password']]);
                    if ($update->rowCount()!==1) throw new RuntimeException('Password update was not confirmed.');
                    $changed=true;
                    // Serialize with existing OTP actor locks; retire challenges
                    // already issued at this commit, without claiming global epochs.
                    if ($row['role']==='admin') self::query($pdo,'UPDATE admin_login_otps SET used_at=CURRENT_TIMESTAMP WHERE user_id=? AND used_at IS NULL',[$user]);
                    self::query($pdo,"DELETE FROM rate_limit_events WHERE scope='password_change' AND subject_key=?",[(string)$user]);
                    $result=self::result(true,200,'Password updated. Sign in again.')+['global_revocation'=>$versioned];
                }
                $committing=true;
                if (!$pdo->commit()) throw new RuntimeException('Password completion not confirmed.');
                return $result;
            } catch (Throwable $e) {
                self::rollback($pdo);
                if ($changed && $committing) throw new PasswordChangeUnconfirmed('Password completion requires sign-in confirmation.');
                throw $e;
            }
        } finally {
            try {
                $release=self::query($pdo,'SELECT RELEASE_LOCK(?)',[$name]);
                if ((int)$release->fetchColumn()!==1) error_log('[password change] Lock release unavailable.');
            } catch (Throwable $e) {error_log('[password change] Lock release unavailable.');}
        }
    }
}

<?php
declare(strict_types=1);

require_once __DIR__.'/PasswordRecoveryPolicy.php';
require_once __DIR__.'/DemoAccountPolicy.php';
require_once __DIR__.'/../helpers/credential_version.php';

final class PasswordRecoveryUnconfirmed extends RuntimeException {}

/** Email OTP recovery shared by resident and administrator accounts. */
final class PasswordRecoveryService
{
    private static function query(PDO $pdo, string $sql, array $params=[]): PDOStatement
    {
        $statement=$pdo->prepare($sql);
        if (!$statement || !$statement->execute($params)) throw new RuntimeException('Password recovery storage operation failed.');
        return $statement;
    }

    private static function begin(PDO $pdo): void
    {
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) throw new RuntimeException('Password recovery transaction unavailable.');
    }

    private static function rollback(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            try { if (!$pdo->rollBack()) error_log('[password recovery] Rollback confirmation unavailable.'); }
            catch (Throwable $ignored) { error_log('[password recovery] Rollback confirmation unavailable.'); }
        }
    }

    private static function commit(PDO $pdo, bool $changed): void
    {
        if (!$pdo->commit()) {
            if ($changed) throw new PasswordRecoveryUnconfirmed('Password reset commit was not acknowledged.');
            throw new RuntimeException('Password recovery operation was not acknowledged.');
        }
    }

    private static function lockName(string $kind, string $key): string
    {
        return 'oc_pwreset_'.$kind.'_'.substr(hash('sha256',$key),0,40);
    }

    private static function acquire(PDO $pdo, string $name): void
    {
        $s=$pdo->prepare('SELECT GET_LOCK(?,5)');
        if (!$s || !$s->execute([$name]) || (int)$s->fetchColumn()!==1) throw new RuntimeException('Password recovery is busy.');
    }

    private static function release(PDO $pdo, string $name): void
    {
        try {
            $s=$pdo->prepare('SELECT RELEASE_LOCK(?)');
            if (!$s || !$s->execute([$name]) || (int)$s->fetchColumn()!==1) error_log('[password recovery] Lock release unavailable.');
        } catch (Throwable $ignored) { error_log('[password recovery] Lock release unavailable.'); }
    }

    private static function requireSchema(PDO $pdo): void
    {
        if (!CredentialVersion::available($pdo)) throw new RuntimeException('Apply the credential-version migration before enabling password recovery.');
    }

    /**
     * Public result is identical for known, unknown and throttled addresses.
     * The sender receives null for an unknown account and must send only generic
     * instructions; tests inject an inert sender.
     * @return array{success:bool,message:string,data:array,status:int}
     */
    public static function request(PDO $pdo, mixed $emailInput, string $remoteAddress, callable $deliver): array
    {
        // No OTP, database access or delivery for the reserved demo namespace.
        if (DemoAccountPolicy::reserved($emailInput)) return PasswordRecoveryPolicy::requestResponse(bin2hex(random_bytes(16)))+['status'=>202];
        self::requireSchema($pdo);
        $email=PasswordRecoveryPolicy::normalizeEmail($emailInput);
        if ($email==='') return ['success'=>false,'message'=>'Enter a valid email address.','data'=>[],'status'=>422];
        $emailKey=hash('sha256',$email);
        $ipKey=hash('sha256',$remoteAddress!==''?$remoteAddress:'unknown');
        $challengeId=bin2hex(random_bytes(16));
        $code=(string)random_int(0,999999);
        $code=str_pad($code,6,'0',STR_PAD_LEFT);
        $hash=password_hash($challengeId.':'.$code,PASSWORD_DEFAULT);
        if (!is_string($hash) || $hash==='') throw new RuntimeException('Password recovery verifier unavailable.');
        $emailLock=self::lockName('email',$emailKey);$ipLock=self::lockName('ip',$ipKey);
        self::acquire($pdo,$emailLock);
        try {
            self::acquire($pdo,$ipLock);
            try {
                self::begin($pdo);$changed=false;$eligible=false;$deliveryAddress=$email;
                try {
                    $s=self::query($pdo,"SELECT COUNT(*) FROM rate_limit_events WHERE scope='password_reset_email' AND subject_key=? AND created_at>=DATE_SUB(NOW(),INTERVAL ".PasswordRecoveryPolicy::EMAIL_WINDOW_SECONDS.' SECOND)',[$emailKey]);
                    $emailEvents=(int)$s->fetchColumn();
                    $s=self::query($pdo,"SELECT COUNT(*) FROM rate_limit_events WHERE scope='password_reset_ip' AND subject_key=? AND created_at>=DATE_SUB(NOW(),INTERVAL ".PasswordRecoveryPolicy::IP_WINDOW_SECONDS.' SECOND)',[$ipKey]);
                    $ipEvents=(int)$s->fetchColumn();
                    $s=self::query($pdo,"SELECT TIMESTAMPDIFF(SECOND,MAX(created_at),NOW()) FROM rate_limit_events WHERE scope='password_reset_email' AND subject_key=?",[$emailKey]);
                    $last=$s->fetchColumn();$cooldown=is_numeric($last)?(int)$last:null;
                    if (!PasswordRecoveryPolicy::rateAllowed($emailEvents,$ipEvents) || !PasswordRecoveryPolicy::cooldownAllowed($cooldown)) {
                        self::commit($pdo,false);
                        return PasswordRecoveryPolicy::requestResponse($challengeId)+['status'=>202];
                    }
                    self::query($pdo,"INSERT INTO rate_limit_events(scope,subject_key,created_at) VALUES ('password_reset_email',?,NOW()),('password_reset_ip',?,NOW())",[$emailKey,$ipKey]);
                    $account=self::query($pdo,"SELECT id,email,role FROM users WHERE email=? AND role IN ('resident','admin') LIMIT 1",[$email])->fetch(PDO::FETCH_ASSOC);
                    $userId=is_array($account)?(int)$account['id']:null;
                    if ($userId!==null && !PasswordRecoveryPolicy::validAccountRole($account['role']??null)) $userId=null;
                    if (is_array($account) && $userId!==null) $deliveryAddress=(string)$account['email'];
                    self::query($pdo,'UPDATE password_reset_otps SET consumed_at=CURRENT_TIMESTAMP,reset_token_hash=NULL WHERE email_key=? AND consumed_at IS NULL',[$emailKey]);
                    $insert=self::query($pdo,'INSERT INTO password_reset_otps(id,user_id,email_key,otp_hash,expires_at) VALUES (?,?,?,?,DATE_ADD(NOW(),INTERVAL '.PasswordRecoveryPolicy::OTP_TTL_SECONDS.' SECOND))',[$challengeId,$userId,$emailKey,$hash]);
                    if ($insert->rowCount()!==1) throw new RuntimeException('Password recovery challenge was not recorded.');
                    self::query($pdo,'INSERT INTO password_recovery_audit(user_id,email_key,event_type) VALUES (?,? ,\'requested\')',[$userId,$emailKey]);
                    $eligible=$userId!==null;$changed=true;
                    self::commit($pdo,$changed);
                } catch (Throwable $e) { self::rollback($pdo); throw $e; }
            } finally { self::release($pdo,$ipLock); }
        } finally { self::release($pdo,$emailLock); }

        // Delivery is outside the database transaction. A failure revokes the
        // challenge; the public response remains generic either way.
        try {
            $sent=$deliver($deliveryAddress,$eligible?$code:null);
            if ($eligible && $sent!==true) self::revoke($pdo,$challengeId);
        } catch (Throwable $ignored) {
            if ($eligible) self::revoke($pdo,$challengeId);
            error_log('[password recovery] Delivery unavailable.');
        }
        return PasswordRecoveryPolicy::requestResponse($challengeId)+['status'=>202];
    }

    private static function revoke(PDO $pdo,string $challengeId): void
    {
        try { self::query($pdo,'UPDATE password_reset_otps SET consumed_at=CURRENT_TIMESTAMP,reset_token_hash=NULL WHERE id=? AND consumed_at IS NULL',[$challengeId]); }
        catch (Throwable $ignored) { error_log('[password recovery] Delivery failure could not retire challenge.'); }
    }

    /** @return array{success:bool,message:string,data:array,status:int} */
    public static function verify(PDO $pdo,mixed $challengeInput,mixed $otpInput): array
    {
        self::requireSchema($pdo);
        if (!PasswordRecoveryPolicy::validChallengeId($challengeInput) || !is_string($otpInput) || preg_match('/^\d{6}$/D',$otpInput)!==1) return ['success'=>false,'message'=>'The recovery code is invalid or expired. Request a new code.','data'=>[],'status'=>422];
        $challengeId=$challengeInput;$resetToken=bin2hex(random_bytes(32));$tokenHash=hash('sha256',$resetToken);
        self::begin($pdo);$changed=false;
        try {
            $row=self::query($pdo,'SELECT id,user_id,otp_hash,attempts,verified_at,consumed_at,(expires_at>CURRENT_TIMESTAMP) AS is_unexpired FROM password_reset_otps WHERE id=? LIMIT 1 FOR UPDATE',[$challengeId])->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || empty($row['user_id'])) {
                self::commit($pdo,false);
                return ['success'=>false,'message'=>'The recovery code is invalid or expired. Request a new code.','data'=>[],'status'=>422];
            }
            $decision=PasswordRecoveryPolicy::evaluateOtp($row,$otpInput,0,static fn(string $candidate):bool=>password_verify($challengeId.':'.$candidate,(string)$row['otp_hash']));
            if ($decision['outcome']!=='verified') {
                if ($decision['outcome']==='invalid') {
                    $attempts=$decision['attempts'];
                    $s=self::query($pdo,'UPDATE password_reset_otps SET attempts=?,consumed_at=IF(? >= '.PasswordRecoveryPolicy::MAX_OTP_ATTEMPTS.',CURRENT_TIMESTAMP,consumed_at) WHERE id=? AND verified_at IS NULL AND consumed_at IS NULL',[$attempts,$attempts,$challengeId]);
                    if ($s->rowCount()!==1) throw new RuntimeException('Password recovery attempt was not recorded.');
                    $changed=true;
                }
                self::commit($pdo,$changed);
                return ['success'=>false,'message'=>'The recovery code is invalid or expired. Request a new code.','data'=>[],'status'=>422];
            }
            $s=self::query($pdo,'UPDATE password_reset_otps SET verified_at=CURRENT_TIMESTAMP,reset_token_hash=?,reset_expires_at=DATE_ADD(NOW(),INTERVAL '.PasswordRecoveryPolicy::RESET_TOKEN_TTL_SECONDS.' SECOND) WHERE id=? AND verified_at IS NULL AND consumed_at IS NULL AND expires_at>CURRENT_TIMESTAMP',[$tokenHash,$challengeId]);
            if ($s->rowCount()!==1) throw new RuntimeException('Password recovery verification was not recorded.');
            $changed=true;self::commit($pdo,$changed);
            return ['success'=>true,'message'=>'Recovery code verified. Choose a new password.','data'=>['reset_token'=>$resetToken],'status'=>200];
        } catch (Throwable $e) { self::rollback($pdo); throw $e; }
    }

    /** @return array{success:bool,message:string,data:array,status:int} */
    public static function complete(PDO $pdo,mixed $challengeInput,mixed $tokenInput,mixed $passwordInput,mixed $confirmationInput): array
    {
        if (!PasswordRecoveryPolicy::validChallengeId($challengeInput) || !is_string($tokenInput) || preg_match('/^[a-f0-9]{64}$/D',$tokenInput)!==1
            || !is_string($passwordInput) || !is_string($confirmationInput)
            || !PasswordRecoveryPolicy::validNewPassword($passwordInput,$confirmationInput)) {
            return ['success'=>false,'message'=>'Enter matching passwords with at least 8 characters.','data'=>[],'status'=>422];
        }
        self::requireSchema($pdo);
        $passwordHash=password_hash($passwordInput,PASSWORD_DEFAULT);
        if (!is_string($passwordHash) || $passwordHash==='') throw new RuntimeException('Password hashing unavailable.');
        $challengeId=$challengeInput;$tokenHash=hash('sha256',$tokenInput);
        $lock=self::lockName('challenge',$challengeId);self::acquire($pdo,$lock);
        $changed=false;$commitStarted=false;
        try {
            self::begin($pdo);
            $challenge=self::query($pdo,'SELECT user_id,reset_token_hash,verified_at,consumed_at,(reset_expires_at>CURRENT_TIMESTAMP) AS token_unexpired FROM password_reset_otps WHERE id=? LIMIT 1 FOR UPDATE',[$challengeId])->fetch(PDO::FETCH_ASSOC);
            if (!is_array($challenge) || empty($challenge['user_id']) || empty($challenge['verified_at']) || !empty($challenge['consumed_at']) || empty($challenge['token_unexpired'])
                || !is_string($challenge['reset_token_hash']) || !hash_equals($challenge['reset_token_hash'],$tokenHash)) {
                self::commit($pdo,false);
                return ['success'=>false,'message'=>'The recovery session is invalid or expired. Request a new code.','data'=>[],'status'=>422];
            }
            $user=self::query($pdo,'SELECT id,role,auth_version FROM users WHERE id=? LIMIT 1 FOR UPDATE',[(int)$challenge['user_id']])->fetch(PDO::FETCH_ASSOC);
            if (!is_array($user) || !PasswordRecoveryPolicy::validAccountRole($user['role']??null)) {
                self::commit($pdo,false);
                return ['success'=>false,'message'=>'The recovery session is invalid or expired. Request a new code.','data'=>[],'status'=>422];
            }
            $version=CredentialVersion::normalize($user['auth_version']??null);
            if ($version===null || $version===CredentialVersion::MAX) throw new RuntimeException('Credential version cannot be advanced.');
            $update=self::query($pdo,'UPDATE users SET password=?,auth_version=auth_version+1 WHERE id=? AND auth_version<'.CredentialVersion::MAX,[$passwordHash,(int)$user['id']]);
            if ($update->rowCount()!==1) throw new RuntimeException('Password update was not confirmed.');
            $changed=true;
            if ($user['role']==='admin') self::query($pdo,'UPDATE admin_login_otps SET used_at=CURRENT_TIMESTAMP WHERE user_id=? AND used_at IS NULL',[(int)$user['id']]);
            $consume=self::query($pdo,'UPDATE password_reset_otps SET consumed_at=CURRENT_TIMESTAMP,reset_token_hash=NULL WHERE id=? AND consumed_at IS NULL AND verified_at IS NOT NULL',[$challengeId]);
            if ($consume->rowCount()!==1) throw new RuntimeException('Recovery token consumption was not confirmed.');
            self::query($pdo,'INSERT INTO password_recovery_audit(user_id,email_key,event_type) SELECT user_id,email_key,\'completed\' FROM password_reset_otps WHERE id=?',[$challengeId]);
            $commitStarted=true;self::commit($pdo,true);
            return ['success'=>true,'message'=>'Password updated. Sign in with your new password.','data'=>['role'=>$user['role']],'status'=>200];
        } catch (Throwable $e) {
            self::rollback($pdo);
            if ($changed && $commitStarted) throw new PasswordRecoveryUnconfirmed('Password reset outcome requires sign-in confirmation.');
            throw $e;
        } finally { self::release($pdo,$lock); }
    }
}

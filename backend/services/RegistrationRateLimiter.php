<?php
declare(strict_types=1);
require_once __DIR__.'/SusRegistrationPolicy.php';

/** Registration-only accepted-event accounting. Other limiter consumers are unchanged. */
final class RegistrationRateLimiter
{
    public static function check(PDO $pdo, string $email, string $ipKey, string $operation): array
    {
        $unavailable=['ok'=>false,'status'=>503,'retry_after'=>5,'error'=>'Registration protection is temporarily unavailable. Please try again shortly.'];
        if ($pdo->inTransaction() || !in_array($operation,['otp','submit'],true) || !filter_var($email,FILTER_VALIDATE_EMAIL)) return $unavailable;
        $locks=[];$begun=false;
        try {
            $database=$pdo->query('SELECT DATABASE()')->fetchColumn();
            if (!is_string($database) || $database==='') return $unavailable;
            $ipScope=$operation==='otp'?'registration_otp_ip_v2':'registration_submit_ip_v2';
            $initialPolicy=SusRegistrationPolicy::status();
            // Both IP operations serialize on one short mutex. Email adds a
            // second mutex for equal recipients arriving through different IPs.
            $names=['ocreg:'.hash('sha256',$database.'|ip|'.$ipKey),'ocreg:'.hash('sha256',$database.'|email|'.$email)];
            if ($initialPolicy['active']) $names[]='ocreg:'.hash('sha256',$database.'|sus-global');
            $names=array_map(static fn($n)=>substr($n,0,64),$names);sort($names);
            foreach ($names as $name) {
                $s=$pdo->prepare('SELECT GET_LOCK(:name,2)');
                if (!$s->execute(['name'=>$name]) || (string)$s->fetchColumn()!=='1') return $unavailable;
                $locks[]=$name;
            }
            if (!$pdo->beginTransaction()) return $unavailable;
            $begun=true;
            // Re-read after any mutex wait. A warm process or queued request
            // must not retain a policy that expired while waiting for the lock.
            $policy=SusRegistrationPolicy::status();
            // An ON transition while waiting cannot add unprotected global
            // admissions. This one request retains normal limits instead.
            if ($policy['active'] && !$initialPolicy['active']) $policy=SusRegistrationPolicy::evaluate(null,time());
            $buckets=[[$ipScope,'registration_submit',$ipKey,$policy['ip_limit'],3600],['registration_email_v2','registration_email',$email,5,900]];
            if ($policy['active']) $buckets[]=['registration_sus_global_v2','registration_sus_global_v2','all',SusRegistrationPolicy::SUS_GLOBAL_LIMIT,3600];
            $retry=0;
            foreach ($buckets as [$scope,$legacy,$subject,$limit,$window]) {
                // Current locking read, not an old REPEATABLE READ snapshot.
                // Retain and count legacy live history; never reset it on activation.
                $s=$pdo->prepare('SELECT TIMESTAMPDIFF(SECOND,NOW(),DATE_ADD(created_at,INTERVAL :window SECOND)) AS remaining FROM rate_limit_events WHERE scope IN (:scope,:legacy) AND subject_key=:subject AND created_at >= DATE_SUB(NOW(),INTERVAL :lookback SECOND) ORDER BY created_at,id LIMIT 1000 FOR UPDATE');
                if (!$s->execute(['window'=>$window,'scope'=>$scope,'legacy'=>$legacy,'subject'=>$subject,'lookback'=>$window])) throw new RuntimeException('Rate read failed.');
                $remaining=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
                if (count($remaining)>=$limit) $retry=max($retry,min($window,max(1,$remaining[count($remaining)-$limit]+1)));
            }
            if ($retry>0) {
                if (!$pdo->rollBack()) throw new RuntimeException('Rate rollback unconfirmed.');
                $begun=false;
                return ['ok'=>false,'status'=>429,'retry_after'=>$retry,'error'=>'Too many registration attempts. Please wait '.$retry.' seconds and try again.'];
            }
            $writes=[[$ipScope,$ipKey],['registration_email_v2',$email]];
            if ($policy['active']) $writes[]=['registration_sus_global_v2','all'];
            foreach ($writes as [$scope,$subject]) {
                $s=$pdo->prepare('INSERT INTO rate_limit_events (scope,subject_key,created_at) VALUES (:scope,:subject,NOW())');
                if (!$s->execute(['scope'=>$scope,'subject'=>$subject])) throw new RuntimeException('Rate write failed.');
            }
            if (!$pdo->commit()) throw new RuntimeException('Rate commit unconfirmed.');
            $begun=false;
            // Housekeeping runs AFTER quota commit, with no live bucket row
            // locks. Never turn a committed admission into a false storage
            // denial because expired-event collection failed. No legacy/live
            // events, account, OTP, audit or unrelated scopes are deleted.
            try {
                $s=$pdo->prepare("DELETE FROM rate_limit_events WHERE scope IN ('registration_otp_ip_v2','registration_submit_ip_v2','registration_email_v2','registration_sus_global_v2') AND created_at < DATE_SUB(NOW(),INTERVAL 3600 SECOND) LIMIT 100");
                if (!$s->execute()) throw new RuntimeException('Rate expiry failed.');
            } catch (Throwable) { error_log('[registration_rate] Expired-event collection unavailable.'); }
            if ($policy['active']) error_log('[registration_rate] SUS window='.$policy['window_id'].' operation='.$operation.' admitted.');
            return ['ok'=>true,'status'=>200,'retry_after'=>0];
        } catch (Throwable) {
            error_log('[registration_rate] Storage operation failed.');
            return $unavailable;
        } finally {
            if ($begun && $pdo->inTransaction()) { try { $pdo->rollBack(); } catch (Throwable) {} }
            foreach (array_reverse($locks) as $name) {
                try { $s=$pdo->prepare('SELECT RELEASE_LOCK(:name)');$s->execute(['name'=>$name]); } catch (Throwable) {}
            }
        }
    }
}

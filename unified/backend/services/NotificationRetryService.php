<?php
declare(strict_types=1);

final class NotificationRetryException extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus=409, public readonly array $details=[]) { parent::__construct($message); }
}

/** Known-outcome retry guards. This is not a durable delivery claim/outbox. */
final class NotificationRetryService
{
    private static function row(PDO $pdo,int $id): array
    {
        $s=$pdo->prepare('SELECT * FROM notification_logs WHERE id=:id LIMIT 1');
        $s->execute([':id'=>$id]); $row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new NotificationRetryException('Notification history is missing. Retry refused.',404);
        return $row;
    }

    private static function root(PDO $pdo,int $id): int
    {
        $visited=[];
        for ($depth=0;$depth<100;$depth++) {
            if (isset($visited[$id])) throw new NotificationRetryException('Notification history is inconsistent. Retry refused.');
            $visited[$id]=true; $row=self::row($pdo,$id);
            $parent=(int)($row['retry_of_id']??0);
            if ($parent<1) return (int)$row['id'];
            $id=$parent;
        }
        throw new NotificationRetryException('Notification history exceeds the supported traversal. Retry refused.');
    }

    private static function chain(PDO $pdo,int $root): array
    {
        $rows=[$root=>self::row($pdo,$root)]; $frontier=[$root];
        while ($frontier!==[]) {
            $id=array_shift($frontier);
            $s=$pdo->prepare('SELECT * FROM notification_logs WHERE retry_of_id=:id ORDER BY id');
            $s->execute([':id'=>$id]);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $child=(int)$row['id'];
                if (isset($rows[$child]) || count($rows)>=1000) throw new NotificationRetryException('Notification history is inconsistent. Retry refused.');
                $rows[$child]=$row; $frontier[]=$child;
            }
        }
        return $rows;
    }

    /** @param callable(array,int,int):bool $deliver */
    public static function run(PDO $pdo,int $id,callable $deliver): array
    {
        if ($pdo->inTransaction()) throw new NotificationRetryException('Retry cannot run inside another transaction.',503);
        // Synthetic ledger cutover: the legacy boolean adapters must not bypass
        // durable claims. Synthetic delivery is CLI-only with inert transports.
        $target=$pdo->query('SELECT DATABASE() AS db,@@port AS port')->fetch(PDO::FETCH_ASSOC);
        if ($target['db']==='oroconnect_func_test' && (int)$target['port']===3307) {
            throw new NotificationRetryException('Synthetic ledger delivery requires the isolated inert dispatcher; legacy retry refused.',503,['review_required'=>true]);
        }
        $root=self::root($pdo,$id);
        $database=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        $lock='oc:notification-retry:' . substr(hash('sha256',$database . ':' . $root),0,40);
        $s=$pdo->prepare('SELECT GET_LOCK(:name,0)'); $s->execute([':name'=>$lock]);
        if ((int)$s->fetchColumn()!==1) throw new NotificationRetryException('A retry for this notification is already in progress.',409,['retry_in_progress'=>true]);
        try {
            if (self::root($pdo,$id)!==$root) throw new NotificationRetryException('Notification history changed. Retry refused.');
            $rows=self::chain($pdo,$root); $row=$rows[$id]??null;
            if (!$row) throw new NotificationRetryException('Notification history changed. Retry refused.');
            if ($row['status']!=='failed') throw new NotificationRetryException('Only failed notifications can be retried.');
            foreach ($rows as $item) {
                if ($item['status']==='success') throw new NotificationRetryException('This notification already has a successful delivery. Retry refused.',409,['already_delivered'=>true]);
            }
            foreach ($rows as $item) {
                if ((int)($item['retry_of_id']??0)===$id) throw new NotificationRetryException('This notification already has a retry. Review its latest child attempt.',409,['retry_exists'=>true,'next_notification_id'=>(int)$item['id']]);
            }
            $maximum=(int)($row['max_retries']??3);
            if ($maximum<0) $maximum=3;
            $current=(int)($row['retry_count']??0);
            // Keep the existing stored per-attempt ceiling; do not infer new
            // semantics for historical forks or mismatched counters/limits.
            $children=[];
            foreach ($rows as $item) {
                $parent=(int)($item['retry_of_id']??0);
                if ($parent<1) continue;
                if (!isset($rows[$parent]) || isset($children[$parent])
                    || (int)$item['retry_count']!==(int)$rows[$parent]['retry_count']+1
                    || (int)$item['max_retries']!==(int)$rows[$parent]['max_retries']) {
                    throw new NotificationRetryException('Notification retry history requires administrator review. Retry refused.');
                }
                $children[$parent]=true;
            }
            if ($current<0 || $current>=$maximum || in_array($row['template_type']??'', ['admin_login_otp','registration_email_otp'],true)) {
                throw new NotificationRetryException('Maximum retry attempts reached or notification is non-retryable.',409,['retry_exhausted'=>true]);
            }
            if (!in_array($row['type'],['email','sms'],true) || trim((string)$row['recipient'])==='') throw new NotificationRetryException('Notification delivery details are invalid.',422);
            $next=$current+1;
            // GET_LOCK is connection scoped; no database transaction spans
            // the provider. Existing transport methods still own audit writes.
            $ok=$deliver($row,$next,$maximum);
            $s=$pdo->prepare('SELECT status,retry_count,max_retries FROM notification_logs WHERE retry_of_id=:id');
            $s->execute([':id'=>$id]); $audit=$s->fetchAll(PDO::FETCH_ASSOC);
            if ($pdo->inTransaction() || count($audit)!==1 || $audit[0]['status']!==($ok?'success':'failed')
                || (int)$audit[0]['retry_count']!==$next || (int)$audit[0]['max_retries']!==$maximum) {
                throw new NotificationRetryException('Retry outcome was not durably recorded. Review delivery before any further retry.',503,['audit_persistence_failed'=>true,'review_required'=>true]);
            }
            return ['delivered'=>$ok,'retried_from_id'=>$id];
        } finally {
            // jsonResponse exits PHP, so callers must respond only after run()
            // returns/throws and this connection-scoped lock has been released.
            try {
                $release=$pdo->prepare('SELECT RELEASE_LOCK(:name)');
                if (!$release->execute([':name'=>$lock]) || (int)$release->fetchColumn()!==1) error_log('Notification retry lock release could not be confirmed.');
            }
            catch (Throwable $e) { error_log('Notification retry lock release could not be confirmed.'); }
        }
    }
}

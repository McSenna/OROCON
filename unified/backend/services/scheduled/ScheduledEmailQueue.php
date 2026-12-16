<?php
declare(strict_types=1);
require_once __DIR__.'/../ScheduledNotificationInput.php';
require_once __DIR__.'/../ScheduledNotificationTime.php';

/** Supplied by a reviewed runtime composition. No default production grant. */
interface ScheduledEmailAuthorization
{
    public function requireAdministrator(PDO $db,int $actor): void;
    public function requireWorker(PDO $db): void;
    public function requireOriginator(PDO $db,int $actor): void;
    public function now(): DateTimeImmutable;
}

/** SMTP acceptance is not proof of receipt. An uncertain result is never retried. */
interface ScheduledEmailTransport
{
    public function send(string $recipient,string $subject,string $html): string;
}

final class ScheduledEmailQueueException extends RuntimeException {}
final class ScheduledEmailOriginatorDenied extends RuntimeException {}

/**
 * Durable queue engine, not a worker entry point or a production activation.
 * Only create() enrolls NEW email records. Historical schedules are never scanned
 * or backfilled. The original schedule row and its claim are committed together.
 * A committed dispatching state suppresses resends even if a process disappears.
 */
final class ScheduledEmailQueue
{
    private string $driver;
    public function __construct(private PDO $db,private ScheduledEmailAuthorization $authorization)
    {
        $this->driver=(string)$db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($this->driver==='sqlite') {
            foreach ($db->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if ($row['file']!=='') throw new ScheduledEmailQueueException('Only in-memory SQLite fixtures are supported.');
            }
        } elseif ($this->driver!=='mysql') throw new ScheduledEmailQueueException('Unsupported queue database.');
        $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        if ($this->driver==='mysql') $db->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    }
    private function query(string $sql,array $values=[]): PDOStatement
    {
        $statement=$this->db->prepare($sql);
        if (!$statement || !$statement->execute($values)) throw new ScheduledEmailQueueException('Queue persistence unconfirmed.');
        return $statement;
    }
    private function transaction(callable $work): mixed
    {
        if ($this->db->inTransaction()) throw new ScheduledEmailQueueException('Queue operation must own its transaction.');
        if (!$this->db->beginTransaction()) throw new ScheduledEmailQueueException('Queue begin unconfirmed.');
        try {
            $value=$work();
            if (!$this->db->commit()) throw new ScheduledEmailQueueException('Queue commit unconfirmed.');
            return $value;
        } catch (Throwable $error) {
            if ($this->db->inTransaction() && !$this->db->rollBack()) throw new ScheduledEmailQueueException('Queue rollback unconfirmed.',0,$error);
            throw $error;
        }
    }
    private function now(): string
    {
        return $this->authorization->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
    private function suffix(): string { return $this->driver==='mysql'?' FOR UPDATE':''; }
    private static function digest(array $row): string
    {
        $bound=[];
        foreach (['user_id','type','recipient','payload_json','template_type','scheduled_for'] as $field) $bound[$field]=(string)($row[$field]??'');
        return hash('sha256',json_encode($bound,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
    private function audit(int $actor,int $schedule,string $decision): void
    {
        $this->query('INSERT INTO admin_action_audit_logs(action_type,actor_user_id,target_user_id,metadata_json) VALUES (?,?,NULL,?)',
            ['scheduled_email_queue',$actor,json_encode(['schedule_id'=>$schedule,'decision'=>$decision],JSON_THROW_ON_ERROR)]);
    }
    /** Called only by a future admitted HTTP composition; currently not routed. */
    public function create(int $actor,array $input,string $requestKey): array
    {
        $this->authorization->requireAdministrator($this->db,$actor);
        if (!preg_match('/^[a-f0-9]{64}$/D',$requestKey)) throw new InvalidArgumentException('A schedule request key is required.');
        $fields=ScheduledNotificationInput::validate($input);
        if ($fields['type']!=='email') throw new InvalidArgumentException('Scheduled SMS delivery is not implemented.');
        // Hash the exact validated request before the clock check so an already
        // committed same-key request can reconcile after its due time has passed.
        $requestHash=hash('sha256',json_encode($fields,JSON_THROW_ON_ERROR));
        return $this->transaction(function()use($actor,$fields,$requestKey,$requestHash):array {
            $this->authorization->requireAdministrator($this->db,$actor);
            $old=$this->query('SELECT schedule_id,request_sha256,state FROM scheduled_email_dispatches WHERE requested_by=? AND request_key=?'.$this->suffix(),[$actor,$requestKey])->fetch(PDO::FETCH_ASSOC);
            if ($old) {
                if (!hash_equals($old['request_sha256'],$requestHash)) throw new ScheduledEmailQueueException('Request key was already used for a different schedule.');
                return ['id'=>(int)$old['schedule_id'],'dispatch_state'=>$old['state'],'replayed'=>true];
            }
            $time=ScheduledNotificationTime::parse($fields['scheduled_for'],$this->authorization->now());
            $payload=json_encode(['subject'=>$fields['subject'],'body_html'=>nl2br(htmlspecialchars($fields['message'],ENT_QUOTES,'UTF-8'))],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            $this->query("INSERT INTO scheduled_notifications(user_id,type,recipient,payload_json,template_type,scheduled_for,status) VALUES (?,'email',?,?,?,?,'pending')",
                [$actor,$fields['recipient'],$payload,$fields['template_type']?:null,$time->format('Y-m-d H:i:s')]);
            $id=(int)$this->db->lastInsertId();
            $row=$this->query('SELECT user_id,type,recipient,payload_json,template_type,scheduled_for FROM scheduled_notifications WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new ScheduledEmailQueueException('New schedule could not be read back.');
            $this->query("INSERT INTO scheduled_email_dispatches(schedule_id,requested_by,request_key,request_sha256,payload_sha256,due_at_utc,state,updated_at_utc) VALUES (?,?,?,?,?,?,'pending',?)",
                [$id,$actor,$requestKey,$requestHash,self::digest($row),$time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),$this->now()]);
            $this->audit($actor,$id,'enrolled_new_email');
            return ['id'=>$id,'dispatch_state'=>'pending','replayed'=>false];
        });
    }
    /** IDs only; no personal fields are returned to an operator or log. */
    public function due(int $limit=5): array
    {
        $this->authorization->requireWorker($this->db);
        if ($limit<1 || $limit>20) throw new InvalidArgumentException('Queue batch must contain 1 to 20 records.');
        return array_map('intval',$this->query("SELECT schedule_id FROM scheduled_email_dispatches WHERE state='pending' AND due_at_utc<=? ORDER BY due_at_utc,schedule_id LIMIT ".$limit,[$this->now()])->fetchAll(PDO::FETCH_COLUMN));
    }
    /** Admitted administrators see state metadata, never recipient/body/claim tokens. */
    public function states(int $actor,int $afterId=0,int $limit=50): array
    {
        $this->authorization->requireAdministrator($this->db,$actor);
        if ($afterId<0 || $limit<1 || $limit>100) throw new InvalidArgumentException('Invalid queue page.');
        $rows=$this->query('SELECT schedule_id,state,due_at_utc,started_at_utc,updated_at_utc,completed_at_utc FROM scheduled_email_dispatches WHERE schedule_id>? ORDER BY schedule_id LIMIT '.$limit,[$afterId])->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static function(array $row):array {
            $state=$row['state'];
            if (!in_array($state,['pending','dispatching','accepted','rejected','unknown','cancelled'],true)) throw new ScheduledEmailQueueException('Queue state unconfirmed.');
            return ['id'=>(int)$row['schedule_id'],'dispatch_state'=>$state,
                'due_at_utc'=>$row['due_at_utc'],'started_at_utc'=>$row['started_at_utc'],
                'updated_at_utc'=>$row['updated_at_utc'],'completed_at_utc'=>$row['completed_at_utc'],
                'can_cancel'=>$state==='pending','delivery_confirmed'=>false,
                'automatic_retry_available'=>false];
        },$rows);
    }
    /** Cancel only an unclaimed enrolled record; never requeue an uncertain handoff. */
    public function cancel(int $actor,int $id): array
    {
        $this->authorization->requireAdministrator($this->db,$actor);
        if ($id<1) throw new InvalidArgumentException('Invalid schedule reference.');
        return $this->transaction(function()use($actor,$id):array {
            $this->authorization->requireAdministrator($this->db,$actor);
            // Match dispatch's lock order so cancellation cannot race a reservation.
            $row=$this->query('SELECT state FROM scheduled_email_dispatches WHERE schedule_id=?'.$this->suffix(),[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new ScheduledEmailQueueException('Schedule is not enrolled for delivery.');
            if ($row['state']==='cancelled') return ['id'=>$id,'dispatch_state'=>'cancelled','replayed'=>true];
            if ($row['state']!=='pending') throw new ScheduledEmailQueueException('A reserved or completed handoff cannot be cancelled or retried.');
            $source=$this->query('SELECT status FROM scheduled_notifications WHERE id=?'.$this->suffix(),[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$source || $source['status']!=='pending') throw new ScheduledEmailQueueException('Source schedule is not pending.');
            $this->query("UPDATE scheduled_email_dispatches SET state='cancelled',updated_at_utc=?,completed_at_utc=? WHERE schedule_id=?",[$this->now(),$this->now(),$id]);
            $this->query("UPDATE scheduled_notifications SET status='cancelled' WHERE id=?",[$id]);
            $this->audit($actor,$id,'cancelled_before_reservation');
            return ['id'=>$id,'dispatch_state'=>'cancelled','replayed'=>false];
        });
    }
    public function dispatch(int $id,ScheduledEmailTransport $transport): array
    {
        $this->authorization->requireWorker($this->db);
        if ($id<1) throw new InvalidArgumentException('Invalid schedule reference.');
        $claim=$this->transaction(function()use($id):array {
            $this->authorization->requireWorker($this->db);
            $attempt=$this->query('SELECT * FROM scheduled_email_dispatches WHERE schedule_id=?'.$this->suffix(),[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$attempt) throw new ScheduledEmailQueueException('Schedule is not enrolled for delivery.');
            if ($attempt['state']!=='pending') return ['state'=>$attempt['state'],'send'=>false];
            if ($attempt['due_at_utc']>$this->now()) return ['state'=>'pending','send'=>false];
            $row=$this->query('SELECT * FROM scheduled_notifications WHERE id=?'.$this->suffix(),[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new ScheduledEmailQueueException('Enrolled schedule is missing.');
            if ($row['status']!=='pending') {
                $this->query("UPDATE scheduled_email_dispatches SET state='cancelled',updated_at_utc=? WHERE schedule_id=?",[$this->now(),$id]);
                $this->audit((int)$attempt['requested_by'],$id,'source_no_longer_pending');
                return ['state'=>'cancelled','send'=>false];
            }
            if ($row['type']!=='email' || !hash_equals($attempt['payload_sha256'],self::digest($row))) throw new ScheduledEmailQueueException('Enrolled schedule changed; delivery refused.');
            $body=json_decode($row['payload_json'],true,8,JSON_THROW_ON_ERROR);
            if (!is_array($body) || !is_string($body['subject']??null) || !is_string($body['body_html']??null)) throw new ScheduledEmailQueueException('Invalid enrolled email.');
            try { $this->authorization->requireOriginator($this->db,(int)$attempt['requested_by']); }
            catch (ScheduledEmailOriginatorDenied) {
                $this->query("UPDATE scheduled_email_dispatches SET state='cancelled',updated_at_utc=?,completed_at_utc=? WHERE schedule_id=?",[$this->now(),$this->now(),$id]);
                $this->query("UPDATE scheduled_notifications SET status='cancelled' WHERE id=?",[$id]);
                $this->audit((int)$attempt['requested_by'],$id,'originator_no_longer_authorized');
                return ['state'=>'cancelled','send'=>false];
            }
            $token=bin2hex(random_bytes(32));
            $this->query("UPDATE scheduled_email_dispatches SET state='dispatching',claim_token=?,started_at_utc=?,updated_at_utc=? WHERE schedule_id=? AND state='pending'",[$token,$this->now(),$this->now(),$id]);
            $this->audit((int)$attempt['requested_by'],$id,'dispatch_reserved_no_automatic_retry');
            return ['state'=>'dispatching','send'=>true,'token'=>$token,'actor'=>(int)$attempt['requested_by'],'recipient'=>$row['recipient'],'subject'=>$body['subject'],'html'=>$body['body_html']];
        });
        if (!$claim['send']) return ['id'=>$id,'dispatch_state'=>$claim['state'],'provider_called'=>false,'delivery_confirmed'=>false];
        if ($this->db->inTransaction()) throw new ScheduledEmailQueueException('Provider must run outside a transaction.');
        // Recheck admission after the durable reservation. A denied/uncertain
        // handoff stays suppressed, even if no bytes actually reached SMTP.
        $providerCalled=false;
        try {
            $this->authorization->requireWorker($this->db);
            $this->authorization->requireOriginator($this->db,$claim['actor']);
            $providerCalled=true;
            $outcome=$transport->send($claim['recipient'],$claim['subject'],$claim['html']);
            if (!in_array($outcome,['accepted','rejected','unknown'],true)) $outcome='unknown';
        } catch (ScheduledEmailOriginatorDenied) { $outcome='rejected'; }
        catch (Throwable) { $outcome='unknown'; }
        $this->transaction(function()use($id,$claim,$outcome):void {
            $row=$this->query('SELECT state,claim_token FROM scheduled_email_dispatches WHERE schedule_id=?'.$this->suffix(),[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$row || $row['state']!=='dispatching' || !hash_equals((string)$row['claim_token'],$claim['token'])) throw new ScheduledEmailQueueException('Dispatch completion ownership unconfirmed.');
            $this->query('UPDATE scheduled_email_dispatches SET state=?,updated_at_utc=?,completed_at_utc=? WHERE schedule_id=?',[$outcome,$this->now(),$this->now(),$id]);
            // Preserve the original status vocabulary, but distinguish SMTP
            // acceptance and uncertainty in the durable dispatch state.
            if ($outcome!=='unknown') $this->query("UPDATE scheduled_notifications SET status=? WHERE id=? AND status='pending'",[$outcome==='accepted'?'sent':'failed',$id]);
            $this->audit($claim['actor'],$id,'provider_'.$outcome.'_receipt_not_confirmed');
        });
        return ['id'=>$id,'dispatch_state'=>$outcome,'provider_called'=>$providerCalled,'delivery_confirmed'=>false];
    }
}

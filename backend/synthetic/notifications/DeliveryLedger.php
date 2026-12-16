<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }

final class LedgerRefusal extends RuntimeException {}

/** Inert transport only: no SMTP, HTTP, SMS configuration or provider imports. */
final class SyntheticNotificationTransport
{
    private ?Closure $observer;
    public function __construct(private string $outcome='accepted', ?callable $observer=null)
    {
        if (!in_array($outcome,['accepted','rejected','timeout'],true)) throw new LedgerRefusal('Invalid synthetic outcome.');
        $this->observer=$observer===null ? null : Closure::fromCallable($observer);
    }
    public function send(): string
    {
        if ($this->observer!==null) ($this->observer)();
        return $this->outcome==='timeout' ? 'unknown' : $this->outcome;
    }
}

/** Approved rehearsal only. Not wired to production HTTP dispatch or providers. */
final class DeliveryLedger
{
    public function __construct(private PDO $pdo)
    {
        $identity=$pdo->query('SELECT @@port AS port,DATABASE() AS db,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
        if ((int)$identity['port']!==3307 || $identity['db']!=='oroconnect_func_test'
            || strtolower(str_replace('\\','/',$identity['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') {
            throw new LedgerRefusal('Synthetic target refused.');
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
        $pdo->query('SELECT id,claim_token,suppression_key FROM notification_delivery_attempts LIMIT 0');
    }

    private function tx(callable $work): mixed
    {
        if ($this->pdo->inTransaction()) throw new LedgerRefusal('Enclosing transaction refused.');
        $this->pdo->beginTransaction();
        try {
            $result=$work();
            if (!$this->pdo->commit()) throw new LedgerRefusal('Commit not confirmed.');
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
    private function query(string $sql,array $args=[]): PDOStatement
    {
        $s=$this->pdo->prepare($sql);
        if (!$s->execute($args)) throw new LedgerRefusal('Persistence not acknowledged.');
        return $s;
    }
    private function admin(int $actor): void
    {
        $r=$this->query('SELECT role,verification_status FROM users WHERE id=?',[$actor])->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['role']!=='admin' || $r['verification_status']==='suspended') throw new LedgerRefusal('Administrator required.');
    }
    private function validate(array $source): array
    {
        $type=$source['type']??''; $recipient=(string)($source['recipient']??'');
        if (!in_array($type,['email','sms'],true) || strlen($recipient)>255
            || ($type==='email' && !preg_match('/^[a-zA-Z0-9_.+-]+@(?:[a-zA-Z0-9-]+\.)*invalid$/D',$recipient))
            || ($type==='sms' && $recipient!=='+639000000000')) throw new LedgerRefusal('Synthetic recipient required.');
        if (!is_array($source['payload']??null)) throw new LedgerRefusal('Payload required.');
        $payload=json_encode($source['payload'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        $template=(string)($source['template_type']??'synthetic_ledger');
        $max=$source['max_retries']??3;
        if (!is_int($max) || $max<0 || $max>3 || strlen($template)>100) throw new LedgerRefusal('Invalid synthetic source.');
        return [$type,$recipient,$payload,$template,$max];
    }
    private function logRow(int $id): array
    {
        $r=$this->query('SELECT * FROM notification_logs WHERE id=?'.($this->pdo->inTransaction()?' FOR UPDATE':''),[$id])->fetch(PDO::FETCH_ASSOC);
        if (!$r) throw new LedgerRefusal('Missing source.');
        return $r;
    }
    private function root(int $id): int
    {
        $seen=[];
        while ($id>0 && count($seen)<100) {
            if (isset($seen[$id])) throw new LedgerRefusal('Cyclic lineage.');
            $seen[$id]=true; $r=$this->logRow($id);
            if ($r['retry_of_id']===null) return (int)$r['id'];
            $id=(int)$r['retry_of_id'];
        }
        throw new LedgerRefusal('Invalid lineage.');
    }
    private function source(array $attempt): array
    {
        if ($attempt['source_kind']==='retry') return $this->logRow((int)$attempt['retry_parent_id']);
        $r=$this->query('SELECT * FROM scheduled_notifications WHERE id=?'.($this->pdo->inTransaction()?' FOR UPDATE':''),[$attempt['source_id']])->fetch(PDO::FETCH_ASSOC);
        if (!$r) throw new LedgerRefusal('Missing schedule.');
        return $r;
    }
    private function digest(array $r): string
    {
        $fields=['id','user_id','type','recipient','message','payload_json','template_type','retry_count','max_retries','retry_of_id','scheduled_for'];
        $data=[]; foreach ($fields as $key) $data[$key]=$r[$key]??null;
        return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));
    }
    private function insertAttempt(string $kind,int $source,int $ordinal,?int $parent,int $actor,string $state,?string $key,string $digest,?int $audit=null): array
    {
        $token=bin2hex(random_bytes(32));
        $this->query('INSERT INTO notification_delivery_attempts(source_kind,source_id,attempt_no,retry_parent_id,requested_by,state,suppression_key,claim_token,payload_sha256,audit_log_id,claimed_at,updated_at,completed_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW(6),NOW(6),?)',
            [$kind,$source,$ordinal,$parent,$actor,$state,$key,$token,$digest,$audit,$state==='rejected'?date('Y-m-d H:i:s'):null]);
        return $this->attempt((int)$this->pdo->lastInsertId());
    }

    /** Create new, definitively not-dispatched synthetic history; never enroll legacy rows. */
    public function seedFailure(array $source,int $actor): int
    {
        $this->admin($actor); [$type,$to,$payload,$template,$max]=$this->validate($source);
        return $this->tx(function() use ($actor,$type,$to,$payload,$template,$max): int {
            $this->query("INSERT INTO notification_logs(user_id,type,recipient,message,status,provider_response,payload_json,template_type,retry_count,max_retries) VALUES (?,?,?,'Synthetic not dispatched','failed','synthetic_not_dispatched',?,?,0,?)",[$actor,$type,$to,$payload,$template,$max]);
            $id=(int)$this->pdo->lastInsertId();
            $this->insertAttempt('retry',$id,0,null,$actor,'rejected',null,$this->digest($this->logRow($id)),$id);
            return $id;
        });
    }

    /** Create and enroll a new schedule atomically. No scanning/backfill of legacy jobs. */
    public function schedule(array $source,int $actor,string $due): array
    {
        $this->admin($actor); [$type,$to,$payload,$template]=$this->validate($source);
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$due);
        if (!$date || $date->format('Y-m-d H:i:s')!==$due) throw new LedgerRefusal('Invalid due time.');
        return $this->tx(function() use ($actor,$type,$to,$payload,$template,$due): array {
            $this->query('INSERT INTO scheduled_notifications(user_id,type,recipient,payload_json,template_type,scheduled_for) VALUES (?,?,?,?,?,?)',[$actor,$type,$to,$payload,$template,$due]);
            $id=(int)$this->pdo->lastInsertId();
            $row=$this->query('SELECT * FROM scheduled_notifications WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
            return $this->insertAttempt('scheduled',$id,1,null,$actor,'claimed','scheduled:'.$id,$this->digest($row));
        });
    }

    /** Caller holds canonical root lock. Reused at claim and dispatch boundaries. */
    private function retryLeaf(int $root,int $parent): array
    {
        $initial=$this->query("SELECT * FROM notification_delivery_attempts WHERE source_kind='retry' AND source_id=? AND attempt_no=0 FOR UPDATE",[$root])->fetch(PDO::FETCH_ASSOC);
        if (!$initial || (int)$initial['audit_log_id']!==$root || $initial['state']!=='rejected') throw new LedgerRefusal('Legacy source is not enrolled.');
        if ($this->root($parent)!==$root) throw new LedgerRefusal('Changed lineage.');
        $r=$this->logRow($root); $seen=[]; $expected=0; $ceiling=(int)$r['max_retries'];
        if (!hash_equals($initial['payload_sha256'],$this->digest($r))) throw new LedgerRefusal('Changed enrollment.');
        $canonical=$r;
        while (true) {
            if (isset($seen[$r['id']]) || count($seen)>=100) throw new LedgerRefusal('Invalid lineage.');
            $seen[$r['id']]=true;
            if ($r['status']!=='failed' || (int)$r['retry_count']!==$expected || (int)$r['max_retries']!==$ceiling
                || in_array($r['template_type'],['admin_login_otp','registration_email_otp'],true)) throw new LedgerRefusal('Retry is prohibited.');
            foreach (['user_id','type','recipient','payload_json','template_type'] as $field) {
                if ($r[$field]!==$canonical[$field]) throw new LedgerRefusal('Substituted lineage.');
            }
            // Locking reads see current committed children and protect the range
            // until this validation/transition transaction commits.
            $children=$this->query('SELECT * FROM notification_logs WHERE retry_of_id=? FOR UPDATE',[$r['id']])->fetchAll(PDO::FETCH_ASSOC);
            if (!$children) break;
            if (count($children)!==1) throw new LedgerRefusal('Forked lineage.');
            $r=$children[0]; $expected++;
        }
        if ((int)$r['id']!==$parent || $expected>=$ceiling || $ceiling<0) throw new LedgerRefusal('Not an eligible retry leaf.');
        return $r;
    }

    public function claimRetry(int $parent,int $actor): array
    {
        $this->admin($actor); $root=$this->root($parent);
        return $this->tx(function() use ($parent,$actor,$root): array {
            $this->query('SELECT id FROM notification_logs WHERE id=? FOR UPDATE',[$root])->fetchColumn();
            $r=$this->retryLeaf($root,$parent); $expected=(int)$r['retry_count'];
            $previous=$this->query("SELECT * FROM notification_delivery_attempts WHERE source_kind='retry' AND source_id=? ORDER BY attempt_no DESC LIMIT 1",[$root])->fetch(PDO::FETCH_ASSOC);
            if (!$previous || $previous['state']!=='rejected' || $previous['suppression_key']!==null
                || (int)$previous['attempt_no']!==$expected || (int)$previous['audit_log_id']!==$parent) throw new LedgerRefusal('Source remains suppressed.');
            return $this->insertAttempt('retry',$root,$expected+1,$parent,$actor,'claimed','retry:'.$root,$this->digest($r));
        });
    }

    public function attempt(int $id): array
    {
        $r=$this->query('SELECT * FROM notification_delivery_attempts WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
        if (!$r) throw new LedgerRefusal('Unknown attempt.');
        return $r;
    }
    private function owned(int $id,string $token): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)) throw new LedgerRefusal('Invalid claim.');
        $r=$this->query('SELECT * FROM notification_delivery_attempts WHERE id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
        if (!$r || !hash_equals($r['claim_token'],$token)) throw new LedgerRefusal('Invalid claim.');
        return $r;
    }

    public function deliver(int $id,string $token,SyntheticNotificationTransport $transport): string
    {
        $this->tx(function() use ($id,$token): void {
            // Same source lock order as retry claiming. Invalid tokens still
            // fail before any transition or transport, even if the ID exists.
            $hint=$this->attempt($id);
            if ($hint['source_kind']==='retry') $this->query('SELECT id FROM notification_logs WHERE id=? FOR UPDATE',[$hint['source_id']])->fetchColumn();
            $a=$this->owned($id,$token);
            if ($a['state']!=='claimed' || $a['suppression_key']!==$a['source_kind'].':'.$a['source_id']) throw new LedgerRefusal('Attempt cannot dispatch.');
            $source=$this->source($a);
            if (!hash_equals($a['payload_sha256'],$this->digest($source))) throw new LedgerRefusal('Changed payload.');
            if ($a['source_kind']==='scheduled') {
                $due=$this->query("SELECT id FROM scheduled_notifications WHERE id=? AND status='pending' AND scheduled_for<=NOW() FOR UPDATE",[$a['source_id']])->fetchColumn();
                if (!$due) throw new LedgerRefusal('Schedule is not due.');
            } else {
                $leaf=$this->retryLeaf((int)$a['source_id'],(int)$a['retry_parent_id']);
                if ((int)$a['attempt_no']!==(int)$leaf['retry_count']+1) throw new LedgerRefusal('Invalid attempt ordinal.');
            }
            $this->query("UPDATE notification_delivery_attempts SET state='dispatching',dispatch_started_at=NOW(6),updated_at=NOW(6) WHERE id=?",[$id]);
        });
        // Successful claim + dispatch transition commits are prerequisites.
        if ($this->pdo->inTransaction()) throw new LedgerRefusal('Delivery transaction refused.');
        try { $outcome=$transport->send(); }
        catch (Throwable $e) { $outcome='unknown'; }
        $this->complete($id,$token,$outcome);
        if ($outcome!=='unknown') $this->repair($id);
        return $outcome;
    }

    public function complete(int $id,string $token,string $outcome): void
    {
        if (!in_array($outcome,['accepted','rejected','unknown'],true)) throw new LedgerRefusal('Invalid outcome.');
        $this->tx(function() use ($id,$token,$outcome): void {
            $a=$this->owned($id,$token);
            if ($a['state']!=='dispatching') throw new LedgerRefusal('Stale completion.');
            // Terminal acceptance commits independently of fallible audit repair.
            $this->query('UPDATE notification_delivery_attempts SET state=?,error_code=?,completed_at=NOW(6),updated_at=NOW(6) WHERE id=?',[$outcome,$outcome==='unknown'?'synthetic_uncertain':null,$id]);
        });
    }

    /** Crash recovery never dispatches, changes unknown to rejected, or releases suppression. */
    public function recover(int $id,string $token): bool
    {
        $this->tx(function() use ($id,$token): void {
            $a=$this->owned($id,$token);
            if (in_array($a['state'],['claimed','dispatching'],true)) {
                $this->query("UPDATE notification_delivery_attempts SET state='unknown',error_code='unresolved_claim',updated_at=NOW(6),completed_at=NOW(6) WHERE id=?",[$id]);
            }
        });
        return $this->repair($id);
    }

    /** Only confirmed outcomes can append audit. No transport dependency exists here. */
    public function repair(int $id): bool
    {
        return $this->tx(function() use ($id): bool {
            $hint=$this->attempt($id);
            if ($hint['source_kind']==='retry') $this->query('SELECT id FROM notification_logs WHERE id=? FOR UPDATE',[$hint['source_id']])->fetchColumn();
            $a=$this->query('SELECT * FROM notification_delivery_attempts WHERE id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$a) throw new LedgerRefusal('Unknown attempt.');
            if (!in_array($a['state'],['accepted','rejected'],true)) return false;
            if ($a['audit_log_id']!==null) {
                // The hint above may have established an older repeatable-read
                // snapshot before waiting for the source/attempt locks. Read the
                // audit as current state, matching the locked audit_log_id.
                if (!$this->query('SELECT id FROM notification_logs WHERE id=? FOR UPDATE',[$a['audit_log_id']])->fetchColumn()) throw new LedgerRefusal('Missing linked audit requires review.');
                return true;
            }
            $source=$this->source($a);
            if (!hash_equals($a['payload_sha256'],$this->digest($source))) throw new LedgerRefusal('Changed source requires review.');
            if ($a['source_kind']==='retry' && $this->query('SELECT id FROM notification_logs WHERE retry_of_id=?',[$a['retry_parent_id']])->fetchColumn()) throw new LedgerRefusal('Unexpected existing child.');
            $this->query("INSERT INTO notification_logs(user_id,retry_of_id,type,recipient,message,status,provider_response,payload_json,template_type,retry_count,max_retries) VALUES (?,?,?,?,'Synthetic delivery outcome',?,'synthetic_transport',?,?,?,?)",
                [$source['user_id'],$a['retry_parent_id'],$source['type'],$source['recipient'],$a['state']==='accepted'?'success':'failed',$source['payload_json'],$source['template_type'],$a['source_kind']==='retry'?(int)$a['attempt_no']:0,$source['max_retries']??3]);
            $audit=(int)$this->pdo->lastInsertId();
            $suppression=$a['source_kind']==='retry' && $a['state']==='rejected' ? null : $a['suppression_key'];
            $this->query('UPDATE notification_delivery_attempts SET audit_log_id=?,suppression_key=?,updated_at=NOW(6) WHERE id=?',[$audit,$suppression,$id]);
            if ($a['source_kind']==='scheduled') {
                $this->query("UPDATE scheduled_notifications SET status=? WHERE id=? AND status='pending'",[$a['state']==='accepted'?'sent':'failed',$a['source_id']]);
            }
            return true;
        });
    }
}

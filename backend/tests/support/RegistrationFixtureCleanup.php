<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../../synthetic/browser/RegistrationCleanupGuard.php';

/** Test-only receipts. No connection, fixture or deletion occurs on import. */
final class RegistrationFixtureCleanup
{
    private const TABLES=['verification_review_logs','resident_field_history','verification_timelines','registration_submissions',
        'user_notifications','notification_logs','face_verification_logs','admin_action_audit_logs','residents','users'];
    private array $emails=[];
    private array $receipts=[];
    private array $challenges=[];
    private array $pending=[];
    private array $files=[];
    private bool $complete=false;
    private bool $uncertain=false;
    private string $journal;
    private string $journalHash;

    public function __construct(private PDO $pdo, string $sessionDir, private string $uploadRoot)
    {
        $root=realpath($uploadRoot); $dir=realpath($sessionDir);
        if (!$root || !$dir || is_link($sessionDir) || dirname($dir)!==$root
            || !preg_match('/^phase3d_sessions_[a-f0-9]{16}$/D',basename($dir))) self::deny();
        $this->uploadRoot=$root; $this->journal=$dir.'/registration-cleanup.jsonl';
        $this->assertConnection();
        $h=fopen($this->journal,'x+b'); if (!$h) self::deny(); fclose($h);
        $this->journalHash=hash('sha256','');
        $this->persist('created');
    }
    public static function requiredIpBudget(): int { return 10; } // two issuance + eight registration submissions
    private static function deny(): never { throw new RuntimeException('Registration fixture ownership is uncertain; preserve evidence and stop.'); }
    private static function ids(array $rows): array {
        $ids=[]; foreach ($rows as $r) {
            $id=(int)($r['id']??0); if ($id<1 || isset($ids[$id])) self::deny(); $ids[$id]=$id;
        } return array_values($ids);
    }
    private static function hashes(array $rows): array {
        $out=[]; foreach ($rows as $table=>$items) {
            if (!in_array($table,self::TABLES,true)) self::deny();
            self::ids($items); $out[$table]=[];
            foreach ($items as $r) $out[$table][(int)$r['id']]=hash('sha256',serialize($r));
            ksort($out[$table]);
        } ksort($out); return $out;
    }
    private static function validate(string $email,int $user,array $rows): void {
        if (array_diff(self::TABLES,array_keys($rows)) || count($rows['users'])!==1 || count($rows['residents'])!==1
            || count($rows['face_verification_logs'])!==1 || count($rows['registration_submissions'])!==1
            || count($rows['admin_action_audit_logs'])!==1 || count($rows['verification_timelines'])!==1
            || ($rows['verification_timelines'][0]['event_type']??null)!=='verification_submitted'
            || $rows['resident_field_history']!==[] || $rows['verification_review_logs']!==[]) self::deny();
        $u=$rows['users'][0]; $resident=$rows['residents'][0]; $log=$rows['face_verification_logs'][0];
        if ($user<1 || (int)$u['id']!==$user || $u['email']!==$email || $u['role']!=='resident' || $u['verification_status']!=='pending'
            || (int)$resident['user_id']!==$user || $resident['record_source']!=='online_registration' || $resident['verification_status']!=='pending'
            || $log['verification_status']!=='pending' || ($log['matched_resident_id']??null)!==null) self::deny();
        $context=['users'=>[$user],'residents'=>[(int)$resident['id']],'logs'=>[(int)$log['id']],'emails'=>[$user=>$email]];
        foreach ($rows as $table=>$items) {
            if (in_array($table,['users','residents'],true)) continue;
            $seen=[];
            foreach ($items as $r) {
                if (!Phase7bCleanupGuard::rowAllowed($table,$r,$context)) self::deny();
                $kind=match($table) {
                    'notification_logs'=>($r['type']??'').':'.($r['template_type']??''),
                    'user_notifications'=>$r['title']??'', 'verification_timelines'=>$r['event_type']??'', default=>'single',
                };
                if (isset($seen[$kind])) self::deny(); $seen[$kind]=true;
            }
        }
        $audit=$rows['admin_action_audit_logs'][0]; $metadata=json_decode((string)$audit['metadata_json'],true);
        if ($audit['action_type']!=='resident_registration_manual_review_required'
            || (int)$audit['actor_user_id']!==$user || (int)$audit['target_user_id']!==$user
            || ($metadata['decision']??null)!=='pending_manual_review' || ($metadata['method']??null)!=='manual_administrator_review') self::deny();
        self::hashes($rows);
    }
    public static function receipt(string $email,int $user,array $rows): array {
        self::validate($email,$user,$rows);
        return ['version'=>1,'user_id'=>$user,'email_hash'=>hash('sha256',$email),
            'audits'=>self::ids($rows['admin_action_audit_logs']),'rows'=>self::hashes($rows)];
    }
    public static function plan(string $email,?array $receipt,array $rows): array {
        if (!$receipt || ($receipt['version']??null)!==1 || ($receipt['email_hash']??null)!==hash('sha256',$email)) self::deny();
        self::validate($email,(int)($receipt['user_id']??0),$rows);
        if (($receipt['rows']??null)!==self::hashes($rows) || ($receipt['audits']??null)!==self::ids($rows['admin_action_audit_logs'])) self::deny();
        return array_map([self::class,'ids'],$rows);
    }
    public static function partial(array $users,array $receipts,array $challenges): array {
        if ($users!==[]) self::deny();
        $seen=[]; foreach ($challenges as $r) {
            $id=(int)$r['id']; if (!isset($receipts[$id]) || $receipts[$id]!==hash('sha256',(string)$r['email'])) self::deny();
            $seen[$id]=true;
        }
        if (count($seen)!==count($receipts)) self::deny();
        return self::ids($challenges);
    }
    public static function completedPlan(bool $complete,array $rows,array $challenges): array {
        if (!$complete || $challenges!==[]) self::deny();
        foreach ($rows as $items) if ($items!==[]) self::deny(); return [];
    }
    public static function referencesOwned(array $refs,array $owned): bool { return Phase7bCleanupGuard::referencesOwned($refs,$owned); }
    private function select(string $sql,array $p=[]): array {
        $q=$this->pdo->prepare($sql); if (!$q || !$q->execute($p)) self::deny(); return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    private function assertConnection(): void {
        $rows=$this->select('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir');
        $identity=$rows[0]??[];
        if (($identity['db']??null)!=='oroconnect_func_test' || (int)($identity['port']??0)!==3307
            || strtolower(str_replace('\\','/',(string)($identity['datadir']??'')))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') self::deny();
        $rows=$this->select("SELECT (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' AND engine<>'InnoDB') + (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE()) + (SELECT COUNT(*) FROM information_schema.key_column_usage WHERE (table_schema=DATABASE() AND referenced_table_schema IS NOT NULL AND referenced_table_schema<>DATABASE()) OR (referenced_table_schema=DATABASE() AND table_schema<>DATABASE())) AS unsafe");
        if ((int)($rows[0]['unsafe']??-1)!==0) self::deny();
    }
    public function reserve(string $email): void {
        if (!preg_match('/^[a-z0-9-]+@example\.invalid$/D',$email) || isset($this->emails[$email])) self::deny();
        if ($this->select('SELECT id FROM users WHERE email=:email',['email'=>$email])
            || $this->select('SELECT id FROM registration_email_otps WHERE email=:email',['email'=>$email])) self::deny();
        $this->emails[$email]=true; $this->challenges[$email]=[]; $this->persist('reserved');
    }
    public function challenge(string $email,string $id): void {
        if (!isset($this->emails[$email]) || !preg_match('/^[1-9][0-9]*$/D',$id)) self::deny();
        $rows=$this->select('SELECT id,email FROM registration_email_otps WHERE id=:id',['id'=>$id]);
        if (count($rows)!==1 || $rows[0]['email']!==$email) self::deny();
        $this->challenges[$email][(int)$id]=hash('sha256',$email); $this->persist('challenge_confirmed');
    }
    public function start(string $email): string {
        if (!isset($this->emails[$email]) || $this->complete) self::deny();
        $key=bin2hex(random_bytes(12)); $this->pending[$key]=$email; $this->persist('request_started'); return $key;
    }
    public function finish(string $key,array $response): void {
        if (!isset($this->pending[$key])) self::deny(); $email=$this->pending[$key];
        if (($response['status']??0)===200 && ($response['json']['success']??false)===true) {
            $user=$response['json']['data']['user']??[];
            if (($user['email']??null)!==$email || (int)($user['id']??0)<1 || $this->pdo->inTransaction()) self::deny();
            if (!$this->pdo->beginTransaction()) self::deny();
            try {
                $rows=$this->observe($email,(int)$user['id']); $receipt=self::receipt($email,(int)$user['id'],$rows);
                if (isset($this->receipts[$email]) && $this->receipts[$email]!==$receipt) self::deny();
                Phase7bCleanupGuard::assertBacklinks($this->pdo,array_map([self::class,'ids'],$rows));
                $files=$this->imageHashes($rows['face_verification_logs']);
                if (!$this->pdo->rollBack()) self::deny();
            } catch (Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
            $this->receipts[$email]=$receipt; $this->files+=$files;
        } elseif (!in_array($response['status']??0,[409,422,429],true)) {
            $this->uncertain=true; $this->persist('outcome_uncertain'); self::deny();
        }
        unset($this->pending[$key]); $this->persist('request_confirmed');
    }
    private function observe(string $email,?int $id): array {
        $rows=array_fill_keys(self::TABLES,[]);
        $rows['users']=$this->select('SELECT * FROM users WHERE email=:email FOR UPDATE',['email'=>$email]);
        if ($id===null) return $rows; // no successful-response receipt: never adopt a discovered account
        foreach (['residents','face_verification_logs','registration_submissions','verification_timelines','resident_field_history','user_notifications','notification_logs'] as $table)
            $rows[$table]=$this->select('SELECT * FROM '.$table.' WHERE user_id=:id FOR UPDATE',['id'=>$id]);
        $rows['admin_action_audit_logs']=$this->select('SELECT * FROM admin_action_audit_logs WHERE actor_user_id=:actor OR target_user_id=:target FOR UPDATE',['actor'=>$id,'target'=>$id]);
        foreach (self::ids($rows['face_verification_logs']) as $log)
            $rows['verification_review_logs']=array_merge($rows['verification_review_logs'],$this->select('SELECT * FROM verification_review_logs WHERE verification_log_id=:id FOR UPDATE',['id'=>$log]));
        return $rows;
    }
    private function imageHashes(array $logs): array {
        $out=[]; foreach ($logs as $row) foreach (['selfie_path','government_id_path'] as $column) {
            $relative=$row[$column]??'';
            if (!is_string($relative) || !preg_match('#^uploads/(face_verify|id_verify)/[a-zA-Z0-9_.]+$#D',$relative)) self::deny();
            $path=$this->uploadRoot.'/'.substr($relative,8); $real=realpath($path);
            if (!$real || is_link($path) || !str_starts_with(strtolower($real),strtolower($this->uploadRoot.DIRECTORY_SEPARATOR)) || !is_file($real)) self::deny();
            $hash=hash_file('sha256',$real); if (!$hash) self::deny(); $out[$relative]=$hash;
        } return $out;
    }
    public function cleanup(): void {
        if ($this->pending!==[] || $this->uncertain || $this->pdo->inTransaction()) self::deny();
        $this->assertConnection();
        if (!$this->pdo->beginTransaction()) self::deny();
        $owned=[]; $currentFiles=[]; $commitAttempted=false;
        try {
            foreach ($this->emails as $email=>$_) {
                $receipt=$this->receipts[$email]??null; $rows=$this->observe($email,$receipt['user_id']??null);
                $challenges=$this->select('SELECT id,email FROM registration_email_otps WHERE email=:email FOR UPDATE',['email'=>$email]);
                if ($this->complete) { self::completedPlan(true,$rows,$challenges); continue; }
                $plan=$receipt ? self::plan($email,$receipt,$rows) : [];
                $plan['registration_email_otps']=self::partial($receipt?[]:$rows['users'],$this->challenges[$email],$challenges);
                $currentFiles+=$this->imageHashes($rows['face_verification_logs']);
                foreach ($plan as $table=>$ids) $owned[$table]=array_merge($owned[$table]??[],$ids);
            }
            if (!$this->complete && $currentFiles!==$this->files) self::deny();
            Phase7bCleanupGuard::assertBacklinks($this->pdo,$owned);
            $this->persist('cleanup_validated');
            foreach (array_merge(self::TABLES,['registration_email_otps']) as $table) foreach ($owned[$table]??[] as $id) {
                $q=$this->pdo->prepare('DELETE FROM '.$table.' WHERE id=:id');
                if (!$q || !$q->execute(['id'=>$id]) || $q->rowCount()!==1) self::deny();
            }
            $commitAttempted=true;
            if (!$this->pdo->commit()) { $this->uncertain=true; self::deny(); }
        } catch (Throwable $e) {
            if ($commitAttempted) $this->uncertain=true;
            if ($this->pdo->inTransaction() && !$this->pdo->rollBack()) $this->uncertain=true;
            $this->persist('cleanup_refused'); throw $e;
        }
        $this->persist('database_cleanup_committed');
        if (!$this->pdo->beginTransaction()) self::deny();
        try {
            foreach ($this->emails as $email=>$_) {
                $rows=$this->observe($email,$this->receipts[$email]['user_id']??null);
                self::completedPlan(true,$rows,$this->select('SELECT id,email FROM registration_email_otps WHERE email=:email FOR UPDATE',['email'=>$email]));
            }
            if (!$this->pdo->rollBack()) self::deny();
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
        if (!$this->complete) foreach ($this->files as $relative=>$hash) {
            $path=$this->uploadRoot.'/'.substr($relative,8);
            if (is_link($path) || !is_file($path) || !hash_equals($hash,(string)hash_file('sha256',$path)) || !unlink($path)) self::deny();
        }
        $this->complete=true; $this->persist('cleanup_complete');
    }
    public function removeCompletedJournal(): void {
        if (!$this->complete || is_link($this->journal) || !is_file($this->journal)
            || !hash_equals($this->journalHash,(string)hash_file('sha256',$this->journal)) || !unlink($this->journal)) self::deny();
    }
    private function persist(string $stage): void {
        $state=['stage'=>$stage,'complete'=>$this->complete,'uncertain'=>$this->uncertain,'pending_requests'=>count($this->pending),
            'reserved_email_hashes'=>array_map(static fn($e)=>hash('sha256',$e),array_keys($this->emails)),
            'receipts'=>array_values($this->receipts),'challenge_ids'=>array_values(array_map('array_keys',$this->challenges)),'images'=>$this->files];
        $bytes=json_encode($state,JSON_THROW_ON_ERROR)."\n";
        if (is_link($this->journal) || !is_file($this->journal)) self::deny(); $h=fopen($this->journal,'r+b');
        if (!$h) self::deny();
        try {
            if (!flock($h,LOCK_EX)) self::deny();
            $preceding=stream_get_contents($h);
            if ($preceding===false || !hash_equals($this->journalHash,hash('sha256',$preceding))
                || fseek($h,0,SEEK_END)!==0 || fwrite($h,$bytes)!==strlen($bytes) || !fflush($h)) self::deny();
            $this->journalHash=hash('sha256',$preceding.$bytes);
        }
        finally { fclose($h); }
    }
}

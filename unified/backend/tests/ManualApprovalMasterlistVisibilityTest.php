<?php
declare(strict_types=1);

// Database-free controller execution: PDO has no drivers; no application bootstrap.
namespace ApprovalVisibilitySpec {
    function getDatabase(): \PDO { return $GLOBALS['approvalDb']; }
    function file_get_contents(string $path): string|false {
        if ($path !== 'php://input') throw new \LogicException('Unexpected filesystem read.');
        return json_encode($GLOBALS['approvalInput'], JSON_THROW_ON_ERROR);
    }
    function jsonResponse(bool $ok, string $message, array $data = [], int $status = 200): never {
        // Suspend instead of throwing through the controller's Throwable handler.
        \Fiber::suspend(compact('ok', 'message', 'data', 'status'));
        throw new \LogicException('A completed response must never resume.');
    }
    function oroconnect_require_admin(): array {
        if ($GLOBALS['approvalRole'] === '') jsonResponse(false, 'Unauthorized.', [], 401);
        if ($GLOBALS['approvalRole'] !== 'admin') jsonResponse(false, 'Forbidden.', [], 403);
        return ['id'=>1, 'role'=>'admin'];
    }
    function error_log(string $message): bool { return true; }
    function recordNotice(): void {
        if ($GLOBALS['approvalDb']->inTransaction()) throw new \LogicException('Notification before commit.');
        $GLOBALS['approvalNotices']++;
    }
    final class MailService {
        public static function sendVerificationApprovedEmail(...$args): void { recordNotice(); }
    }
    final class SMSService {
        public static function sendVerificationApprovedSms(...$args): void { recordNotice(); }
    }
    final class ResidentNotificationService {
        public static function notify(...$args): void { recordNotice(); }
    }
}
namespace {
    if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
    // Fixed reviewed source allowlist. Remove every include, including provider
    // imports in notifyVerificationOutcome. Only inert doubles above can deliver.
    foreach (['services/ResidentMatchingService.php', 'services/VerificationService.php',
        'services/EnrichmentProposalContext.php', 'services/RegistrationSubmissionService.php',
        'services/ResidentUpdateService.php', 'services/RegistrationIntakeActivationGuard.php', 'services/DemoAccountPolicy.php', 'controllers/VerificationReviewController.php',
        'controllers/ResidentController.php'] as $path) {
        $source = file_get_contents(__DIR__.'/../'.$path);
        $source = preg_replace('/\A<\?php/', '', $source);
        $source = preg_replace('/^declare\(strict_types=1\);\R/m', '', $source);
        $source = preg_replace('/^\h*require_once[^\r\n]*;\R/m', '', $source);
        if (preg_match('/\b(require|include)(_once)?\b\s+[\'"$]/', $source)) throw new RuntimeException('Unexpected import.');
        eval('namespace ApprovalVisibilitySpec; use \\PDO; use \\PDOStatement; use \\PDOException; use \\RuntimeException; use \\LogicException; use \\Throwable; use \\DateTimeImmutable; use \\InvalidArgumentException; '.$source);
    }
    require_once __DIR__.'/../services/MasterlistExportService.php';

    final class ApprovalVisibilityStatement extends PDOStatement {
        private array $rows = [];
        private int $affected = 0;
        public function __construct(private ApprovalVisibilityPdo $db, private string $sql) {}
        public function execute(?array $params = null): bool {
            [$this->rows, $this->affected] = $this->db->run($this->sql, $params ?? []); return true;
        }
        public function fetch(int $mode=PDO::FETCH_DEFAULT, int $orientation=PDO::FETCH_ORI_NEXT, int $offset=0): mixed { return array_shift($this->rows) ?? false; }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
        public function fetchColumn(int $column=0): mixed { $r=array_shift($this->rows);return $r===null ? false : array_values($r)[$column]; }
        public function rowCount(): int { return $this->affected; }
    }
    final class ApprovalVisibilityPdo extends PDO {
        public array $users = [1=>['id'=>1,'role'=>'admin','verification_status'=>'verified'],
            10=>['id'=>10,'name'=>'Synthetic Applicant','email'=>'applicant@synthetic.invalid','phone_number'=>'09000000000','role'=>'resident','verification_status'=>'pending']];
        public array $log = ['id'=>30,'user_id'=>10,'verification_status'=>'pending','masterlist_match_status'=>'no_match','matched_resident_id'=>null,'created_at'=>'2026-11-16 00:00:00'];
        public array $residents = [100=>['id'=>100,'user_id'=>10,'first_name'=>'Synthetic','last_name'=>'Applicant','middle_name'=>null,'suffix'=>null,
            'address'=>'Synthetic address','purok'=>'Synthetic zone','record_source'=>'online_registration','masterlist_status'=>'active','verification_status'=>'pending']];
        public array $events = [];
        public array $sql = [];
        public string $failAt = '';
        public int $latest = 30;
        public bool $transaction = false;
        public int $begins = 0;
        public int $rollbacks = 0;
        private array $backup = [];
        public function __construct() {} // Never call PDO's native constructor.
        public function beginTransaction(): bool { $this->backup=[$this->users,$this->log,$this->residents,$this->events];$this->transaction=true;$this->begins++;return true; }
        public function inTransaction(): bool { return $this->transaction; }
        public function commit(): bool { if ($this->failAt==='commit') throw new PDOException('Synthetic commit failure.');$this->transaction=false;return true; }
        public function rollBack(): bool { [$this->users,$this->log,$this->residents,$this->events]=$this->backup;$this->transaction=false;$this->rollbacks++;return true; }
        public function prepare(string $query, array $options=[]): PDOStatement|false { return new ApprovalVisibilityStatement($this,$query); }
        public function query(string $query, ?int $fetchMode=null, mixed ...$fetchModeArgs): PDOStatement|false { $s=$this->prepare($query);$s->execute();return $s; }
        public function run(string $sql, array $params): array {
            $sql=preg_replace('/\s+/',' ',trim($sql));$this->sql[]=$sql;$p=[];
            foreach ($params as $key=>$value) $p[ltrim((string)$key,':')]=$value;
            if ($this->failAt!=='' && str_contains($sql,$this->failAt)) throw new PDOException('Synthetic statement failure.');
            if (str_starts_with($sql,'SELECT')) {
                if (str_contains($sql,'FROM users')) return [isset($this->users[$p['id']])?[$this->users[$p['id']]]:[],0];
                if (str_contains($sql,'FROM face_verification_logs')) {
                    if (str_contains($sql,'ORDER BY id DESC')) return [[['id'=>$this->latest]],0];
                    if (str_starts_with($sql,'SELECT created_at')) return [[['created_at'=>$this->log['created_at']]],0];
                    return [$this->log===[]?[]:[$this->log],0];
                }
                // This fixture models a legacy registration with no snapshot;
                // demographic enrichment is covered by its existing separate suites.
                if (str_contains($sql,'FROM registration_submissions')) return [[],0];
                // RegistrationIntakeActivationGuard: a legacy registration has no new-intake membership.
                if (str_starts_with($sql,'SELECT id FROM registration_intakes WHERE user_id=?')) return [[],0];
                // Optional synthetic-demo migration absent: ResidentController projects 0 associations.
                if (str_contains($sql,'FROM information_schema.COLUMNS')) return [[['present'=>0]],0];
                if (str_contains($sql,'FROM residents r')) {
                    if (str_contains($sql,' WHERE ')) throw new LogicException('Unexpected masterlist list restriction; review its modeled semantics.');
                    $rows=[];
                    foreach ($this->residents as $r) {
                        $u=$this->users[$r['user_id']]??[];
                        $rows[]=$r+['name'=>$u['name']??null,'email'=>$u['email']??null,'account_name'=>$u['name']??null,'account_email'=>$u['email']??null,'demo_association_count'=>0];
                    }
                    return [$rows,0];
                }
                if (str_contains($sql,'FROM residents')) {
                    $rows=array_values($this->residents);
                    if (str_contains($sql,"record_source IN ('admin_entry', 'existing_system')")) $rows=array_values(array_filter($rows,static fn($r)=>$r['masterlist_status']==='active' && in_array($r['record_source'],['admin_entry','existing_system'],true)));
                    elseif (str_contains($sql,'WHERE user_id')) $rows=array_values(array_filter($rows,static fn($r)=>$r['user_id']===$p['user_id']));
                    else $rows=isset($this->residents[$p['id']])?[$this->residents[$p['id']]]:[];
                    return [$rows,0];
                }
            }
            if (str_starts_with($sql,'UPDATE face_verification_logs')) { $this->log['verification_status']='manually_approved';return [[],1]; }
            if (str_starts_with($sql,'UPDATE users')) { $this->users[$p['id']]['verification_status']=$p['st'];return [[],1]; }
            if (str_starts_with($sql,'UPDATE residents SET verification_status')) {
                foreach ($this->residents as &$r) if ($r['user_id']===$p['uid']) $r['verification_status']=$p['st'];unset($r);return [[],1];
            }
            if (str_starts_with($sql,'UPDATE residents SET user_id')) {
                if ($this->residents[$p['id']]['user_id']!==null) return [[],0];
                $this->residents[$p['id']]['user_id']=$p['user_id'];return [[],1];
            }
            foreach (['verification_review_logs','verification_timelines','admin_action_audit_logs'] as $table) {
                if (str_starts_with($sql,'INSERT INTO '.$table)) { $this->events[]=['table'=>$table,'params'=>$p];return [[],1]; }
            }
            throw new LogicException('Unexpected SQL: '.$sql);
        }
    }
    $checks=0;
    $check=static function(bool $ok,string $label) use(&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label);++$checks;echo "PASS: $label\n"; };
    $call=static function(ApprovalVisibilityPdo $db,string $action='approve',string $role='admin'): array {
        $GLOBALS['approvalDb']=$db;$GLOBALS['approvalInput']=['verification_id'=>30,'review_notes'=>'Synthetic staff review'];
        $GLOBALS['approvalRole']=$role;$GLOBALS['approvalNotices']=0;$_SERVER['REQUEST_METHOD']=$action==='approve'?'POST':'GET';
        $fiber=new Fiber(static function() use($action): void {
            if ($action==='approve') ApprovalVisibilitySpec\VerificationReviewController::approve();
            else ApprovalVisibilitySpec\ResidentController::getAllResidents();
        });
        $r=$fiber->start();if (!is_array($r)) throw new RuntimeException('No controller response.');return $r;
    };
    $db=new ApprovalVisibilityPdo();$r=$call($db);
    $check($r['status']===200 && $r['ok'],'unmatched registration approves its existing resident row');
    $check(count($db->residents)===1 && $db->residents[100]['user_id']===10,'approval creates no duplicate and preserves ownership');
    $check($db->users[10]['verification_status']==='verified' && $db->residents[100]['verification_status']==='verified','account and owned resident update together');
    $check($db->residents[100]['record_source']==='online_registration','approval preserves provenance instead of granting official source');
    $check(count($db->events)===3 && !$db->transaction && $GLOBALS['approvalNotices']===3,'review, timeline and Activity Log persist before inert notifications');
    $r=$call($db,'list');
    $check($r['status']===200 && count($r['data']['residents'])===1 && $r['data']['residents'][0]['display_name']==='Synthetic Applicant','actual Residents controller includes approved online resident');
    $check(MasterlistExportService::fetchRows($db)===[],'official export intentionally excludes online source despite approval');
    $before=[$db->users,$db->residents,$db->events];$r=$call($db);
    $check($r['status']===409 && [$db->users,$db->residents,$db->events]===$before,'repeat or stale approval cannot duplicate an earlier decision');
    $check($GLOBALS['approvalNotices']===0,'repeated approval sends no notifications');
    foreach (['','resident'] as $role) { $db=new ApprovalVisibilityPdo();$r=$call($db,'approve',$role);$check($r['status']===($role===''?401:403) && $db->begins===0,'approval authorization: '.($role?:'missing session')); }
    $db=new ApprovalVisibilityPdo();$r=$call($db,'list','resident');$check($r['status']===403,'masterlist requires administrator');
    $db=new ApprovalVisibilityPdo();$db->log=[];$r=$call($db);
    $check($r['status']===404 && $db->users[10]['verification_status']==='pending' && $db->events===[],'missing review record cannot approve account');
    foreach (['missing_resident','superseded','suspended','ambiguous_match','conflicting_identity','already_linked'] as $case) {
        $db=new ApprovalVisibilityPdo();
        if ($case==='missing_resident') $db->residents=[];
        elseif ($case==='superseded') $db->latest=31;
        elseif ($case==='suspended') $db->users[10]['verification_status']='suspended';
        else $db->log['masterlist_match_status']=$case;
        $before=[$db->users,$db->log,$db->residents];$r=$call($db);
        $check($r['status']===409 && [$db->users,$db->log,$db->residents]===$before && $db->events===[] && $GLOBALS['approvalNotices']===0,$case.' refuses without creating records or elevating assurance');
    }
    foreach (['safe','other_owner','inactive','nonofficial','already_owns'] as $case) {
        $db=new ApprovalVisibilityPdo();$db->log['masterlist_match_status']='possible_match';$db->log['matched_resident_id']=100;
        $db->residents[100]['record_source']='admin_entry';$db->residents[100]['user_id']=null;
        if ($case==='other_owner') $db->residents[100]['user_id']=20;
        if ($case==='inactive') $db->residents[100]['masterlist_status']='inactive';
        if ($case==='nonofficial') $db->residents[100]['record_source']='online_registration';
        if ($case==='already_owns') $db->residents[101]=array_replace($db->residents[100],['id'=>101,'user_id'=>10]);
        $before=$db->residents;$r=$call($db);
        $check($r['status']===($case==='safe'?200:409),'existing candidate eligibility: '.$case);
        $check($case==='safe'?($db->residents[100]['user_id']===10 && count($db->residents)===1):$db->residents===$before,'existing candidate ownership preserved: '.$case);
    }
    foreach (['UPDATE users','INSERT INTO verification_review_logs','INSERT INTO verification_timelines','INSERT INTO admin_action_audit_logs','commit'] as $failure) {
        $db=new ApprovalVisibilityPdo();$db->failAt=$failure;$before=[$db->users,$db->log,$db->residents];$r=$call($db);
        $check($r['status']===500 && [$db->users,$db->log,$db->residents]===$before && $db->events===[] && $db->rollbacks===1 && $GLOBALS['approvalNotices']===0,'transaction failure restores state: '.$failure);
    }
    echo "$checks manual-approval/masterlist checks passed (memory PDO; not real concurrency).\n";
}

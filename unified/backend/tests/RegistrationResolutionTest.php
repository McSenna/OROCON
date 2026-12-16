<?php
declare(strict_types=1);

// Run with php -n: no configured PDO drivers, bootstrap, providers or application secrets.
if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
$service = __DIR__.'/../services/RegistrationResolutionService.php';
if (!is_file($service)) throw new RuntimeException('Missing conservative registration resolution workflow.');
require_once $service;

final class ResolutionMemoryStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private ResolutionMemoryPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool {
        if ($this->db->falseAt !== '' && str_contains($this->sql, $this->db->falseAt)) return false;
        $this->rows = $this->db->run($this->sql, $params ?? []);
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed { return array_shift($this->rows) ?: false; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column=0): mixed { $r=array_shift($this->rows);return $r===null ? false : array_values($r)[$column]; }
}

final class ResolutionMemoryPdo extends PDO
{
    public array $admin=['role'=>'admin','verification_status'=>'verified'];
    public array $user=['role'=>'resident','verification_status'=>'pending'];
    public array $log=['id'=>30,'user_id'=>10,'verification_status'=>'pending','masterlist_match_status'=>'ambiguous_match','matched_resident_id'=>null];
    public array $snapshot=['id'=>60,'user_id'=>10,'verification_log_id'=>30,'first_name'=>'Synthetic','middle_name'=>'Only','last_name'=>'Applicant','suffix'=>'III'];
    public array $candidates=[];
    public array $audits=[];
    public array $writes=[];
    public int $latest=30;
    public bool $owned=false;
    public bool $transaction=false;
    public bool $failCommit=false;
    public int $begins=0;
    public int $rollbacks=0;
    public string $falseAt='';
    private array $backup=[];
    private array $logColumns=[];
    public function __construct() {
        // Validate column references against read-only DDL, not this fixture's assumptions.
        $schema=file_get_contents(__DIR__.'/../schema.sql');
        if (preg_match('/CREATE TABLE IF NOT EXISTS `face_verification_logs` \((.*?)\) ENGINE/s',$schema,$table)!==1) throw new RuntimeException('Missing reviewed schema definition.');
        preg_match_all('/^\s*`([a-z_]+)`/m',$table[1],$columns);
        $this->logColumns=$columns[1];
        foreach ([101,102] as $id) $this->candidates[] = ['id'=>$id,'user_id'=>null,'record_source'=>'admin_entry','masterlist_status'=>'active'] + $this->snapshot;
    }
    public function inTransaction(): bool { return $this->transaction; }
    public function beginTransaction(): bool {
        ++$this->begins; $this->transaction=true;
        $this->backup=[$this->user,$this->log,$this->audits,$this->writes];return true;
    }
    public function commit(): bool { if ($this->failCommit) return false;$this->transaction=false;return true; }
    public function rollBack(): bool {
        [$this->user,$this->log,$this->audits,$this->writes]=$this->backup;
        $this->transaction=false;++$this->rollbacks;return true;
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (str_starts_with($query,'UPDATE face_verification_logs')) {
            preg_match_all('/\b([a-z_]+)\s*=/i',$query,$assignments);
            if (array_diff($assignments[1],$this->logColumns)!==[]) throw new RuntimeException('Unknown verification log column in synthetic SQL.');
        }
        return new ResolutionMemoryStatement($this,$query);
    }
    public function run(string $sql,array $params): array {
        $sql=preg_replace('/\s+/',' ',trim($sql));$p=[];
        foreach ($params as $key=>$value) $p[ltrim((string)$key,':')]=$value;
        if (str_starts_with($sql,'SELECT')) {
            if (str_contains($sql,'FROM users')) return [($p['id']===1 ? $this->admin : $this->user)];
            if (str_contains($sql,'MAX(id)')) return [['revision'=>count($this->audits['review'] ?? [])]];
            if (str_contains($sql,'FROM face_verification_logs')) return str_contains($sql,'ORDER BY id DESC') ? [['id'=>$this->latest]] : [$this->log];
            if (str_contains($sql,'FROM registration_submissions')) return $this->snapshot === [] ? [] : [$this->snapshot];
            if (str_contains($sql,'FROM residents') && str_contains($sql,'WHERE user_id')) return $this->owned ? [['id'=>999]] : [];
            if (str_contains($sql,'FROM residents')) return $this->candidates;
        }
        if (str_starts_with($sql,'UPDATE face_verification_logs')) {
            $this->log['verification_status']=$p['status'];$this->log['review_notes']=$p['reason'];
            $this->writes[]=$sql;return [];
        }
        if (str_starts_with($sql,'UPDATE users')) {
            $this->user['verification_status']='rejected';$this->writes[]=$sql;return [];
        }
        foreach (['verification_review_logs'=>'review','verification_timelines'=>'timeline','admin_action_audit_logs'=>'admin'] as $table=>$kind) {
            if (str_starts_with($sql,'INSERT INTO '.$table)) { $this->audits[$kind][]=$p;$this->writes[]=$sql;return []; }
        }
        // Unimplemented reads, linking, evidence writes and all other mutations fail closed.
        throw new RuntimeException('Unexpected synthetic SQL: '.$sql);
    }
}

$checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;echo 'PASS: '.$label.PHP_EOL;
};
$expect=static function(callable $fn,int $status) use ($check): void {
    try { $fn(); } catch (RegistrationResolutionException $e) { $check($e->httpStatus===$status,'expected HTTP '.$status);return; }
    throw new RuntimeException('Expected rejection.');
};
$inspect=static fn($d)=>RegistrationResolutionService::inspect($d,1,30);
$payload=static fn($context,$action='retain_under_review')=>['action'=>$action,'reason'=>'Synthetic administrator review reason.','revision'=>$context['revision']];
$db=new ResolutionMemoryPdo();$context=$inspect($db);
$check(count($context['candidates'])===2 && $context['current_classification']==='ambiguous_match','identical names remain ambiguous');
$check($db->writes===[],'candidate inspection has no writes');
$check(!array_key_exists('user_id',$context['candidates'][0]) && !array_key_exists('email',$context['candidates'][0]),'candidate projection omits account owners and sensitive data');
$before=$db->candidates;
$result=RegistrationResolutionService::resolve($db,1,30,$payload($context));
$check($result['verification_status']==='under_review' && $db->user['verification_status']==='pending','unresolved identity stays pending under review');
$check($db->candidates===$before && $db->log['masterlist_match_status']==='ambiguous_match' && $db->log['matched_resident_id']===null,'no linking or reclassification');
$check(count($db->audits['review'])===1 && count($db->audits['timeline'])===1 && count($db->audits['admin'])===1,'all mandatory audits persist');
$check($db->audits['review'][0]['reason']==='Synthetic administrator review reason.','explicit reason persisted');
$writes=$db->writes;
$expect(static fn()=>RegistrationResolutionService::resolve($db,1,30,$payload($context)),409);
$check($db->writes===$writes,'duplicate administrator action has no new writes');

foreach (['ambiguous_match','already_linked','conflicting_identity'] as $classification) {
    $db=new ResolutionMemoryPdo();$db->log['masterlist_match_status']=$classification;
    $db->candidates[0]['user_id']=700;$db->candidates[1]['masterlist_status']='inactive';
    $context=$inspect($db);
    $check(!$context['candidates'][0]['eligible'] && !$context['candidates'][1]['eligible'],'linked and inactive candidates are unavailable');
    $before=$db->candidates;
    RegistrationResolutionService::resolve($db,1,30,$payload($context,'reject_registration'));
    $check($db->log['verification_status']==='manually_rejected' && $db->user['verification_status']==='rejected','rejection retains existing status semantics');
    $check($db->candidates===$before,'rejection preserves every masterlist owner and status');
}
foreach ([
    'ownership change'=>static function($d){$d->candidates[0]['user_id']=800;},
    'deactivation'=>static function($d){$d->candidates[0]['masterlist_status']='inactive';},
    'new namesake'=>static function($d){$d->candidates[]=['id'=>103]+$d->candidates[0];},
    'name change'=>static function($d){$d->candidates[0]['first_name']='Changed';},
    'snapshot change'=>static function($d){$d->snapshot['suffix']='';},
    'superseded submission'=>static function($d){$d->latest=31;},
    'claimant suspended'=>static function($d){$d->user['verification_status']='suspended';},
    'already owns resident'=>static function($d){$d->owned=true;},
    'review completed'=>static function($d){$d->log['verification_status']='manually_approved';},
    'different classification'=>static function($d){$d->log['masterlist_match_status']='possible_match';},
] as $label=>$alter) {
    $db=new ResolutionMemoryPdo();$context=$inspect($db);$alter($db);
    $expect(static fn()=>RegistrationResolutionService::resolve($db,1,30,$payload($context)),409);
    $check($db->writes===[],$label.' is rejected without side effects');
}
foreach (['resident','staff','suspended'] as $actor) {
    $db=new ResolutionMemoryPdo();$context=$inspect($db);
    if ($actor==='suspended') $db->admin['verification_status']='suspended';else $db->admin['role']=$actor;
    $expect(static fn()=>RegistrationResolutionService::resolve($db,1,30,$payload($context)),403);
    $check($db->writes===[],'unauthorized actor cannot resolve');
    $expect(static fn()=>$inspect($db),403);
}
foreach ([null,''," \t\n", "\u{00a0}\u{2003}","\0", "\u{200b}",[],123,"\xff",str_repeat('x',2001)] as $reason) {
    $db=new ResolutionMemoryPdo();
    $expect(static fn()=>RegistrationResolutionService::resolve($db,1,30,['action'=>'retain_under_review','reason'=>$reason,'revision'=>str_repeat('a',64)]),422);
    $check($db->begins===0 && $db->writes===[],'invalid reason rejected before persistence access');
}
foreach ([['action'=>'link_candidate'],['candidate_id'=>101],['revision'=>'stale']] as $override) {
    $db=new ResolutionMemoryPdo();$context=$inspect($db);$begins=$db->begins;
    $expect(static fn()=>RegistrationResolutionService::resolve($db,1,30,array_replace($payload($context),$override)),422);
    $check($db->begins===$begins,'prohibited or invalid resolution payload rejected before transaction');
}
foreach (['verification_review_logs','verification_timelines','admin_action_audit_logs','UPDATE users','UPDATE face_verification_logs','COMMIT'] as $failure) {
    $db=new ResolutionMemoryPdo();$context=$inspect($db);$initial=[$db->log,$db->user,$db->candidates];
    if ($failure==='COMMIT') $db->failCommit=true;
    else $db->falseAt=str_starts_with($failure,'UPDATE') ? $failure : 'INSERT INTO '.$failure;
    try { RegistrationResolutionService::resolve($db,1,30,$payload($context,'reject_registration'));throw new LogicException('Expected persistence failure.'); }
    catch (RuntimeException $e) { if ($e instanceof LogicException) throw $e; }
    $check([$db->log,$db->user,$db->candidates]===$initial && $db->audits===[] && $db->writes===[] && $db->rollbacks===1,'rollback on '.$failure.' failure restores all state');
}
foreach (['missing','wrong owner','invalid names'] as $kind) {
    $db=new ResolutionMemoryPdo();
    if ($kind==='missing') $db->snapshot=[];
    elseif ($kind==='wrong owner') $db->snapshot['user_id']=900;
    else $db->snapshot['first_name']=null;
    $expect(static fn()=>$inspect($db),409);
    $check($db->writes===[],'untrusted snapshot fails closed');
}
$db=new ResolutionMemoryPdo();$db->candidates[0]['first_name']='synthetic';$db->candidates[1]['suffix']='';
$context=$inspect($db);
$check(count($context['candidates'])===2 && $context['candidates'][0]['eligible'] && !$context['candidates'][1]['eligible'],
    'candidate discovery shows formatting equivalents and marks conflicting suffixes ineligible');
$db=new ResolutionMemoryPdo();$db->candidates[1]['masterlist_status']='inactive';
$context=$inspect($db);$before=$db->candidates;
$check($context['current_classification']==='possible_match','fresh review reflects a newly unique eligible candidate');
RegistrationResolutionService::resolve($db,1,30,$payload($context));
$check($db->candidates===$before && $db->log['masterlist_match_status']==='ambiguous_match' && $db->log['matched_resident_id']===null,'a newly unique candidate still cannot link or upgrade an originally ambiguous registration');

// Exercise the actual route controller without importing its production bootstrap.
// Controller dependencies are inert local functions; PDO never has a driver.
eval(<<<'PHP'
namespace OroConnectResolutionSynthetic;
final class Response extends \RuntimeException {
    public function __construct(public int $status,public array $data) { parent::__construct(); }
}
function jsonResponse(bool $ok,string $message,array $data=[],int $status=200): void {
    $GLOBALS['resolutionTerminal'] ??= new Response($status,$data);
    throw $GLOBALS['resolutionTerminal'];
}
function getDatabase(): \PDO { ++$GLOBALS['resolutionDatabaseAccesses'];return $GLOBALS['resolutionDb']; }
function oroconnect_require_admin(): array {
    $role=$GLOBALS['resolutionActor'];
    if ($role!=='admin') jsonResponse(false,'Denied.',[],$role===null?401:403);
    return ['id'=>1,'role'=>'admin'];
}
function error_log(string $message): bool { return true; }
PHP);
foreach ([RegistrationResolutionService::class,RegistrationResolutionException::class] as $class) class_alias($class,'OroConnectResolutionSynthetic\\'.$class);
$source=file_get_contents(__DIR__.'/../controllers/VerificationReviewController.php');
$source=preg_replace('/^<\?php|^declare\(strict_types=1\);|^require_once .*?;\r?$/m','',$source);
$source=str_replace('$raw = (string) file_get_contents(\'php://input\');','$raw = json_encode($GLOBALS["resolutionBody"]);',$source,$replaced);
$check($replaced===1,'only the request body boundary is substituted');
eval('namespace OroConnectResolutionSynthetic; use \\PDO; use \\Throwable;'.$source);
$call=static function(string $method,array $body=[],?string $role='admin',string $verb='POST') use ($check): OroConnectResolutionSynthetic\Response {
    $GLOBALS['resolutionBody']=$body;$GLOBALS['resolutionActor']=$role;$GLOBALS['resolutionDatabaseAccesses']=0;
    unset($GLOBALS['resolutionTerminal']);
    $_SERVER['REQUEST_METHOD']=$verb;$_GET=$body;
    try { OroConnectResolutionSynthetic\VerificationReviewController::$method(); }
    catch (OroConnectResolutionSynthetic\Response $r) { return $r; }
    throw new RuntimeException('Expected controller response.');
};
foreach (['resolveRegistration'=>'POST','resolutionContext'=>'GET'] as $method=>$verb) {
    foreach ([null=>401,'resident'=>403,'staff'=>403] as $role=>$status) {
        $GLOBALS['resolutionDb']=new ResolutionMemoryPdo();
        $r=$call($method,['verification_id'=>30],$role===''?null:$role,$verb);
        $check($r->status===$status && $GLOBALS['resolutionDatabaseAccesses']===0,'route authorization blocks before database access');
    }
    $r=$call($method,['verification_id'=>30],'admin',$verb==='POST'?'GET':'POST');
    $check($r->status===405 && $GLOBALS['resolutionDatabaseAccesses']===0,'incorrect HTTP method has no persistence access');
}
$GLOBALS['resolutionDb']=$db=new ResolutionMemoryPdo();
$r=$call('resolutionContext',['verification_id'=>30],'admin','GET');
$check($r->status===200 && count($r->data['candidates'])===2 && $db->writes===[],'GET route exposes only current administrative candidate context');
$context=$r->data;
foreach ([['verification_id'=>[]],['verification_id'=>30,'action'=>'retain_under_review','revision'=>$context['revision']],['verification_id'=>30,'action'=>'link_candidate']] as $input) {
    $r=$call('resolveRegistration',$input);
    $check($r->status===422 && $GLOBALS['resolutionDatabaseAccesses']===0,'route validation fails before acquiring database handle');
}
$r=$call('resolveRegistration',['verification_id'=>30]+$payload($context));
$check($r->status===200 && $db->log['verification_status']==='under_review','POST route records conservative review through the actual service');
$r=$call('resolveRegistration',['verification_id'=>30]+$payload($context));
$check($r->status===409,'POST route exposes stale-action conflict');
$context=$inspect($db);$db->admin['verification_status']='suspended';
$r=$call('resolveRegistration',['verification_id'=>30]+$payload($context));
$check($r->status===403,'live administrator suspension is enforced behind session guard');
$GLOBALS['resolutionDb']=$db=new ResolutionMemoryPdo();$context=$inspect($db);
$db->falseAt='INSERT INTO verification_review_logs';
$r=$call('resolveRegistration',['verification_id'=>30]+$payload($context,'reject_registration'));
$check($r->status===500 && $db->writes===[] && $db->rollbacks===1,'route persistence failure rolls back mutations and returns no success');
$GLOBALS['resolutionDb']=$db=new ResolutionMemoryPdo();$db->owned=true;
$r=$call('reject',['verification_id'=>30,'review_notes'=>'Legacy bypass attempt.']);
$check($r->status===409 && $db->writes===[] && $db->rollbacks===1,'legacy rejection cannot bypass unresolved registration safeguards');
$routes=require __DIR__.'/../routes/api.php';
$check($routes['GET']['face/review/registration-context']===['VerificationReviewController','resolutionContext']
    && $routes['POST']['face/review/resolve-registration']===['VerificationReviewController','resolveRegistration'],'new routes preserve read and write method boundaries');
echo "$checks database-free registration resolution checks passed.\n";

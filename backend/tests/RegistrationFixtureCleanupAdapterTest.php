<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || extension_loaded('pdo_mysql')) exit(1);
require_once __DIR__.'/support/RegistrationFixtureCleanup.php';

final class CleanupModelStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private CleanupModelDatabase $db,private string $sql) {}
    public function execute(?array $params=null): bool { $this->rows=$this->db->run($this->sql,$params??[]); return true; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>array_values($r)[0],$this->rows):$this->rows; }
    public function rowCount(): int { return $this->db->affected; }
}
final class CleanupModelDatabase extends PDO
{
    public array $tables=[];
    public array $deletes=[];
    public bool $transaction=false;
    public int $affected=0;
    public int $port=3307;
    public int $unsafe=0;
    public string $fault='';
    private array $saved=[];
    public function __construct() {
        foreach (['users','residents','face_verification_logs','registration_submissions','verification_timelines','resident_field_history','verification_review_logs','notification_logs','user_notifications','registration_email_otps','admin_action_audit_logs','document_requests'] as $t) $this->tables[$t]=[];
        $this->tables['admin_action_audit_logs'][99]=['id'=>99,'actor_user_id'=>999,'target_user_id'=>999,'action_type'=>'unrelated'];
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false { return new CleanupModelStatement($this,$query); }
    public function inTransaction(): bool { return $this->transaction; }
    public function beginTransaction(): bool { if ($this->transaction) throw new LogicException('Nested model transaction.'); $this->saved=$this->tables; $this->transaction=true; return true; }
    public function rollBack(): bool { $this->tables=$this->saved; $this->transaction=false; return true; }
    public function commit(): bool {
        if ($this->fault==='commit_false') return false;
        $this->transaction=false;
        if ($this->fault==='commit_lost') throw new RuntimeException('Injected lost commit acknowledgement.');
        return true;
    }
    public function run(string $sql,array $p): array {
        $sql=str_replace('`','',$sql);
        if ($sql==='SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir') return [['db'=>'oroconnect_func_test','port'=>$this->port,'datadir'=>'C:/Users/USER/Documents/oroconnect_recovery_isolated_3307/data/']];
        if (str_starts_with($sql,'SELECT (SELECT COUNT(*) FROM information_schema.tables')) return [['unsafe'=>$this->unsafe]];
        if (str_contains($sql,'FROM information_schema.key_column_usage')) {
            $refs=[];
            foreach (['residents'=>'user_id','face_verification_logs'=>'user_id','registration_submissions'=>'user_id','document_requests'=>'user_id'] as $table=>$column)
                if ($p['parent']==='users') $refs[]=['TABLE_NAME'=>$table,'COLUMN_NAME'=>$column,'REFERENCED_COLUMN_NAME'=>'id'];
            return $refs;
        }
        if (preg_match('/^DELETE FROM ([a-z_]+) WHERE id=:id$/D',$sql,$m)) {
            if (!$this->transaction) throw new LogicException('Delete outside model transaction.');
            if ($this->fault==='delete' && count($this->deletes)===1) throw new RuntimeException('Injected exact-delete failure.');
            $this->affected=isset($this->tables[$m[1]][$p['id']])?1:0;
            $this->deletes[]=[$m[1],$p['id']]; unset($this->tables[$m[1]][$p['id']]); return [];
        }
        if (preg_match('/^SELECT (?:\*|id|id,email) FROM ([a-z_]+) WHERE (.+)$/D',$sql,$m)) {
            $rows=array_values($this->tables[$m[1]]); $where=$m[2];
            if (str_starts_with($where,'email=:email')) return array_values(array_filter($rows,static fn($r)=>($r['email']??null)===$p['email']));
            if (str_starts_with($where,'user_id=:id')) return array_values(array_filter($rows,static fn($r)=>(int)($r['user_id']??0)===(int)$p['id']));
            if (str_starts_with($where,'verification_log_id=:id')) return array_values(array_filter($rows,static fn($r)=>(int)($r['verification_log_id']??0)===(int)$p['id']));
            if (str_starts_with($where,'actor_user_id=:actor')) return array_values(array_filter($rows,static fn($r)=>(int)$r['actor_user_id']===(int)$p['actor'] || (int)$r['target_user_id']===(int)$p['target']));
            if (str_starts_with($where,'id=:id')) return isset($this->tables[$m[1]][$p['id']])?[$this->tables[$m[1]][$p['id']]]:[];
            if (preg_match('/^([a-z_]+) IN \(/',$where,$w)) return array_values(array_filter($rows,static fn($r)=>in_array((int)($r[$w[1]]??0),$p,true)));
        }
        throw new LogicException('Unmodelled SQL in cleanup adapter test.');
    }
}
$checks=0;
$check=static function(bool $ok,string $label) use(&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; echo 'PASS: '.$label.PHP_EOL; };
$refuses=static function(callable $f): bool { try { $f(); } catch (RuntimeException $e) { return true; } return false; };
$paths=[];
$make=static function(bool $registered=true) use(&$paths): array {
    $root=sys_get_temp_dir().'/oc7c-cleanup-'.bin2hex(random_bytes(8));
    $dir=$root.'/phase3d_sessions_'.bin2hex(random_bytes(8));
    mkdir($root); mkdir($dir); mkdir($root.'/face_verify'); mkdir($root.'/id_verify');
    $paths[]=[$root,$dir]; $db=new CleanupModelDatabase();
    $g=new RegistrationFixtureCleanup($db,$dir,$root);
    $email='adapter-fixture@example.invalid'; $g->reserve($email);
    $db->tables['registration_email_otps'][7]=['id'=>7,'email'=>$email]; $g->challenge($email,'7');
    if ($registered) {
        $request=$g->start($email);
        $db->tables['users'][11]=['id'=>11,'email'=>$email,'role'=>'resident','verification_status'=>'pending'];
        $db->tables['residents'][21]=['id'=>21,'user_id'=>11,'record_source'=>'online_registration','verification_status'=>'pending'];
        $db->tables['face_verification_logs'][31]=['id'=>31,'user_id'=>11,'verification_status'=>'pending','matched_resident_id'=>null,'reviewed_by'=>null,'selfie_path'=>'uploads/face_verify/fixture.png','government_id_path'=>'uploads/id_verify/fixture.png'];
        $db->tables['registration_submissions'][41]=['id'=>41,'user_id'=>11,'verification_log_id'=>31,'email'=>$email];
        $db->tables['verification_timelines'][51]=['id'=>51,'user_id'=>11,'verification_log_id'=>31,'event_type'=>'verification_submitted'];
        $db->tables['admin_action_audit_logs'][61]=['id'=>61,'actor_user_id'=>11,'target_user_id'=>11,'action_type'=>'resident_registration_manual_review_required',
            'metadata_json'=>json_encode(['decision'=>'pending_manual_review','method'=>'manual_administrator_review','identity_assurance'=>'name_match_only'])];
        file_put_contents($root.'/face_verify/fixture.png','synthetic-image'); file_put_contents($root.'/id_verify/fixture.png','synthetic-image');
        $g->finish($request,['status'=>200,'json'=>['success'=>true,'data'=>['user'=>['id'=>11,'email'=>$email]]]]);
    }
    return [$g,$db,$root,$dir];
};
try {
    [$g,$db,$root,$dir]=$make(); $unrelated=$db->tables['admin_action_audit_logs'][99];
    $g->cleanup();
    $check($db->tables['users']===[] && $db->tables['registration_email_otps']===[] && $db->tables['admin_action_audit_logs']===[99=>$unrelated], 'executor deletes owned account/challenge/audit and preserves unrelated audit byte-for-byte');
    $check(in_array(['admin_action_audit_logs',61],$db->deletes,true) && !in_array(['admin_action_audit_logs',99],$db->deletes,true), 'executor issues only validated exact-ID audit deletion');
    $check(!file_exists($root.'/face_verify/fixture.png') && !file_exists($root.'/id_verify/fixture.png'), 'images are removed after confirmed database cleanup');
    $n=count($db->deletes); $g->cleanup();
    $check(count($db->deletes)===$n, 'second confirmed cleanup issues zero additional deletes');
    $journal=file_get_contents($dir.'/registration-cleanup.jsonl');
    $check(str_contains($journal,'cleanup_complete') && !str_contains($journal,'adapter-fixture@example.invalid'), 'journal retains safe completion metadata without recipient or credentials');
    [$g,$db]=$make(); $db->tables['admin_action_audit_logs'][62]=['id'=>62,'actor_user_id'=>11,'target_user_id'=>11,'action_type'=>'unknown'];
    $check($refuses(static fn()=>$g->cleanup()) && $db->deletes===[], 'new unknown audit blocks executor before any delete');
    [$g,$db]=$make(); $db->tables['document_requests'][81]=['id'=>81,'user_id'=>11];
    $check($refuses(static fn()=>$g->cleanup()) && $db->deletes===[] && isset($db->tables['document_requests'][81]), 'actual backlink adapter rejects unexpected dependent business row');
    [$g,$db,$root]=$make(); file_put_contents($root.'/face_verify/fixture.png','changed');
    $check($refuses(static fn()=>$g->cleanup()) && $db->deletes===[], 'changed image fails ownership before deletion');
    [$g,$db]=$make(false); $db->tables['users'][11]=['id'=>11,'email'=>'adapter-fixture@example.invalid','role'=>'resident','verification_status'=>'pending'];
    $check($refuses(static fn()=>$g->cleanup()) && $db->deletes===[], 'lost successful-response receipt preserves discovered account');
    [$g,$db,$root,$dir]=$make(); unlink($dir.'/registration-cleanup.jsonl');
    $check($refuses(static fn()=>$g->cleanup()) && $db->deletes===[], 'missing private journal is refused rather than recreated during cleanup');
    [$g,$db,$root,$dir]=$make(); file_put_contents($dir.'/registration-cleanup.jsonl','unknown evidence');
    $check($refuses(static fn()=>$g->cleanup()) && $db->deletes===[], 'changed private journal is preserved without deleting fixtures');
    [$g,$db]=$make(false); $g->cleanup();
    $check($db->deletes===[['registration_email_otps',7]] && count($db->tables['admin_action_audit_logs'])===1, 'partway failure cleanup removes only the confirmed issued challenge');
    [$g,$db]=$make(false); $request=$g->start('adapter-fixture@example.invalid');
    $check($refuses(static fn()=>$g->finish($request,['status'=>500,'json'=>['success'=>false]])) && $refuses(static fn()=>$g->cleanup()) && $db->deletes===[], 'uncertain HTTP outcome keeps journal and prevents cleanup');
    foreach (['delete','commit_false','commit_lost'] as $fault) {
        [$g,$db,$root,$dir]=$make(); $before=$db->tables; $db->fault=$fault;
        $check($refuses(static fn()=>$g->cleanup()), $fault.' stops cleanup');
        $check(is_file($root.'/face_verify/fixture.png') && is_file($dir.'/registration-cleanup.jsonl'), $fault.' preserves image and private journal');
        $check($fault==='commit_lost' ? $db->tables['users']===[] : $db->tables===$before, $fault.' respects actual model rollback/commit state');
        if ($fault!=='delete') $check($refuses(static fn()=>$g->cleanup()), $fault.' cannot trigger destructive automatic retry');
    }
    [$g,$db]=$make(); $db->port=9999;
    $check($refuses(static fn()=>$g->cleanup()) && $db->deletes===[], 'changed database identity fails before delete without fallback');
    [$g,$db]=$make(); $db->unsafe=1;
    $check($refuses(static fn()=>$g->cleanup()) && $db->deletes===[], 'unsafe engine/trigger/cross-schema metadata prevents all deletes');

    // Execute the shared client's real cleanup without its PDO-opening constructor.
    require_once __DIR__.'/support/FunctionalCgiClient.php';
    $root=sys_get_temp_dir().'/oc7c-client-'.bin2hex(random_bytes(8)); mkdir($root); $paths[]=[$root,$root];
    file_put_contents($root.'/sess_owned','synthetic'); file_put_contents($root.'/sess_unknown','unrelated');
    $ref=new ReflectionClass(FunctionalCgiClient::class); $client=$ref->newInstanceWithoutConstructor();
    $ref->getProperty('sessionDir')->setValue($client,$root);
    $ref->getProperty('sessionFiles')->setValue($client,[$root.'/sess_owned'=>true]);
    $check($refuses(static fn()=>$client->cleanup()) && !file_exists($root.'/sess_owned') && file_get_contents($root.'/sess_unknown')==='unrelated', 'client cleanup removes tracked session only and preserves unknown session');
    unlink($root.'/sess_unknown'); file_put_contents($root.'/registration-cleanup.jsonl','safe receipt');
    file_put_contents($root.'/sess_rotated','synthetic rotated session');
    $client->trackResponseHeaders("Set-Cookie: oroconnect_func_session=rotated; path=/oroconnect/backend; HttpOnly\r\n");
    $client->cleanup(true);
    $check(!file_exists($root.'/sess_rotated'), 'custom CGI response tracking cleans a rotated registration-status session');
    $check(is_file($root.'/registration-cleanup.jsonl'), 'failure receipt survives session cleanup');
} finally {
    // Only the explicitly created test files/directories; no glob or recursion.
    foreach ($paths as [$root,$dir]) {
        foreach ([$root.'/face_verify/fixture.png',$root.'/id_verify/fixture.png',$dir.'/registration-cleanup.jsonl',$root.'/sess_owned',$root.'/sess_unknown',$root.'/sess_rotated'] as $file) if (is_file($file)) unlink($file);
        foreach ([$root.'/face_verify',$root.'/id_verify'] as $folder) if (is_dir($folder)) rmdir($folder);
        if ($dir!==$root && is_dir($dir)) rmdir($dir);
        if (is_dir($root)) rmdir($root);
    }
}
echo "$checks database-free cleanup executor/session checks passed.\n";

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
// Deliberately no driver, functional bootstrap, CGI or application entry point.
require_once __DIR__.'/support/GovernanceFixtureCleanup.php';

final class SafetyStatement extends PDOStatement
{
    private array $rows=[];
    private int $affected=0;
    public function __construct(private SafetyPdo $db, private string $sql, array $rows=[]) { $this->rows=$rows; }
    public function execute(?array $params=null): bool {
        $params??=[];
        if (str_starts_with($this->sql,'DELETE FROM')) {
            preg_match('/`([a-z_]+)`/', $this->sql,$m); $id=(int)$params['id'];
            $this->db->deletes[]=[$m[1],$id];
            if ($this->db->deleteFailure) throw new RuntimeException('Injected delete failure.');
            $this->affected=isset($this->db->rows[$m[1]][$id])?1:0;
            if (!$this->db->zeroAffected) unset($this->db->rows[$m[1]][$id]);
            else $this->affected=0;
        } elseif (str_contains($this->sql,'REFERENCED_TABLE_NAME=:parent')) {
            $this->rows=$this->db->backlinks[$params['parent']]??[];
        } elseif (str_starts_with($this->sql,'SELECT id FROM')) {
            $this->rows=array_map(static fn($id)=>['id'=>$id],$this->db->unknownChildren);
        }
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {
        return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>reset($r),$this->rows):$this->rows;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed { return $this->rows[0]??false; }
    public function fetchColumn(int $column=0): mixed { $r=$this->rows[0]??[]; return array_values($r)[$column]??false; }
    public function rowCount(): int { return $this->affected; }
}
final class SafetyPdo extends PDO
{
    public array $rows=['users'=>[], 'residents'=>[], 'face_verification_logs'=>[], 'registration_submissions'=>[],
        'resident_field_history'=>[], 'verification_review_logs'=>[], 'verification_timelines'=>[],
        'admin_action_audit_logs'=>[], 'notification_logs'=>[], 'user_notifications'=>[], 'unknown_table'=>[]];
    public array $deletes=[],$backlinks=[],$unknownChildren=[];
    public bool $tx=false,$rollbackFalse=false,$rollbackThrows=false,$retainAfterRollback=false,$commitFalse=false,
        $commitThrows=false,$zeroAffected=false,$deleteFailure=false,$sentinel=true,$beginFalse=false,$wrongIdentity=false;
    public string $isolation='REPEATABLE-READ';
    public int $commits=0,$rollbacks=0;
    private array $before=[];
    public function __construct() {}
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
        if (str_contains($query,'tx_isolation')) $r=[['isolation_level'=>$this->isolation]];
        elseif (str_contains($query,'AS unsafe')) $r=[['unsafe'=>0]];
        elseif (str_contains($query,'@@datadir')) $r=[['db'=>$this->wrongIdentity?'wrong':'oroconnect_func_test','port'=>3307,
            'datadir'=>'C:/Users/USER/Documents/oroconnect_recovery_isolated_3307/data/']];
        elseif (str_contains($query,'information_schema.tables')) { $keys=array_keys($this->rows);sort($keys);$r=array_map(static fn($t)=>['table_name'=>$t],$keys); }
        elseif (preg_match('/SELECT \* FROM `([a-z_]+)`/',$query,$m)) $r=array_values($this->rows[$m[1]]);
        else throw new RuntimeException('Unexpected model query.');
        return new SafetyStatement($this,$query,$r);
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false { return new SafetyStatement($this,$query); }
    public function beginTransaction(): bool {
        if ($this->beginFalse) return false;
        if ($this->tx) throw new RuntimeException('Nested model transaction.');
        $this->tx=true;$this->before=$this->rows;$this->sentinel=true;return true;
    }
    public function inTransaction(): bool { return $this->tx; }
    public function exec(string $statement): int|false {
        if (str_starts_with($statement,'RELEASE SAVEPOINT') && !$this->sentinel) throw new RuntimeException('Missing sentinel.');
        return 0;
    }
    public function rollBack(): bool {
        $this->rollbacks++;
        if ($this->rollbackThrows) throw new RuntimeException('Injected rollback failure.');
        if ($this->rollbackFalse) return false;
        if (!$this->retainAfterRollback) $this->rows=$this->before;
        $this->tx=false;return true;
    }
    public function commit(): bool {
        $this->commits++;$this->tx=false;
        if ($this->commitThrows) throw new RuntimeException('Lost commit acknowledgement.');
        return !$this->commitFalse;
    }
}
$checks=0;
$check=static function(bool $ok,string $label) use(&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    $checks++;echo 'PASS: '.$label.PHP_EOL;
};
$refused=static function(callable $fn,string $label) use($check): void {
    $failed=false;try { $fn(); } catch (RuntimeException $e) { $failed=true; }
    $check($failed,$label);
};
$root=sys_get_temp_dir().'/governance_safety_'.bin2hex(random_bytes(8));mkdir($root,0700);
$paths=[];
$make=static function(SafetyPdo $db) use($root,&$paths): GovernanceFixtureCleanup {
    $p=$root.'/receipt_'.count($paths).'.json';$paths[]=$p;return new GovernanceFixtureCleanup($db,$p);
};
$seed=static function(SafetyPdo $db): array {
    $db->rows['users'][10]=['id'=>10,'role'=>'admin','email'=>'synthetic-admin@example.invalid'];
    $db->rows['users'][11]=['id'=>11,'role'=>'resident','email'=>'synthetic-resident@example.invalid'];
    $db->rows['residents'][20]=['id'=>20,'user_id'=>11,'record_source'=>'admin_entry'];
    $db->rows['face_verification_logs'][30]=['id'=>30,'user_id'=>11,'matched_resident_id'=>20,'verification_status'=>'manually_approved'];
    return ['users'=>[10,11],'admins'=>[10],'residents'=>[20],'logs'=>[30]];
};
$enrichment=static function(SafetyPdo $db) use($seed): array {
    $roots=$seed($db);
    $db->rows['resident_field_history'][40]=['id'=>40,'user_id'=>11,'resident_id'=>20,'verification_log_id'=>30,
        'field_name'=>'address','proposed_value'=>'Synthetic proposed address','source'=>'registration_snapshot','approval_method'=>'manual','admin_id'=>10,'status'=>'pending','applied'=>0];
    $db->rows['verification_review_logs'][50]=['id'=>50,'verification_log_id'=>30,'admin_id'=>10,'action'=>'enrichment_context',
        'notes'=>json_encode(['version'=>1,'history_id'=>40,'state_hash'=>str_repeat('a',64),'proposal_hash'=>str_repeat('b',64)])];
    return $roots;
};
$applyEnrichment=static function(SafetyPdo $db): array {
    $db->rows['residents'][20]['address']='Synthetic proposed address';
    $db->rows['resident_field_history'][40]['applied']=1;$db->rows['resident_field_history'][40]['status']='applied';
    $db->rows['resident_field_history'][40]['decided_by']=10;
    $db->rows['admin_action_audit_logs'][60]=['id'=>60,'actor_user_id'=>10,'target_user_id'=>11,'action_type'=>'resident_enrichment_applied',
        'metadata_json'=>json_encode(['resident_id'=>20,'verification_log_id'=>30,'field_name'=>'address'])];
    $db->rows['verification_review_logs'][61]=['id'=>61,'verification_log_id'=>30,'admin_id'=>10,'action'=>'enrichment_approved'];
    $db->rows['verification_timelines'][62]=['id'=>62,'verification_log_id'=>30,'user_id'=>11,'event_type'=>'enrichment_applied'];
    return ['status'=>200,'json'=>['success'=>true,'data'=>['outcome'=>'applied','resident_id'=>20,'field_name'=>'address']]];
};
$f=['user'=>11,'resident'=>20,'log'=>30,'history'=>40];
try {
    $check(PDO::getAvailableDrivers()===[],'database-free verification runs with no PDO drivers');
    $db=new SafetyPdo();$g=FixtureRollbackGuard::begin($db);$db->rows['users'][10]=['id'=>10];$g->finish();
    $check($db->rows['users']===[] && $db->rollbacks===1,'confirmed rollback verifies fixture absence');
    $g->finish();$check($db->rollbacks===1,'duplicate confirmed rollback does not repeat a transaction operation');
    foreach (['rollbackFalse','rollbackThrows','retainAfterRollback'] as $fault) {
        $db=new SafetyPdo();$g=FixtureRollbackGuard::begin($db);$db->rows['users'][10]=['id'=>10];$db->$fault=true;
        $refused(fn()=>$g->finish(),$fault.' fails cleanup');
    }
    $db=new SafetyPdo();$g=FixtureRollbackGuard::begin($db);$db->tx=false;
    $refused(fn()=>$g->finish(),'missing original transaction rejected');
    $db=new SafetyPdo();$g=FixtureRollbackGuard::begin($db);$db->sentinel=false;
    $refused(fn()=>$g->finish(),'replacement transaction rejected by missing sentinel');
    $db=new SafetyPdo();$db->beginFalse=true;$refused(fn()=>FixtureRollbackGuard::begin($db),'unacknowledged begin rejected');
    $db=new SafetyPdo();$db->wrongIdentity=true;$refused(fn()=>FixtureRollbackGuard::begin($db),'wrong target rejected before begin');
    $db=new SafetyPdo();$db->rows['users'][2]=['id'=>2,'role'=>'resident'];$g=FixtureRollbackGuard::begin($db);
    $db->rows['users'][2]['role']='admin';$db->retainAfterRollback=true;
    $refused(fn()=>$g->finish(),'rollback must restore existing rows as well as remove fixtures');

    $db=new SafetyPdo();$db->rows['admin_action_audit_logs'][90]=['id'=>90,'action_type'=>'unrelated'];
    $g=$make($db);$g->setup(fn()=>$seed($db));$g->cleanup();
    $check(array_keys($db->rows['admin_action_audit_logs'])===[90] && $db->rows['users']===[],'exact setup IDs removed; unrelated audit preserved');
    $n=count($db->deletes);$g->cleanup();$check(count($db->deletes)===$n,'duplicate cleanup verifies absence without deleting again');
    foreach (['zeroAffected','deleteFailure','commitFalse','commitThrows'] as $fault) {
        $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$seed($db));$db->$fault=true;
        $refused(fn()=>$g->cleanup(),$fault.' prevents cleanup success');
        $n=count($db->deletes);$refused(fn()=>$g->cleanup(),'uncertain cleanup cannot be retried');
        $check(count($db->deletes)===$n,'refused retry issues no further deletes');
    }
    $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$seed($db));
    $db->rows['admin_action_audit_logs'][80]=['id'=>80,'actor_user_id'=>10,'target_user_id'=>11,'action_type'=>'unapproved'];
    $refused(fn()=>$g->cleanup(),'unreceipted audit rejected even with owned actor and target');
    $check($db->deletes===[],'all validation precedes first deletion');
    $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$seed($db));$db->rows['unknown_table'][44]=['id'=>44,'user_id'=>11];
    $refused(fn()=>$g->cleanup(),'unexpected dependent table rejected');
    $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$seed($db));
    $db->backlinks['users']=[['TABLE_NAME'=>'unknown_table','COLUMN_NAME'=>'user_id','REFERENCED_COLUMN_NAME'=>'id']];$db->unknownChildren=[44];
    $refused(fn()=>$g->cleanup(),'schema backlink outside receipt rejected');
    $db=new SafetyPdo();$g=$make($db);
    $refused(fn()=>$g->setup(function() use($db) { $db->rows['users'][10]=['id'=>10];throw new RuntimeException('Partial fixture.'); }),'partway setup failure is reported');
    $check($db->rows['users']===[],'partial setup rolls back with absence check');
    $g->cleanup();
    $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$seed($db));$g->startOperation();
    $refused(fn()=>$g->cleanup(),'unfinished HTTP operation retains fixtures');
    $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$seed($db));unlink(end($paths));
    $refused(fn()=>$g->cleanup(),'missing ownership journal rejected');
    $check(!str_contains((string)file_get_contents($paths[0]),'example.invalid'),'journal has IDs and hashes, no synthetic email values');

    $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$enrichment($db));$g->startOperation();
    $r=$applyEnrichment($db);$g->approved('enrichment',$r,$f,10);$g->cleanup();
    $check($db->rows['verification_review_logs']===[] && $db->rows['admin_action_audit_logs']===[],'confirmed enrichment audit and context receive exact-ID cleanup');
    foreach (['actor','target','action','metadata','review','extra','missing','changed_owner','unknown_outcome'] as $fault) {
        $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$enrichment($db));$g->startOperation();$r=$applyEnrichment($db);
        switch ($fault) {
            case 'actor':$db->rows['admin_action_audit_logs'][60]['actor_user_id']=99;break;
            case 'target':$db->rows['admin_action_audit_logs'][60]['target_user_id']=99;break;
            case 'action':$db->rows['admin_action_audit_logs'][60]['action_type']='unrelated';break;
            case 'metadata':$db->rows['admin_action_audit_logs'][60]['metadata_json']='{}';break;
            case 'review':$db->rows['verification_review_logs'][61]['admin_id']=99;break;
            case 'extra':$db->rows['admin_action_audit_logs'][63]=$db->rows['admin_action_audit_logs'][60];$db->rows['admin_action_audit_logs'][63]['id']=63;break;
            case 'missing':unset($db->rows['verification_review_logs'][61]);break;
            case 'changed_owner':$db->rows['resident_field_history'][40]['user_id']=99;break;
            case 'unknown_outcome':$r['status']=500;break;
        }
        $refused(fn()=>$g->approved('enrichment',$r,$f,10),$fault.' cannot acquire a success receipt');
        $refused(fn()=>$g->cleanup(),$fault.' retains all cleanup evidence');
        $check($db->deletes===[],$fault.' performs no deletion');
    }
    $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$seed($db));$g->startOperation();
    $g->unchanged([['status'=>409,'json'=>['success'=>false]]]);$g->cleanup();
    $check($db->rows['users']===[],'confirmed denial permits cleanup only with unchanged state');
    $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$seed($db));$g->startOperation();
    $db->rows['users'][11]['verification_status']='verified';
    $refused(fn()=>$g->unchanged([['status'=>409,'json'=>['success'=>false]]]),'denial with hidden database changes rejected');

    $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$seed($db));$g->startOperation();
    $db->rows['users'][11]['verification_status']='verified';$db->rows['residents'][20]['verification_status']='verified';
    $db->rows['face_verification_logs'][30]['reviewed_by']=10;
    foreach ([60=>'verification_review_approved',61=>'resident_masterlist_linked'] as $id=>$action) {
        $db->rows['admin_action_audit_logs'][$id]=['id'=>$id,'actor_user_id'=>10,'target_user_id'=>11,'action_type'=>$action,
            'metadata_json'=>json_encode(['verification_id'=>30,'resident_id'=>20])];
    }
    foreach ([70=>'approved',71=>'resident_masterlist_linked'] as $id=>$action)
        $db->rows['verification_review_logs'][$id]=['id'=>$id,'verification_log_id'=>30,'admin_id'=>10,'action'=>$action];
    foreach ([80=>'verification_approved',81=>'resident_masterlist_linked'] as $id=>$event)
        $db->rows['verification_timelines'][$id]=['id'=>$id,'user_id'=>11,'verification_log_id'=>30,'event_type'=>$event];
    $db->rows['resident_field_history'][90]=['id'=>90,'user_id'=>11,'resident_id'=>20,'verification_log_id'=>30,
        'field_name'=>'address','source'=>'registration_snapshot','approval_method'=>'manual','admin_id'=>10,'status'=>'applied','applied'=>1];
    $r=['status'=>200,'json'=>['success'=>true,'data'=>['verification_id'=>30,'verification_status'=>'manually_approved']]];
    $g->approved('review',$r,$f,10);$g->cleanup();
    $check($db->rows['verification_review_logs']===[] && $db->rows['resident_field_history']===[],'confirmed review histories and dependencies removed by exact receipt IDs');
    $db=new SafetyPdo();$g=$make($db);
    $refused(fn()=>$g->setup(function() use($db,$seed) { $roots=$seed($db);$roots['admins'][]=99;return $roots; }),
        'administrator ownership cannot reference an unreceipted account');
    $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$seed($db));$g->startOperation();
    $refused(fn()=>$g->approved('review',$r,$f,10),'success response without actual review changes is rejected');
    foreach (['commitFalse','commitThrows'] as $fault) {
        $db=new SafetyPdo();$g=$make($db);$db->$fault=true;
        $refused(fn()=>$g->setup(fn()=>$seed($db)),$fault.' during setup is not acknowledged');
        $refused(fn()=>$g->cleanup(),'uncertain setup never triggers destructive compensation');
        $check($db->deletes===[],'uncertain setup preserves fixture IDs and journal without deletion');
    }
    $db=new SafetyPdo();$db->rows['users'][11]=['id'=>11,'role'=>'resident','email'=>'preexisting@example.invalid'];$g=$make($db);
    $refused(fn()=>$g->setup(fn()=>$seed($db)),'setup cannot adopt or overwrite an existing account ID');
    $check($db->rows['users'][11]['email']==='preexisting@example.invalid','failed setup restores original account');
    $db=new SafetyPdo();$g=$make($db);$g->setup(fn()=>$seed($db));$p=end($paths);file_put_contents($p,'changed');
    $refused(fn()=>$g->cleanup(),'tampered private receipt refuses cleanup');
    $check($db->deletes===[],'tampered receipt makes zero deletion attempts');
    $db=new SafetyPdo();$db->isolation='READ-COMMITTED';
    $refused(fn()=>FixtureRollbackGuard::begin($db),'read committed cannot supply required cleanup range locks');
    $check(!$db->tx,'unsafe isolation rejected before a transaction or mutation');
    $db=new SafetyPdo();$db->isolation='SERIALIZABLE';$g=FixtureRollbackGuard::begin($db);$g->finish();
    $check($db->rollbacks===1,'serializable isolation retains confirmed rollback support');
} finally {
    foreach ($paths as $path) if (is_file($path)) unlink($path);
    rmdir($root);
}
echo "$checks governance fixture safety checks passed.\n";

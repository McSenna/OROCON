<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
/** Driver-free model: constructors never call PDO and SQL is interpreted in memory only. */
final class ResidentCreateMemoryStore
{
    public array $users=[7=>['id'=>7,'role'=>'admin','verification_status'=>'verified','auth_version'=>'0'],
        8=>['id'=>8,'role'=>'admin','verification_status'=>'verified','auth_version'=>'0']];
    public array $residents=[],$audits=[],$locks=[];
    public int $nextId=1978;
    public function __construct() {
        for ($id=1;$id<=1977;$id++) $this->residents[$id]=['id'=>$id,'first_name'=>'Baseline'.$id,'middle_name'=>null,
            'last_name'=>'Synthetic','suffix'=>null,'record_source'=>'existing_system','masterlist_status'=>'active','verification_status'=>'pending','user_id'=>null];
    }
}
final class ResidentCreateMemoryPdo extends PDO
{
    public ResidentCreateMemoryStore $store;
    public string $fault='';
    public bool $tx=false;
    public int $begins=0,$commits=0,$rollbacks=0;
    public $beforeActor=null,$beforeInsert=null;
    public array $pending=[],$pendingAudits=[];
    public int $lastId=0;
    public function __construct(?ResidentCreateMemoryStore $store=null) { $this->store=$store??new ResidentCreateMemoryStore(); }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
        $s=$this->prepare($query);$s->execute();return $s;
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false { return new ResidentCreateMemoryStatement($this,preg_replace('/\s+/',' ',trim($query))); }
    public function beginTransaction(): bool {
        $this->begins++;if ($this->fault==='begin_false') return false;
        if ($this->tx) throw new RuntimeException('Nested model transaction.');$this->tx=true;return true;
    }
    public function inTransaction(): bool { return $this->tx; }
    public function commit(): bool {
        $this->commits++;
        if ($this->fault==='commit_before') throw new RuntimeException('Injected commit rejection.');
        if ($this->fault==='commit_false') return false;
        $this->store->residents+=$this->pending;$this->store->audits=array_merge($this->store->audits,$this->pendingAudits);
        $this->pending=[];$this->pendingAudits=[];$this->tx=false;
        if ($this->fault==='commit_lost') throw new RuntimeException('Injected lost acknowledgement.');
        return true;
    }
    public function rollBack(): bool {
        $this->rollbacks++;if ($this->fault==='rollback_false') return false;
        if ($this->fault==='rollback_throw') throw new RuntimeException('Injected rollback failure.');
        $this->pending=[];$this->pendingAudits=[];$this->tx=false;return true;
    }
    public function lastInsertId(?string $name=null): string|false { return (string)$this->lastId; }
}
final class ResidentCreateMemoryStatement extends PDOStatement
{
    private array $rows=[];
    private int $count=0;
    public function __construct(private ResidentCreateMemoryPdo $db,private string $sql) {}
    private function insertedRow(array $params): array {
        if (!preg_match('/^INSERT INTO [a-z_]+ \(([^)]+)\) VALUES \((.+)\)$/D',$this->sql,$m)) throw new RuntimeException('Unsupported model INSERT.');
        $columns=array_map('trim',explode(',',$m[1]));$values=array_map('trim',explode(',',$m[2]));$out=[];
        if (count($columns)!==count($values)) throw new RuntimeException('Malformed model INSERT.');
        foreach ($columns as $i=>$column) {
            $v=$values[$i];
            if (str_starts_with($v,':') && array_key_exists(substr($v,1),$params)) $out[$column]=$params[substr($v,1)];
            elseif ($v==='NULL') $out[$column]=null;
            elseif ($v==='CURRENT_TIMESTAMP') $out[$column]='synthetic-db-timestamp';
            elseif (preg_match("/^'([^']*)'$/D",$v,$literal)) $out[$column]=$literal[1];
            else throw new RuntimeException('Unknown model SQL value.');
        }
        return $out;
    }
    public function execute(?array $params=null): bool {
        $p=[];foreach ($params??[] as $k=>$v) $p[is_string($k)?ltrim($k,':'):$k]=$v;
        $this->rows=[];$this->count=0;$db=$this->db;$sql=$this->sql;
        if (str_starts_with($sql,'SELECT DATABASE()')) {
            $this->rows=[str_contains($sql,'@@port')?['db'=>'oroconnect_func_test','port'=>3307,'datadir'=>'C:/Users/USER/Documents/oroconnect_recovery_isolated_3307/data/']:['database'=>'oroconnect_func_test']];
        } elseif ($sql==="SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='auth_version'") {
            // Model the current schema capability probe; no database is opened.
            $this->rows=[['count'=>1]];
        } elseif (str_contains($sql,'information_schema.TABLES')) {
            foreach (['users','residents','admin_action_audit_logs'] as $t) {
                if ($db->fault==='missing_table' && $t==='admin_action_audit_logs') continue;
                $this->rows[]=['TABLE_NAME'=>$t,'ENGINE'=>$db->fault==='unsafe_engine' && $t==='residents'?'MyISAM':'InnoDB'];
            }
        } elseif (str_contains($sql,'GET_LOCK(')) {
            if ($db->tx) throw new RuntimeException('Lock acquired too late.');
            $name=$p['name'];$owner=$db->store->locks[$name]??null;$ok=$db->fault!=='lock_timeout' && ($owner===null || $owner===spl_object_id($db));
            if ($ok) $db->store->locks[$name]=spl_object_id($db);$this->rows=[['locked'=>$ok?1:0]];
        } elseif (str_contains($sql,'RELEASE_LOCK(')) {
            $name=$p['name'];$ok=($db->store->locks[$name]??null)===spl_object_id($db);
            if ($ok) unset($db->store->locks[$name]);$this->rows=[['released'=>$ok?1:0]];
        } elseif (str_contains($sql,'FROM users WHERE id')) {
            if (!str_contains($sql,'FOR UPDATE') || !$db->tx) throw new RuntimeException('Actor not locked in transaction.');
            if ($db->beforeActor) { $fn=$db->beforeActor;$db->beforeActor=null;$fn(); }
            if (isset($db->store->users[$p['id']])) $this->rows=[$db->store->users[$p['id']]];
        } elseif (str_contains($sql,'FROM residents') && str_contains($sql,'WHERE id=')) {
            if ($db->fault==='read_failure') throw new RuntimeException('Injected read failure.');
            $row=$db->pending[$p['id']]??$db->store->residents[$p['id']]??null;if ($row) $this->rows=[$row];
        } elseif (str_contains($sql,'FROM residents')) {
            if (!$db->tx || !str_contains($sql,'FOR UPDATE')) throw new RuntimeException('Duplicate lookup is not a current locking read.');
            $this->rows=array_values($db->store->residents+$db->pending);
        } elseif (str_starts_with($sql,'INSERT INTO residents')) {
            if (!$db->tx) throw new RuntimeException('Insert outside transaction.');
            if ($db->beforeInsert) { $fn=$db->beforeInsert;$db->beforeInsert=null;$fn(); }
            if ($db->fault==='insert_false') return false;
            if ($db->fault==='insert_zero') return true;
            $id=$db->store->nextId++;$db->lastId=$id;
            $db->pending[$id]=$this->insertedRow($p)+['id'=>$id,'record_source'=>'existing_system','verification_status'=>'pending','user_id'=>null];$this->count=1;
        } elseif (str_starts_with($sql,'INSERT INTO admin_action_audit_logs')) {
            if (!$db->tx) throw new RuntimeException('Audit outside transaction.');
            if (in_array($db->fault,['audit_throw','rollback_false','rollback_throw'],true)) throw new RuntimeException('Injected audit failure.');
            if ($db->fault==='audit_false') return false;
            if ($db->fault==='audit_zero') return true;
            $db->pendingAudits[]=$this->insertedRow($p);$this->count=1;
        } else throw new RuntimeException('Unexpected model SQL; mutation rejected.');
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed { return array_shift($this->rows)??false; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {
        return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>reset($r),$this->rows):$this->rows;
    }
    public function fetchColumn(int $column=0): mixed { $r=array_shift($this->rows);return $r===null?false:(array_values($r)[$column]??false); }
    public function rowCount(): int { return $this->count; }
}

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

/** No PDO constructor/driver: executes only the explicitly modelled service SQL. */
class EnrichmentMemoryDatabase extends PDO
{
    public array $user = ['id'=>101,'name'=>'Synthetic','role'=>'resident','verification_status'=>'verified'];
    public array $resident = ['id'=>202,'user_id'=>101,'record_source'=>'admin_entry','masterlist_status'=>'active',
        'verification_status'=>'pending','address'=>null,'contact_number'=>'09000000000'];
    public array $log = ['id'=>303,'user_id'=>101,'matched_resident_id'=>202,'verification_status'=>'auto_approved',
        'masterlist_match_status'=>'possible_match','reviewed_at'=>'2026-10-20 00:00:00','reviewed_by'=>null];
    public array $history = [];
    public array $reviews = [];
    public array $writes = [];
    public bool $transaction = true;
    public bool $failAudit = false;
    public int $newestLog = 303;
    public int $revision = 1;
    protected ?array $saved = null;
    public function __construct() {}
    public function inTransaction(): bool { return $this->transaction; }
    public function beginTransaction(): bool {
        $this->saved = [$this->user,$this->resident,$this->log,$this->history,$this->reviews];
        $this->transaction = true; return true;
    }
    public function rollBack(): bool {
        if ($this->saved !== null) { [$this->user,$this->resident,$this->log,$this->history,$this->reviews] = $this->saved; }
        $this->transaction = false; return true;
    }
    public function commit(): bool { $this->transaction = false; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false { return new EnrichmentMemoryStatement($this,$query); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $s = $this->prepare($query); $s->execute(); return $s;
    }
    public function lastInsertId(?string $name = null): string|false { return (string)(array_key_last($this->history) ?? 0); }
    public function run(string $sql, array $p): array {
        $sql = preg_replace('/\s+/', ' ', trim($sql));
        $p = array_combine(array_map(static fn($k)=>ltrim((string)$k,':'),array_keys($p)),array_values($p));
        if (str_starts_with($sql,'SELECT role,verification_status FROM users')) {
            return [($p['id'] ?? 0) === 404 ? ['role'=>'admin','verification_status'=>'verified'] : $this->user];
        }
        if (str_starts_with($sql,'SELECT id,name,email,phone_number,role,verification_status')) return [$this->user];
        if (str_starts_with($sql,'SELECT * FROM residents')) return [$this->resident];
        if (str_starts_with($sql,'SELECT id FROM residents WHERE id =')) return [['id'=>$this->resident['id']]];
        if (str_starts_with($sql,'SELECT address FROM residents WHERE id =')) return [['address'=>$this->resident['address']]];
        if (str_starts_with($sql,'SELECT id,user_id,verification_status,matched_resident_id')) return [$this->log];
        if (str_starts_with($sql,'SELECT id FROM face_verification_logs')) return [['id'=>$this->newestLog]];
        if (str_starts_with($sql,'SELECT COALESCE(MAX(v.id),0)')) return [['revision'=>$this->revision]];
        if (str_starts_with($sql,'SELECT COUNT(*) AS n,COALESCE(MAX(id),0)')) {
            $applied = array_filter($this->history,static fn($r)=>(int)$r['applied']===1);
            return [['n'=>count($applied),'last_id'=>$applied ? max(array_keys($applied)) : 0]];
        }
        if (str_starts_with($sql,'SELECT u.verification_status AS ust')) return [['ust'=>$this->user['verification_status'],'ruid'=>$this->resident['user_id']]];
        if (str_starts_with($sql,'SELECT id, birthdate, place_of_birth')) return [$this->resident];
        if ($sql === 'SELECT COALESCE(MAX(id),0) FROM resident_field_history') return [['id'=>array_key_last($this->history) ?? 0]];
        if (str_starts_with($sql,'SELECT id FROM resident_field_history WHERE resident_id =')) {
            return array_values(array_filter($this->history,static fn($r)=>$r['resident_id']===$p['resident_id'] && $r['verification_log_id']===$p['log_id'] && $r['field_name']===$p['field_name']));
        }
        if (str_starts_with($sql,'INSERT INTO resident_field_history')) {
            $id = count($this->history)+1;
            $this->history[$id] = ['id'=>$id,'resident_id'=>$p['resident_id'],'user_id'=>$p['user_id'],
                'verification_log_id'=>$p['log_id'],'field_name'=>$p['field_name'],'previous_value'=>$p['previous_value'],
                'proposed_value'=>$p['proposed_value'],'applied'=>$p['applied'],'status'=>$p['status'],
                'source'=>$p['source'],'approval_method'=>$p['method'],'admin_id'=>$p['admin_id']];
            $this->writes[] = 'history'; return [];
        }
        if (str_starts_with($sql,"SELECT id FROM resident_field_history WHERE resident_id=:resident")) {
            return array_values(array_filter($this->history,static fn($r)=>$r['resident_id']===$p['resident'] && $r['verification_log_id']===$p['log'] && $r['id']>$p['start_id'] && in_array($r['status'],['pending','conflict'],true)));
        }
        if (str_starts_with($sql,'SELECT * FROM resident_field_history')) return isset($this->history[$p['id']]) ? [$this->history[$p['id']]] : [];
        if (str_starts_with($sql,'INSERT INTO verification_review_logs')) {
            if ($this->failAudit) throw new RuntimeException('Injected audit failure.');
            $this->reviews[] = $p; $this->writes[] = 'review'; return [];
        }
        if (str_starts_with($sql,'SELECT notes FROM verification_review_logs')) {
            return array_map(static fn($r)=>['notes'=>$r['notes']],array_values(array_filter($this->reviews,static fn($r)=>$r['log_id']===$p['id'] && $r['action']==='enrichment_context')));
        }
        if (preg_match('/^UPDATE residents SET ([a-z_]+) = :value WHERE id = :id LIMIT 1$/D',$sql,$m)) {
            $this->resident[$m[1]] = $p['value']; $this->writes[] = 'resident'; return [];
        }
        if (str_starts_with($sql,'UPDATE resident_field_history SET status =')) {
            $r = &$this->history[$p['id']]; $r['status']=$p['status']; $r['applied']=$p['applied'];
            $this->writes[] = 'decision'; return [];
        }
        if (str_starts_with($sql,'INSERT INTO verification_timelines') || str_starts_with($sql,'INSERT INTO admin_action_audit_logs')) {
            $this->writes[] = 'audit'; return [];
        }
        throw new LogicException('Unmodelled SQL in database-free test.');
    }
}
final class EnrichmentMemoryStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private EnrichmentMemoryDatabase $db, private string $sql) {}
    public function execute(?array $params = null): bool { $this->rows=$this->db->run($this->sql,$params ?? []); return true; }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed { return array_shift($this->rows) ?? false; }
    public function fetchColumn(int $column=0): mixed { $row=$this->fetch(); return $row===false ? false : array_values($row)[$column]; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $mode===PDO::FETCH_COLUMN ? array_map(static fn($r)=>array_values($r)[0],$this->rows) : $this->rows; }
    public function rowCount(): int { return 1; }
}

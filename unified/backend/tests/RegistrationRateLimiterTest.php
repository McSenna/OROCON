<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
require_once __DIR__.'/../services/RegistrationRateLimiter.php';
final class SusRateStatement extends PDOStatement {
    private array $rows=[];
    public function __construct(private SusRatePdo $db,private string $sql) {}
    public function execute(?array $params=null): bool { $this->rows=$this->db->run($this->sql,$params??[]);return true; }
    public function fetchColumn(int $column=0): mixed { $r=array_shift($this->rows);return $r===null?false:array_values($r)[$column]; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>array_values($r)[0],$this->rows):$this->rows; }
}
final class SusRatePdo extends PDO {
    public array $events=[],$trace=[];
    public string $fault='';
    public bool $active=false;
    private array $backup=[];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool { $this->trace[]='BEGIN';$this->backup=$this->events;$this->active=true;return true; }
    public function commit(): bool { $this->trace[]='COMMIT';if($this->fault==='commit')return false;$this->active=false;return true; }
    public function rollBack(): bool { $this->events=$this->backup;$this->active=false;$this->trace[]='ROLLBACK';return true; }
    public function prepare(string $query,array $options=[]): PDOStatement|false { return new SusRateStatement($this,$query); }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false { $s=$this->prepare($query);$s->execute();return $s; }
    public function run(string $sql,array $p): array {
        $this->trace[]=$sql;
        if ($this->fault!=='' && str_contains($sql,$this->fault)) throw new PDOException('Synthetic private failure.');
        if ($sql==='SELECT DATABASE()') return [['db'=>'synthetic_only']];
        if (str_contains($sql,'GET_LOCK')) return [['locked'=>1]];
        if (str_contains($sql,'RELEASE_LOCK')) return [['released'=>1]];
        if (str_starts_with($sql,'SELECT TIMESTAMPDIFF')) {
            if (!str_contains($sql,'FOR UPDATE') || !$this->active) throw new LogicException('Current locking read required.');
            $rows=array_values(array_filter($this->events,static fn($r)=>in_array($r['scope'],[$p['scope'],$p['legacy']],true)&&$r['subject']===$p['subject']));
            usort($rows,static fn($a,$b)=>$a['remaining']<=>$b['remaining']);return array_map(static fn($r)=>['remaining'=>$r['remaining']],$rows);
        }
        if (str_starts_with($sql,'INSERT INTO rate_limit_events')) { $this->events[]=$p+['remaining'=>3600];return []; }
        if (str_starts_with($sql,'DELETE FROM rate_limit_events')) return [];
        throw new LogicException('Unexpected SQL.');
    }
}
$checks=0;
$check=static function(bool $ok,string $label) use(&$checks): void { if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++; };
$db=new SusRatePdo();
for($n=0;$n<10;$n++)$check(RegistrationRateLimiter::check($db,"participant$n@synthetic.invalid",'ip:synthetic','otp')['ok'],'normal OTP quota '.$n);
$before=$db->events;$r=RegistrationRateLimiter::check($db,'next@synthetic.invalid','ip:synthetic','otp');
$check($r['status']===429&&$r['retry_after']===3600&&$db->events===$before,'rejected events do not extend the bucket');
$check(RegistrationRateLimiter::check($db,'first@synthetic.invalid','ip:synthetic','submit')['ok'],'final submission uses independent IP operation');
$db=new SusRatePdo();
for($n=0;$n<5;$n++)$check(RegistrationRateLimiter::check($db,'same@synthetic.invalid','ip:'.$n,'otp')['ok'],'per-email quota remains five');
$r=RegistrationRateLimiter::check($db,'same@synthetic.invalid','ip:new','submit');$check($r['status']===429&&count($db->events)===10,'email quota combines operations and is independent of IP');
$db=new SusRatePdo();for($n=0;$n<12;$n++)$db->events[]=['scope'=>'registration_submit','subject'=>'ip:old','remaining'=>100+$n];
$before=$db->events;$r=RegistrationRateLimiter::check($db,'fresh@synthetic.invalid','ip:old','otp');
$check($r['status']===429&&$r['retry_after']===103&&$before===$db->events,'legacy history retained and correct quota-recovery order statistic used');
foreach (['SELECT TIMESTAMPDIFF','INSERT INTO rate_limit_events','commit'] as $fault) {
    $db=new SusRatePdo();$db->fault=$fault;$r=RegistrationRateLimiter::check($db,'fresh@synthetic.invalid','ip:new','otp');
    $check($r['status']===503&&$db->events===[]&&!$db->active,'storage failure rolls back both buckets: '.$fault);
}
$db=new SusRatePdo();$db->fault='DELETE FROM rate_limit_events';$r=RegistrationRateLimiter::check($db,'fresh@synthetic.invalid','ip:new','otp');
$check($r['ok']&&count($db->events)===2&&!$db->active,'expired housekeeping failure preserves a confirmed admission');
$db=new SusRatePdo();$db->active=true;$check(RegistrationRateLimiter::check($db,'fresh@synthetic.invalid','ip:new','otp')['status']===503&&$db->trace===[],'rate locks cannot be acquired inside business transaction');
$db=new SusRatePdo();$check(RegistrationRateLimiter::check($db,'invalid','ip:new','otp')['status']===503&&$db->trace===[],'invalid internal recipient never reaches storage');
$check(RegistrationRateLimiter::check($db,'fresh@synthetic.invalid','ip:new','admin_otp')['status']===503,'unrelated operations cannot use registration relaxation');
echo "$checks registration rate checks passed (memory PDO; concurrency covered separately by native HTTP runner).\n";

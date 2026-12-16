<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
if (PDO::getAvailableDrivers() !== []) throw new RuntimeException('This regression must run without a PDO database driver.');
require_once __DIR__ . '/../services/AppointmentWorkflowService.php';

final class RejectionPdo extends PDO {
    public array $row; public array $audits=[]; public bool $transaction=false; public bool $failAudit=false; public bool $race=false; private ?array $snapshot=null;
    public function __construct() { $this->row=['reason'=>'FICTIONAL legacy rejection','id'=>12,'user_id'=>8,'appointment_date'=>'2099-02-05','start_time'=>'09:00:00','end_time'=>'09:30:00','status'=>'pending','rejection_reason'=>null]; }
    public function beginTransaction(): bool { $this->snapshot=[$this->row,$this->audits]; $this->transaction=true; return true; }
    public function commit(): bool { $this->transaction=false; $this->snapshot=null; return true; }
    public function rollBack(): bool { [$this->row,$this->audits]=$this->snapshot; $this->snapshot=null; $this->transaction=false; return true; }
    public function getAttribute(int $attribute):mixed{return 'mysql';}
    public function inTransaction(): bool { return $this->transaction; }
    public function prepare(string $query,array $options=[]): PDOStatement|false { return new RejectionStatement($this,$query); }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false { $s=new RejectionStatement($this,$query); $s->execute(); return $s; }
}
final class RejectionStatement extends PDOStatement {
    private array $rows=[]; private int $affected=0;
    public function __construct(private RejectionPdo $pdo,private string $sql) {}
    public function execute(?array $params=null): bool {
        $p=$params??[]; $this->rows=[]; $this->affected=0;
        if (str_contains($this->sql,'SELECT appointment_date FROM appointments')) { if ($this->pdo->race) $this->pdo->row['status']='approved'; $this->rows[]=['appointment_date'=>$this->pdo->row['appointment_date']]; }
        elseif (str_contains($this->sql,'SELECT role,verification_status FROM users')) $this->rows[]=['role'=>'admin','verification_status'=>'verified'];
        elseif (str_contains($this->sql,'SELECT GET_LOCK')) $this->rows[]=['lock'=>1];
        elseif (str_contains($this->sql,'SELECT RELEASE_LOCK')) $this->rows[]=['release'=>1];
        elseif (str_contains($this->sql,'SELECT * FROM appointments')) $this->rows[]=$this->pdo->row;
        elseif (str_contains($this->sql,'UPDATE appointments SET status=:status,rejection_reason=:reason')) {
            if ($this->pdo->row['status']===($p['expected']??null)) { $this->pdo->row['status']=$p['status']; $this->pdo->row['rejection_reason']=$p['reason']; $this->affected=1; }
        }
        elseif (str_contains($this->sql,"SELECT id FROM admin_action_audit_logs")) {}
        elseif (str_contains($this->sql,'INSERT INTO user_notifications')) {$this->affected=1;}
        elseif (str_contains($this->sql,'INSERT INTO admin_action_audit_logs')) { if ($this->pdo->failAudit) throw new RuntimeException('audit injected'); $this->pdo->audits[]=$p; $this->affected=1; }
        elseif (str_contains($this->sql,'SELECT DATABASE()')) $this->rows[]=['database'=>'unit_test'];
        else throw new RuntimeException('Unexpected SQL in rejection test.');
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed { return array_shift($this->rows)?:false; }
    public function fetchColumn(int $column=0): mixed { $row=array_shift($this->rows); return !$row?false:(array_values($row)[$column]??false); }
    public function rowCount(): int { return $this->affected; }
}

$checks=0; $check=static function(bool $ok,string $label) use(&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); ++$checks; };
$pdo=new RejectionPdo();
try { AppointmentWorkflowService::status($pdo,5,['id'=>12,'status'=>'rejected','expected_status'=>'pending']); $check(false,'reason is mandatory before transaction'); }
catch (AppointmentWorkflowException $e) { $check($e->httpStatus===422 && !$pdo->transaction && $pdo->audits===[],'missing reason rejected without mutation'); }
$pdo=new RejectionPdo(); $result=AppointmentWorkflowService::status($pdo,5,['id'=>12,'status'=>'rejected','expected_status'=>'pending','rejection_reason'=>'  Missing information  ']);
$check($result['appointment']['status']==='rejected' && $result['appointment']['rejection_reason']==='Missing information' && !$pdo->transaction,'valid pending rejection commits with normalized reason');
$check(count(array_filter($pdo->audits,fn($a)=>$a[':action_type']==='appointment_status_changed'))===1 && str_contains($pdo->audits[0][':metadata_json'],'"rejection_reason":"Missing information"'),'rejection reason is part of the mandatory audit');
$pdo=new RejectionPdo(); $pdo->failAudit=true;
try { AppointmentWorkflowService::status($pdo,5,['id'=>12,'status'=>'rejected','expected_status'=>'pending','rejection_reason'=>'Review incomplete']); $check(false,'audit failure aborts rejection'); }
catch (RuntimeException $e) { $check($e->getMessage()==='audit injected' && $pdo->row['status']==='pending' && $pdo->row['rejection_reason']===null && $pdo->audits===[] && !$pdo->transaction,'audit failure rolls status/reason back atomically'); }
$pdo=new RejectionPdo(); $pdo->row['status']='approved';
try { AppointmentWorkflowService::status($pdo,5,['id'=>12,'status'=>'rejected','expected_status'=>'approved','rejection_reason'=>'Not allowed']); $check(false,'approved appointment cannot be rejected'); }
catch (AppointmentWorkflowException $e) { $check($e->httpStatus===422 && $pdo->row['status']==='approved' && $pdo->audits===[],'non-pending appointment remains unchanged'); }
$pdo=new RejectionPdo(); $pdo->race=true;
try { AppointmentWorkflowService::status($pdo,5,['id'=>12,'status'=>'rejected','expected_status'=>'pending','rejection_reason'=>'Race']); $check(false,'stale review cannot overwrite newer status'); }
catch (AppointmentWorkflowException $e) { $check($e->httpStatus===409 && $pdo->row['status']==='approved' && $pdo->audits===[],'stale expected status is rejected before mutation'); }
echo "$checks database-free appointment rejection atomicity checks passed.\n";

<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
if (PDO::getAvailableDrivers() !== []) throw new RuntimeException('This model suite must run without a PDO database driver.');
require_once __DIR__ . '/../services/AppointmentWorkflowService.php';

final class CancellationMemoryPdo extends PDO {
    public array $user=['role'=>'resident','verification_status'=>'verified'];
    public array $appointment=[];
    public array $audits=[];
    public bool $transaction=false;
    public bool $failAudit=false;
    public bool $failCommit=false;
    public bool $failBegin=false;
    public bool $failRollback=false;
    public bool $failLock=false;
    public bool $missUpdate=false;
    private ?array $snapshot=null;
    public function __construct() {}
    public function beginTransaction(): bool { if ($this->failBegin) return false; $this->snapshot=[$this->appointment,$this->audits]; $this->transaction=true; return true; }
    public function commit(): bool { if (!$this->transaction || $this->failCommit) return false; $this->transaction=false; $this->snapshot=null; return true; }
    public function rollBack(): bool { if (!$this->transaction || $this->failRollback) return false; [$this->appointment,$this->audits]=$this->snapshot; $this->transaction=false; $this->snapshot=null; return true; }
    public function getAttribute(int $attribute):mixed{return 'mysql';}
    public function inTransaction(): bool { return $this->transaction; }
    public function prepare(string $query,array $options=[]): PDOStatement|false { return new CancellationMemoryStatement($this,$query); }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false { $statement=new CancellationMemoryStatement($this,$query); $statement->execute(); return $statement; }
}
final class CancellationMemoryStatement extends PDOStatement {
    private array $rows=[];
    private int $affected=0;
    public function __construct(private CancellationMemoryPdo $pdo,private string $sql) {}
    public function execute(?array $params=null): bool {
        $p=$params??[]; $this->rows=[]; $this->affected=0;
        if (str_contains($this->sql,'SELECT role,verification_status FROM users')) {
            if (in_array((int)($p['id']??$p[':id']??0),[7,8],true)) $this->rows[]=$this->pdo->user;
        } elseif (str_contains($this->sql,'SELECT appointment_date FROM appointments')) {
            $id=(int)($p['id']??$p[':id']??0); $actor=(int)($p['user']??$p[':user']??0);
            if ((int)$this->pdo->appointment['id']===$id && (int)$this->pdo->appointment['user_id']===$actor) $this->rows[]=['appointment_date'=>$this->pdo->appointment['appointment_date']];
        } elseif (str_contains($this->sql,'SELECT GET_LOCK')) {
            $this->rows[]=['lock_result'=>$this->pdo->failLock?0:1];
        } elseif (str_contains($this->sql,'SELECT RELEASE_LOCK')) {
            $this->rows[]=['release_result'=>1];
        } elseif (str_contains($this->sql,'SELECT * FROM appointments')) {
            if ((int)($p['id']??$p[':id']??0)===(int)$this->pdo->appointment['id']) $this->rows[]=$this->pdo->appointment;
        } elseif (str_contains($this->sql,"UPDATE appointments SET status='cancelled'")) {
            if (!$this->pdo->missUpdate && (int)($p['id']??$p[':id']??0)===(int)$this->pdo->appointment['id']
                && (int)($p['user']??$p[':user']??0)===(int)$this->pdo->appointment['user_id']
                && ($p['status']??$p[':status']??null)===$this->pdo->appointment['status']) {
                $this->pdo->appointment['status']='cancelled'; $this->affected=1;
            }
        } elseif (str_contains($this->sql,"SELECT id FROM admin_action_audit_logs")) {
        } elseif (str_contains($this->sql,'INSERT INTO user_notifications')) { $this->affected=1;
        } elseif (str_contains($this->sql,'INSERT INTO admin_action_audit_logs')) {
            if ($this->pdo->failAudit) throw new RuntimeException('Injected audit failure.');
            $this->pdo->audits[]=$p; $this->affected=1;
        } elseif (str_contains($this->sql,'SELECT DATABASE()')) {
            $this->rows[]=['database'=>'oroconnect_func_test'];
        } else throw new RuntimeException('Unexpected model SQL.');
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed { return array_shift($this->rows)?:false; }
    public function fetchColumn(int $column=0): mixed {
        $row=array_shift($this->rows); if ($row===false || $row===null) return false;
        return array_values($row)[$column]??false;
    }
    public function rowCount(): int { return $this->affected; }
}

$checks=0;
$check=static function(bool $ok,string $label) use(&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); ++$checks; };
$newPdo=static function(string $status='pending') : CancellationMemoryPdo {
    $pdo=new CancellationMemoryPdo();
    $future=(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->modify('+1 day');
    $pdo->appointment=['reason'=>'FICTIONAL cancellation','id'=>42,'user_id'=>7,'appointment_date'=>$future->format('Y-m-d'),'start_time'=>$future->format('H:i:00'),'end_time'=>$future->modify('+30 minutes')->format('H:i:00'),'status'=>$status];
    return $pdo;
};
$pdo=$newPdo();
$invalidId=$newPdo();
try { AppointmentWorkflowService::cancel($invalidId,7,'not-an-id'); $check(false,'malformed id is rejected'); } catch (AppointmentWorkflowException $e) { $check($e->httpStatus===422 && !$invalidId->transaction && $invalidId->appointment['status']==='pending','invalid cancellation id is rejected before opening a transaction'); }
$result=AppointmentWorkflowService::cancel($pdo,7,42);
$check($result['appointment']['status']==='cancelled' && !$result['replayed'] && !$pdo->transaction,'cancellation commits and returns the owned appointment');
$check(count(array_filter($pdo->audits,fn($a)=>$a[':action_type']==='appointment_status_changed'))===1 && ($pdo->audits[0][':action_type']??null)==='appointment_status_changed','cancellation writes exactly one status audit');
$check(($pdo->audits[0][':metadata_json']??'')!=='' && str_contains($pdo->audits[0][':metadata_json'],'"cancellation_source":"resident"'),'audit records resident cancellation source');
$before=count($pdo->audits);$repeat=AppointmentWorkflowService::cancel($pdo,7,42);$check($repeat['replayed']&&count($pdo->audits)===$before,'repeat cancellation returns original result without duplicate audit or notice');
$wrongOwner=$newPdo();
try { AppointmentWorkflowService::cancel($wrongOwner,8,42); $check(false,'another resident cannot identify appointment'); } catch (AppointmentWorkflowException $e) { $check($e->httpStatus===404 && $wrongOwner->audits===[],'foreign appointment is concealed and unchanged'); }
foreach ([['role'=>'admin','verification_status'=>'verified'],['role'=>'resident','verification_status'=>'suspended']] as $user) {
    $denied=$newPdo(); $denied->user=$user;
    try { AppointmentWorkflowService::cancel($denied,7,42); $check(false,'unauthorized account is rejected'); } catch (AppointmentWorkflowException $e) { $check($e->httpStatus===403 && $denied->appointment['status']==='pending','wrong role or suspended resident cannot cancel'); }
}
$auditFailure=$newPdo(); $auditFailure->failAudit=true;
try { AppointmentWorkflowService::cancel($auditFailure,7,42); $check(false,'audit failure aborts cancellation'); } catch (RuntimeException $e) { $check($e->getMessage()==='Injected audit failure.' && $auditFailure->appointment['status']==='pending' && $auditFailure->audits===[] && !$auditFailure->transaction,'audit failure rolls the status update back'); }
$lockFailure=$newPdo(); $lockFailure->failLock=true;
try { AppointmentWorkflowService::cancel($lockFailure,7,42); $check(false,'busy date lock aborts cancellation'); } catch (AppointmentWorkflowException $e) { $check($e->httpStatus===409 && $lockFailure->appointment['status']==='pending','lock conflict leaves appointment unchanged'); }
$lostRace=$newPdo(); $lostRace->missUpdate=true;
try { AppointmentWorkflowService::cancel($lostRace,7,42); $check(false,'zero-row update is rejected'); } catch (AppointmentWorkflowException $e) { $check($e->httpStatus===409 && $lostRace->appointment['status']==='pending' && $lostRace->audits===[],'unexpected affected-row count aborts cancellation and audit'); }
$commitFailure=$newPdo(); $commitFailure->failCommit=true;
try { AppointmentWorkflowService::cancel($commitFailure,7,42); $check(false,'unacknowledged commit is reported as failure'); } catch (RuntimeException $e) { $check(str_contains($e->getMessage(),'commit was not acknowledged') && $commitFailure->appointment['status']==='pending' && $commitFailure->audits===[] && !$commitFailure->transaction,'unacknowledged commit rolls back modeled changes'); }
$beginFailure=$newPdo(); $beginFailure->failBegin=true;
try { AppointmentWorkflowService::cancel($beginFailure,7,42); $check(false,'unacknowledged transaction begin is reported as failure'); } catch (RuntimeException $e) { $check(str_contains($e->getMessage(),'begin was not acknowledged') && !$beginFailure->transaction && $beginFailure->appointment['status']==='pending','failed transaction begin performs no mutation'); }
$rollbackFailure=$newPdo(); $rollbackFailure->failAudit=true; $rollbackFailure->failRollback=true;
try { AppointmentWorkflowService::cancel($rollbackFailure,7,42); $check(false,'unacknowledged rollback is reported as uncertain failure'); } catch (RuntimeException $e) { $check(str_contains($e->getMessage(),'rollback was not acknowledged') && $rollbackFailure->transaction && !$rollbackFailure->audits,'failed rollback is surfaced instead of claimed as safe'); }
$approved=$newPdo('approved');
$check(AppointmentWorkflowService::cancel($approved,7,42)['appointment']['status']==='cancelled','approved future appointment can be cancelled');
try { AppointmentWorkflowService::cancel($newPdo('completed'),7,42); $check(false,'completed appointment cannot be cancelled'); } catch (AppointmentWorkflowException $e) { $check($e->httpStatus===409,'completed appointment remains ineligible'); }
echo "$checks database-free cancellation atomicity checks passed.\n";

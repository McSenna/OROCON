<?php
/** Service fault harness with real multipart; never an ordinary HTTP test switch. */
declare(strict_types=1);
$mode=getenv('OROCONNECT_COMPLAINT_TRANSACTION_FAULT');
if (PHP_SAPI!=='cgi-fcgi' || !in_array($mode,['success','begin_false','commit_false','commit_lost','rollback_ok','rollback_false','rollback_throw','rollback_committed_throw'],true)
    || !str_starts_with($_SERVER['REMOTE_ADDR']??'','phase5h-')) { http_response_code(403); exit; }
require_once __DIR__ . '/../../helpers/func_test_guard.php';
require_once __DIR__ . '/../../services/ComplaintWorkflowService.php';
$config=oroconnect_func_boot();
if ($config['db_host']!=='127.0.0.1' || $config['db_port']!=='3307' || $config['db_name']!=='oroconnect_func_test' || $config['db_user']!=='oroconnect_func') { http_response_code(403); exit; }
final class Phase5hComplaintFaultPdo extends PDO {
    public string $mode='';
    public bool $fault=false;
    public ?string $reference=null;
    public int $actor=0;
    private function remember(): void {
        $q=parent::prepare('SELECT image FROM complaints WHERE user_id=? ORDER BY id DESC LIMIT 1'); $q->execute([$this->actor]);
        $ref=$q->fetchColumn(); if (is_string($ref)) $this->reference=$ref;
    }
    public function beginTransaction(): bool {
        if ($this->mode==='begin_false') { $this->fault=true; return false; }
        return parent::beginTransaction();
    }
    public function commit(): bool {
        $this->remember();
        if ($this->mode==='commit_false') { $this->fault=true; return false; }
        if ($this->mode==='commit_lost') { $this->fault=true; parent::commit(); throw new RuntimeException('Synthetic commit acknowledgement lost.'); }
        return parent::commit();
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (str_starts_with($this->mode,'rollback_') && str_contains($query,'INSERT INTO admin_action_audit_logs')) {
            $this->fault=true; $this->remember(); throw new RuntimeException('Synthetic audit failure.');
        }
        return parent::prepare($query,$options);
    }
    public function rollBack(): bool {
        if ($this->mode==='rollback_false') return false;
        if ($this->mode==='rollback_throw') throw new RuntimeException('Synthetic rollback acknowledgement lost.');
        if ($this->mode==='rollback_committed_throw') { parent::commit(); throw new RuntimeException('Synthetic rollback outcome unknown.'); }
        return parent::rollBack();
    }
    public function settle(): void { if ($this->inTransaction()) parent::rollBack(); }
}
$pdo=new Phase5hComplaintFaultPdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$identity=$pdo->query('SELECT @@port AS port,DATABASE() AS db,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
if ((int)$identity['port']!==3307 || $identity['db']!=='oroconnect_func_test'
    || strtolower(str_replace('\\','/',$identity['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') { http_response_code(403); exit; }
$pdo->actor=(int)($_POST['user_id']??0);
$s=$pdo->prepare("SELECT id FROM users WHERE id=? AND name='OC06 Synthetic' AND email LIKE 'oc06-%@example.invalid'"); $s->execute([$pdo->actor]);
if (!$s->fetchColumn()) { http_response_code(403); exit; }
$pdo->mode=$mode; $success=false;
try { ComplaintWorkflowService::create($pdo,$pdo->actor,$_POST,$_FILES['image']??null); $success=true; }
catch (Throwable $e) { /* Only synthetic observations are returned, never exception diagnostics. */ }
$q=$pdo->query('SELECT image FROM complaints WHERE user_id=' . $pdo->actor . ' ORDER BY id DESC LIMIT 1'); $ref=$q->fetchColumn();
if (is_string($ref)) $pdo->reference=$ref;
$exists=false;
if ($pdo->reference!==null) { try { $exists=is_file(ComplaintEvidenceService::resolve($pdo->reference)['path']); } catch (ComplaintWorkflowException $e) {} }
$result=['success'=>$success,'fault'=>$pdo->fault,'reference'=>$pdo->reference,'file_exists'=>$exists,'transaction_open'=>$pdo->inTransaction(),'row_visible'=>is_string($ref)];
$pdo->settle();
header('Content-Type: application/json'); echo json_encode($result,JSON_THROW_ON_ERROR);

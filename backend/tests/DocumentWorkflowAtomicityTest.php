<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/support/WorkflowFixtureSet.php';
require_once __DIR__ . '/../services/DocumentWorkflowService.php';

final class Oc11FailurePdo extends PDO
{
    public ?string $failOn=null;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if ($this->failOn!==null && str_contains($query,$this->failOn)) { throw new RuntimeException('Injected document persistence outage.'); }
        return parent::prepare($query,$options);
    }
}
oc05FunctionalDatabase(); $config=oroconnect_func_load_config();
$pdo=new Oc11FailurePdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
    $config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$checks=0; $users=[]; $fixtures=new WorkflowFixtureSet($pdo); $testCompleted=false; $testFailure=null;
$check=static function(bool $ok,string $label) use(&$checks): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    ++$checks; echo 'PASS: ' . $label . PHP_EOL;
};
$snapshot=static function() use($pdo): array {
    return array_map(static fn($table)=>(int)$pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn(),
        ['document_requests','business_clearance_details','document_request_status_log','admin_action_audit_logs']);
};
try {
    $fixtures->documentTypes();
    $admin=oc06User($pdo,'admin'); $users[]=$admin;
    $user=oc06User($pdo); $users[]=$user;
    $business=['application_type'=>'new','business_name'=>'OC11 synthetic','business_location'=>'Synthetic location',
        'owner_manager'=>'Synthetic owner','postal_address'=>'Synthetic postal address'];
    foreach (['INSERT INTO document_request_status_log','INSERT INTO admin_action_audit_logs'] as $failure) {
        $before=$snapshot(); $pdo->failOn=$failure; $failed=false;
        try { DocumentWorkflowService::create($pdo,$user,$user,null,'Barangay Business Clearance','New Business Registration',$business,'online',null,'new_business_registration',null); }
        catch (RuntimeException $e) { $failed=$e->getMessage()==='Injected document persistence outage.'; }
        finally { $pdo->failOn=null; }
        $check($failed && !$pdo->inTransaction() && $snapshot()===$before,'request, business details and history roll back when ' . $failure . ' fails');
    }
    $created=DocumentWorkflowService::create($pdo,$user,$user,null,'Barangay Business Clearance','New Business Registration',$business,'online',null,'new_business_registration',null);
    $id=(int)$created['request']['id'];
    $check((int)$pdo->query('SELECT COUNT(*) FROM business_clearance_details WHERE document_request_id=' . $id)->fetchColumn()===1,'valid business request commits its details together');
    $original=$pdo->query('SELECT * FROM document_requests WHERE id=' . $id)->fetch(PDO::FETCH_ASSOC); $before=$snapshot();
    $pdo->failOn='INSERT INTO admin_action_audit_logs'; $failed=false;
    try { DocumentWorkflowService::updateStatus($pdo,$admin,$id,'approved','pending','Synthetic notes'); }
    catch (RuntimeException $e) { $failed=$e->getMessage()==='Injected document persistence outage.'; }
    finally { $pdo->failOn=null; }
    $check($failed && !$pdo->inTransaction() && $snapshot()===$before
        && $pdo->query('SELECT * FROM document_requests WHERE id=' . $id)->fetch(PDO::FETCH_ASSOC)===$original,
        'audit outage rolls back status, notes, processor, timestamp and history');
    $pdo->beginTransaction(); $pdo->failOn='INSERT INTO admin_action_audit_logs'; $failed=false;
    try { DocumentWorkflowService::updateStatus($pdo,$admin,$id,'approved','pending','Synthetic savepoint'); }
    catch (RuntimeException $e) { $failed=true; }
    finally { $pdo->failOn=null; }
    $check($failed && $pdo->inTransaction() && $snapshot()===$before
        && $pdo->query('SELECT status FROM document_requests WHERE id=' . $id)->fetchColumn()==='pending',
        'caller-owned transaction also rolls back the failed mutation to its savepoint');
    if (!$pdo->rollBack() || $pdo->inTransaction()) throw new RuntimeException('Document savepoint fixture rollback unconfirmed.');
    $pdo->exec("UPDATE users SET verification_status='suspended' WHERE id=$admin"); $blocked=false;
    try { DocumentWorkflowService::updateStatus($pdo,$admin,$id,'approved','pending',''); }
    catch (DocumentWorkflowException $e) { $blocked=$e->httpStatus===403; }
    $check($blocked && $snapshot()===$before,'mutation service rechecks revoked administrator authorization');
    $expected=['pending'=>['pending','in_progress','approved','rejected'], 'in_progress'=>['in_progress','approved','rejected','ready_for_pickup'],
        'approved'=>['approved','ready_for_pickup'], 'rejected'=>['rejected'], 'ready_for_pickup'=>['ready_for_pickup','released'], 'released'=>['released']];
    foreach (DocumentQueueService::STATUSES as $from) foreach (DocumentQueueService::STATUSES as $to) {
        $check(DocumentWorkflowService::canTransition($from,$to)===in_array($to,$expected[$from],true), 'existing transition policy ' . $from . ' -> ' . $to);
    }
    $testCompleted=true;
} catch (Throwable $e) {
    $testFailure=$e; throw $e;
} finally {
    if (!$testCompleted) throw new RuntimeException('Document test incomplete; retain fixtures and reconcile using the private run receipt.',0,$testFailure);
    AcceptanceExecutionGate::requireLegacy('database');
    $pdo->failOn=null;
    if ($pdo->inTransaction() && !$pdo->rollBack()) throw new RuntimeException('Document rollback unconfirmed; retain fixtures.');
    foreach ($users as $user) {
        $pdo->prepare('DELETE FROM document_requests WHERE created_by=:actor OR user_id=:user')->execute(['actor'=>$user,'user'=>$user]);
        $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=:actor OR target_user_id=:user')->execute(['actor'=>$user,'user'=>$user]);
        $pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$user]);
    }
    $fixtures->cleanup();
}
echo "$checks atomicity and transition checks passed.\n";

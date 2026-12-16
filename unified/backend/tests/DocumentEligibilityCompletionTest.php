<?php
declare(strict_types=1);
require __DIR__.'/DocumentComplianceTest.php';require_once __DIR__.'/../services/DocumentEligibilityService.php';
$start=$checks;
foreach(['request_source TEXT','created_by INTEGER','updated_at TEXT','admin_notes TEXT','processed_at TEXT','approved_by INTEGER']as $column)$db->exec('ALTER TABLE document_requests ADD COLUMN '.$column);
$db->exec('CREATE TABLE document_request_status_log(id INTEGER PRIMARY KEY,document_request_id INTEGER,previous_status TEXT,new_status TEXT,actor_id INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
foreach(['actor_user_id INTEGER','target_user_id INTEGER','metadata_json TEXT']as $column)$db->exec('ALTER TABLE admin_action_audit_logs ADD COLUMN '.$column);
$authority->grants[1][]='documents.eligibility';
$db->exec("UPDATE document_requests SET status='pending' WHERE id=100");
$source=new class implements DocumentEligibilitySource {
    public string $outcome='eligible';public bool $bad=false;public int $calls=0;
    public function evaluate(array $context):array{$this->calls++;return ['context'=>$this->bad?[]:$context,'outcome'=>$this->outcome,
        'reason_code'=>'fictional_source_check','evidence_sha256'=>hash('sha256','FICTIONAL-ONLY'),'expires_at'=>time()+60];}
};
$svc=new DocumentEligibilityService($db,$compliance,$authority,$source);
rejects(fn()=>$svc->evaluate(2,100,'eligibility-test-001'),'resident cannot assert own eligibility',403);
rejects(fn()=>(new DocumentEligibilityService($db,$compliance,$authority))->evaluate(1,100,'eligibility-test-001'),'absent approved source denied',503);
$source->bad=true;rejects(fn()=>$svc->evaluate(1,100,'eligibility-test-001'),'wrong request/policy/context source binding denied',409);
check((int)$db->query('SELECT COUNT(*) FROM document_eligibility_decisions')->fetchColumn()===0,'invalid source transaction rolled back');
$source->bad=false;$v=$svc->evaluate(1,100,'eligibility-test-001');
check(!$v['automatically_approved']&&$db->query('SELECT status FROM document_requests WHERE id=100')->fetchColumn()==='pending','eligible source cannot override disabled automatic policy');
$calls=$source->calls;check($svc->evaluate(1,100,'eligibility-test-001')['replayed']&&$source->calls===$calls,'same bound operation never dispatches source twice');
$db->exec("UPDATE residents SET last_name='CHANGED' WHERE id=1");rejects(fn()=>$svc->evaluate(1,100,'eligibility-test-001'),'replay cannot reuse changed identity',409);$db->exec("UPDATE residents SET last_name='SAMPLE' WHERE id=1");
$newSettings=$settings;$newSettings['services'][$type]['automatic_approval_enabled']=true;
$newPolicy=new DocumentServicePolicy($newSettings,true);$newCompliance=new DocumentComplianceService($db,$newPolicy,$authority);
request($db,$s,102,$type);$db->beginTransaction();$newCompliance->bindCreatedRequest(102,$newPolicy->sha256);$db->commit();
$newInput=array_replace($input,['expected_check_id'=>null,'operation_id'=>'auto-document-check-0001']);$newCompliance->recordRequester(1,102,$newInput);
$auto=new DocumentEligibilityService($db,$newCompliance,$authority,$source);$v=$auto->evaluate(1,102,'auto-document-eval-0001');
check($v['automatically_approved']&&$db->query('SELECT status FROM document_requests WHERE id=102')->fetchColumn()==='approved','fictional eligible source plus approved policy automatically approves document, never releases');
check((int)$db->query('SELECT COUNT(*) FROM document_request_status_log WHERE document_request_id=102')->fetchColumn()===1,'automatic transition has immutable status audit');
check((int)$db->query("SELECT COUNT(*) FROM admin_action_audit_logs WHERE action_type='document_request_status_changed'")->fetchColumn()===1,'strict administrative audit part of transaction');
check($auto->evaluate(1,102,'auto-document-eval-0001')['replayed'],'successful approval idempotence');
check($newCompliance->view(2,102)['eligibility_history'][0]['outcome']==='eligible','owner can inspect recorded eligibility reason without source evidence disclosure');
request($db,$s,103,$type);$db->beginTransaction();$newCompliance->bindCreatedRequest(103,$newPolicy->sha256);$db->commit();$newCompliance->recordRequester(1,103,array_replace($newInput,['operation_id'=>'auto-negative-check-001']));
$source->outcome='manual_review';$v=$auto->evaluate(1,103,'auto-negative-eval-0001');
check(!$v['automatically_approved']&&$db->query('SELECT status FROM document_requests WHERE id=103')->fetchColumn()==='pending','uncertain source remains pending');
request($db,$s,104,$type);$db->beginTransaction();$newCompliance->bindCreatedRequest(104,$newPolicy->sha256);$db->commit();$newCompliance->recordRequester(1,104,array_replace($newInput,['operation_id'=>'auto-rollback-check-001']));
$source->outcome='eligible';$db->exec("CREATE TRIGGER fictional_audit_failure BEFORE INSERT ON admin_action_audit_logs WHEN NEW.action_type='document_request_status_changed' BEGIN SELECT RAISE(ABORT,'SYNTHETIC AUDIT FAILURE'); END");
rejects(fn()=>$auto->evaluate(1,104,'auto-rollback-eval-0001'),'strict audit failure stops automatic document approval');
check($db->query('SELECT status FROM document_requests WHERE id=104')->fetchColumn()==='pending'&&(int)$db->query('SELECT COUNT(*) FROM document_eligibility_decisions WHERE request_id=104')->fetchColumn()===0,'decision/status both roll back on audit failure');
$db->exec('DROP TRIGGER fictional_audit_failure');
check((int)$db->query("SELECT COUNT(*) FROM users WHERE verification_status='verified'")->fetchColumn()===4,'document eligibility never activates resident accounts');
echo json_encode(['status'=>'PASS','additional_checks'=>$checks-$start,'total_checks'=>$checks,'database'=>'SQLite in-memory synthetic','actual_issuer_source'=>'NOT CONFIGURED','native_locking'=>'NOT TESTED']),PHP_EOL;

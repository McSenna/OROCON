<?php
declare(strict_types=1);
// Reuse the exercised in-memory engine fixture, with its result retained explicitly.
ob_start();require __DIR__.'/ScheduledEmailQueueTest.php';$base=json_decode(trim(ob_get_clean()),true,flags:JSON_THROW_ON_ERROR);
if (($base['status']??null)!=='PASS') exit(2);
require_once __DIR__.'/../services/scheduled/ScheduledEmailWorker.php';
$baseChecks=$checks;$checks=0;$key=str_repeat('a',64);
[$db,$auth,$queue]=fixture();$id=$queue->create(1,input(),$key)['id'];
$rows=$queue->states(1);qc(count($rows)===1&&$rows[0]['can_cancel']&&!$rows[0]['delivery_confirmed'],'pending operator state');
qc(array_keys($rows[0])===['id','dispatch_state','due_at_utc','started_at_utc','updated_at_utc','completed_at_utc','can_cancel','delivery_confirmed','automatic_retry_available'],'operator projection excludes message, recipient, hashes and claim token');
qc($queue->states(1,$id)===[],'bounded cursor excludes previous page');
foreach ([[-1,50],[0,0],[0,101]] as [$after,$limit]) qdeny(fn()=>$queue->states(1,$after,$limit),'invalid operator page denied');
$auth->admin=false;qdeny(fn()=>$queue->states(1),'operator read requires administrator');qdeny(fn()=>$queue->cancel(1,$id),'cancel requires administrator');$auth->admin=true;
$before=countq($db,'admin_action_audit_logs');$cancel=$queue->cancel(1,$id);
qc($cancel['dispatch_state']==='cancelled'&&!$cancel['replayed'],'pending cancellation succeeds');
qc($db->query('SELECT status FROM scheduled_notifications')->fetchColumn()==='cancelled'&&countq($db,'admin_action_audit_logs')===$before+1,'source, claim and cancellation audit persist together');
qc($queue->cancel(1,$id)['replayed']&&countq($db,'admin_action_audit_logs')===$before+1,'cancellation replay adds no audit or send');
$auth->clock=new DateTimeImmutable('2026-12-09T02:00:00Z');$transport=new QueueFixtureTransport();
qc($queue->due()===[]&&!$queue->dispatch($id,$transport)['provider_called']&&$transport->calls===0,'cancelled schedule suppressed');
qdeny(fn()=>$queue->cancel(1,999),'unenrolled record cannot be cancelled');
foreach (['dispatching','accepted','rejected','unknown'] as $state) {
    $db->prepare('UPDATE scheduled_email_dispatches SET state=?')->execute([$state]);
    qdeny(fn()=>$queue->cancel(1,$id),'reserved/completed outcome cancellation refused');
    qc(!$queue->states(1)[0]['can_cancel']&&!$queue->states(1)[0]['automatic_retry_available'],'no misleading retry/cancel for '.$state);
}
[$db,$auth,$queue]=fixture();$id=$queue->create(1,input(),$key)['id'];
$db->exec("CREATE TRIGGER synthetic_cancel_audit BEFORE INSERT ON admin_action_audit_logs BEGIN SELECT RAISE(ABORT,'SYNTHETIC'); END");
qdeny(fn()=>$queue->cancel(1,$id),'failed audit refuses cancellation');
qc($queue->states(1)[0]['dispatch_state']==='pending'&&$db->query('SELECT status FROM scheduled_notifications')->fetchColumn()==='pending','failed cancellation rolls both states back');

function batchFixture(): array {
    [$db,$auth,$queue]=fixture();
    foreach (['a','b','c'] as $letter) $queue->create(1,input(),str_repeat($letter,64));
    $auth->clock=new DateTimeImmutable('2026-12-09T02:00:00Z');return [$db,$auth,$queue];
}
[$db,$auth,$queue]=batchFixture();$transport=new QueueFixtureTransport();$worker=new ScheduledEmailWorker($queue,$transport);
$report=$worker->run(2);qc($report['selected']===2&&$report['processed']===2&&$report['provider_calls']===2&&$transport->calls===2,'one pass obeys maximum batch');
qc($report['outcomes']===['accepted'=>2]&&!$report['automatic_retry']&&!$report['delivery_confirmed'],'worker reports SMTP acceptance truthfully');
qc($worker->run(2)['provider_calls']===1&&$transport->calls===3,'next pass selects only remaining pending record');
$auth->worker=false;qdeny(fn()=>$worker->run(),'denied admission does not report successful empty work');$auth->worker=true;
foreach ([[0,30],[21,30],[1,0],[1,121],[1,NAN],[1,INF]] as [$limit,$seconds]) qdeny(fn()=>$worker->run($limit,$seconds),'worker bounds enforced');

[$db,$auth,$queue]=batchFixture();$transport=new QueueFixtureTransport('unknown');$ticks=[0.0,0.0,31.0];
$worker=new ScheduledEmailWorker($queue,$transport,static function()use(&$ticks):float{return array_shift($ticks);});
$report=$worker->run(3,30);qc($report['processed']===1&&$report['stop_reason']==='BETWEEN_HANDOFF_DEADLINE'&&$transport->calls===1,'between-handoff budget stops remaining work');
qc($queue->states(1)[0]['dispatch_state']==='unknown'&&count($queue->due())===2,'uncertain handoff never returned to pending');
[$db,$auth,$queue]=batchFixture();$transport=new QueueFixtureTransport();$transport->observe=static function()use($db):void{$db->failCommit=true;};
$report=(new ScheduledEmailWorker($queue,$transport))->run(3);$db->failCommit=false;
qc($report['stop_reason']==='QUEUE_OPERATION_UNCONFIRMED'&&$transport->calls===1&&$report['provider_calls']===null&&$report['attempted']===1,'completion uncertainty stops batch without claiming zero provider calls');
qc($queue->states(1)[0]['dispatch_state']==='dispatching'&&count($queue->due())===2,'unconfirmed completion remains reserved');
$worker=new ScheduledEmailWorker($queue,$transport,static fn():float=>NAN);qdeny(fn()=>$worker->run(),'invalid monotonic clock rejected');
echo json_encode(['status'=>'PASS','operator_worker_checks'=>$checks,'inherited_queue_checks'=>$baseChecks,
    'scope'=>'SQLITE_MEMORY_FICTIONAL_OPERATOR_AND_SINGLE_PASS_WORKER','real_provider_calls'=>0,
    'production_database_changes'=>0,'http_composition'=>'NOT_TESTED_BY_THIS_SUITE','worker_enabled'=>false]),PHP_EOL;

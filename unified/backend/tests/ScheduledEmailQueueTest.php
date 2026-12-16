<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==['sqlite']) exit(2);
require_once __DIR__.'/../services/scheduled/ScheduledEmailQueue.php';

final class QueueFixturePdo extends PDO
{
    public bool $failCommit=false;
    public function __construct() {parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
    public function commit(): bool {return $this->failCommit?false:parent::commit();}
}
final class QueueFixtureAuthorization implements ScheduledEmailAuthorization
{
    public bool $admin=true,$worker=true;public int $workerChecks=0;public ?int $denyAfter=null;
    public bool $originator=true;public int $originatorChecks=0;public ?int $originatorDenyAfter=null;
    public DateTimeImmutable $clock;
    public function __construct() {$this->clock=new DateTimeImmutable('2026-12-09T00:00:00Z');}
    public function requireAdministrator(PDO $db,int $actor): void {if(!$this->admin||$actor!==1)throw new RuntimeException('SYNTHETIC_ADMIN_DENIED');}
    public function requireWorker(PDO $db): void {++$this->workerChecks;if(!$this->worker||($this->denyAfter!==null&&$this->workerChecks>$this->denyAfter))throw new RuntimeException('SYNTHETIC_WORKER_DENIED');}
    public function requireOriginator(PDO $db,int $actor):void {++$this->originatorChecks;if(!$this->originator||($this->originatorDenyAfter!==null&&$this->originatorChecks>$this->originatorDenyAfter))throw new ScheduledEmailOriginatorDenied('SYNTHETIC_ORIGINATOR_REVOKED');}
    public function now(): DateTimeImmutable {return $this->clock;}
}
final class QueueFixtureTransport implements ScheduledEmailTransport
{
    public int $calls=0;public array $sent=[];public ?Closure $observe=null;
    public function __construct(public string $result='accepted',public bool $throws=false) {}
    public function send(string $recipient,string $subject,string $html): string {
        ++$this->calls;$this->sent[]=[$recipient,$subject,$html];if($this->observe)($this->observe)();
        if($this->throws)throw new RuntimeException('SYNTHETIC_PROVIDER_UNCERTAIN');return $this->result;
    }
}
$checks=0;
function qc(bool $ok,string $label): void {global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function qdeny(callable $work,string $label): void {try{$work();}catch(Throwable){qc(true,$label);return;}throw new RuntimeException('FAIL not refused: '.$label);}
function fixture(): array {
    $db=new QueueFixturePdo();$db->exec("PRAGMA foreign_keys=ON;
        CREATE TABLE users(id INTEGER PRIMARY KEY);INSERT INTO users VALUES(1);
        CREATE TABLE scheduled_notifications(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,type TEXT,recipient TEXT,payload_json TEXT,template_type TEXT,scheduled_for TEXT,status TEXT);
        CREATE TABLE admin_action_audit_logs(id INTEGER PRIMARY KEY,action_type TEXT,actor_user_id INTEGER,target_user_id INTEGER,metadata_json TEXT);
        CREATE TABLE scheduled_email_dispatches(schedule_id INTEGER PRIMARY KEY REFERENCES scheduled_notifications(id),requested_by INTEGER REFERENCES users(id),request_key TEXT,request_sha256 TEXT,payload_sha256 TEXT,due_at_utc TEXT,state TEXT,claim_token TEXT,started_at_utc TEXT,updated_at_utc TEXT,completed_at_utc TEXT,UNIQUE(requested_by,request_key));");
    $auth=new QueueFixtureAuthorization();return [$db,$auth,new ScheduledEmailQueue($db,$auth)];
}
function input(): array {return ['type'=>'email','recipient'=>'fictional@example.invalid','subject'=>'SYNTHETIC subject','message'=>'SYNTHETIC <not html>','scheduled_for'=>'2026-12-09T09:00'];}
function countq(PDO $db,string $table): int {return (int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();}
[$db,$auth,$queue]=fixture();$key=str_repeat('a',64);$first=$queue->create(1,input(),$key);$id=$first['id'];
qc($first['dispatch_state']==='pending'&&!$first['replayed'],'new schedule enrolled');
qc(countq($db,'scheduled_notifications')===1&&countq($db,'scheduled_email_dispatches')===1&&countq($db,'admin_action_audit_logs')===1,'source, durable claim and audit created together');
qc($db->query('SELECT due_at_utc FROM scheduled_email_dispatches')->fetchColumn()==='2026-12-09 01:00:00','Manila due time converted to explicit UTC');
qc($queue->due()===[],'future schedule is not due');
$transport=new QueueFixtureTransport();qc(!$queue->dispatch($id,$transport)['provider_called']&&$transport->calls===0,'not due never invokes provider');
$again=$queue->create(1,input(),$key);qc($again['replayed']&&$again['id']===$id&&countq($db,'scheduled_notifications')===1,'same-key replay does not duplicate');
qdeny(fn()=>$queue->create(1,array_replace(input(),['message'=>'changed']),$key),'changed replay rejected');
$auth->clock=new DateTimeImmutable('2026-12-09T01:00:00Z');qc($queue->due()===[$id],'due boundary is inclusive UTC');
qc($queue->create(1,input(),$key)['replayed'],'committed replay reconciles even after original due time');
$transport->observe=function()use($db,$queue,$id):void {
    qc(!$db->inTransaction(),'provider runs outside database transaction');
    qc($db->query('SELECT state FROM scheduled_email_dispatches')->fetchColumn()==='dispatching','durable dispatch reservation precedes provider');
    $other=new QueueFixtureTransport();qc(!$queue->dispatch($id,$other)['provider_called']&&$other->calls===0,'second dispatcher suppressed by committed claim');
};
$sent=$queue->dispatch($id,$transport);qc($sent['dispatch_state']==='accepted'&&!$sent['delivery_confirmed']&&$transport->calls===1,'provider accepted not equated with receipt');
qc($transport->sent[0]===['fictional@example.invalid','SYNTHETIC subject','SYNTHETIC &lt;not html&gt;'],'stored text escaped and exact recipient retained');
qc($db->query('SELECT status FROM scheduled_notifications')->fetchColumn()==='sent','accepted status preserves legacy vocabulary');
qc($queue->due()===[]&&!$queue->dispatch($id,$transport)['provider_called']&&$transport->calls===1,'accepted schedule cannot be resent');

foreach (['rejected','unknown','invalid_result','throw'] as $outcome) {
    [$db,$auth,$queue]=fixture();$id=$queue->create(1,input(),$key)['id'];$auth->clock=new DateTimeImmutable('2026-12-09T02:00:00Z');
    $transport=new QueueFixtureTransport($outcome,$outcome==='throw');$result=$queue->dispatch($id,$transport);
    $expected=$outcome==='rejected'?'rejected':'unknown';
    qc($result['dispatch_state']===$expected&&!$result['delivery_confirmed'],'exact conservative provider outcome: '.$outcome);
    qc($queue->due()===[]&&!$queue->dispatch($id,$transport)['provider_called']&&$transport->calls===1,'no automatic replay of outcome: '.$outcome);
    qc($db->query('SELECT status FROM scheduled_notifications')->fetchColumn()===($expected==='rejected'?'failed':'pending'),'uncertain delivery preserves source without claiming sent: '.$outcome);
}
[$db,$auth,$queue]=fixture();$before=countq($db,'scheduled_notifications');$auth->admin=false;
qdeny(fn()=>$queue->create(1,input(),$key),'admin authorization required');qc(countq($db,'scheduled_notifications')===$before,'denied create no writes');
$auth->admin=true;
foreach ([['recipient'=>'malformed'],['type'=>'sms','recipient'=>'+639000000000'],['scheduled_for'=>'tomorrow']] as $bad)qdeny(fn()=>$queue->create(1,array_replace(input(),$bad),$key),'invalid/SMS/ambiguous-time creation refused');
$db->exec("CREATE TRIGGER synthetic_reject_audit BEFORE INSERT ON admin_action_audit_logs BEGIN SELECT RAISE(ABORT,'SYNTHETIC_AUDIT_FAILURE'); END");
qdeny(fn()=>$queue->create(1,input(),$key),'audit failure refuses creation');
qc(countq($db,'scheduled_notifications')===0&&countq($db,'scheduled_email_dispatches')===0&&!$db->inTransaction(),'audit failure rolls back source and claim');
$db->exec('DROP TRIGGER synthetic_reject_audit');$db->failCommit=true;qdeny(fn()=>$queue->create(1,input(),$key),'unconfirmed create commit rejected');
qc(countq($db,'scheduled_notifications')===0&&countq($db,'scheduled_email_dispatches')===0,'failed create commit rollback');
$db->failCommit=false;$id=$queue->create(1,input(),$key)['id'];$auth->clock=new DateTimeImmutable('2026-12-09T02:00:00Z');
$auth->worker=false;$transport=new QueueFixtureTransport();qdeny(fn()=>$queue->dispatch($id,$transport),'worker admission required before dispatch');qc($transport->calls===0,'worker denied without provider call');$auth->worker=true;
$db->exec("UPDATE scheduled_notifications SET recipient='changed@example.invalid'");qdeny(fn()=>$queue->dispatch($id,$transport),'source digest change rejected');qc($transport->calls===0,'changed payload no provider call');
$db->exec("UPDATE scheduled_notifications SET recipient='fictional@example.invalid',user_id=NULL");
qdeny(fn()=>$queue->dispatch($id,$transport),'source owner change rejected');qc($transport->calls===0,'changed owner no provider call');
$db->exec('UPDATE scheduled_notifications SET user_id=1');
$db->exec("UPDATE scheduled_notifications SET recipient='fictional@example.invalid',status='cancelled'");
qc($queue->dispatch($id,$transport)['dispatch_state']==='cancelled'&&$transport->calls===0,'cancelled source suppresses enrolled delivery');
$db->exec("INSERT INTO scheduled_notifications(type,recipient,payload_json,template_type,scheduled_for,status)VALUES('email','legacy@example.invalid','{}','legacy','2000-01-01','pending')");
qdeny(fn()=>$queue->dispatch((int)$db->lastInsertId(),$transport),'legacy record is not implicitly enrolled');qc($queue->due()===[],'legacy pending record not scanned by worker');

[$db,$auth,$queue]=fixture();$id=$queue->create(1,input(),$key)['id'];$auth->clock=new DateTimeImmutable('2026-12-09T02:00:00Z');$transport=new QueueFixtureTransport();
$transport->observe=function()use($db):void{$db->failCommit=true;};
qdeny(fn()=>$queue->dispatch($id,$transport),'completion persistence failure never returns confirmed delivery');$db->failCommit=false;
qc($db->query('SELECT state FROM scheduled_email_dispatches')->fetchColumn()==='dispatching','unconfirmed completion leaves durable reservation');
qc(!$queue->dispatch($id,$transport)['provider_called']&&$transport->calls===1,'completion failure cannot resend');
[$db,$auth,$queue]=fixture();$id=$queue->create(1,input(),$key)['id'];$auth->clock=new DateTimeImmutable('2026-12-09T02:00:00Z');
$auth->denyAfter=2;$transport=new QueueFixtureTransport();$result=$queue->dispatch($id,$transport);
qc($result['dispatch_state']==='unknown'&&!$result['provider_called']&&$transport->calls===0,'revoked handoff admission preserves suppression without false provider telemetry');
$auth->denyAfter=null;qdeny(fn()=>$queue->due(21),'bounded batch enforced');

[$db,$auth,$queue]=fixture();$id=$queue->create(1,input(),$key)['id'];$auth->clock=new DateTimeImmutable('2026-12-09T02:00:00Z');
$auth->originator=false;$transport=new QueueFixtureTransport();$result=$queue->dispatch($id,$transport);
qc($result['dispatch_state']==='cancelled'&&!$result['provider_called']&&$transport->calls===0,'revoked originating administrator cancels before reservation');
qc($db->query('SELECT status FROM scheduled_notifications')->fetchColumn()==='cancelled'&&countq($db,'admin_action_audit_logs')===2,'revoked originator cancellation and audit commit together');
[$db,$auth,$queue]=fixture();$id=$queue->create(1,input(),$key)['id'];$auth->clock=new DateTimeImmutable('2026-12-09T02:00:00Z');
$auth->originatorDenyAfter=1;$transport=new QueueFixtureTransport();$result=$queue->dispatch($id,$transport);
qc($result['dispatch_state']==='rejected'&&!$result['provider_called']&&$transport->calls===0,'revocation after reservation refuses provider handoff');
qc($queue->due()===[]&&$db->query('SELECT status FROM scheduled_notifications')->fetchColumn()==='failed','refused originator is never automatically requeued');
echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'SQLITE_MEMORY_FICTIONAL_QUEUE_ENGINE','real_provider_calls'=>0,
    'production_database_changes'=>0,'worker_enabled'=>false,'mariadb_concurrency'=>'NOT_TESTED_BY_THIS_SUITE','smtp_transport'=>'NOT_TESTED_BY_THIS_SUITE','historical_backfill'=>false]),PHP_EOL;

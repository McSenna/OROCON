<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['sqlite'])exit(2);
require_once __DIR__.'/../services/AdministrativeRecordService.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT,created_at TEXT);
 CREATE TABLE residents(id INTEGER PRIMARY KEY,user_id INTEGER,resident_code TEXT,first_name TEXT,middle_name TEXT,last_name TEXT,suffix TEXT,verification_status TEXT,masterlist_status TEXT,created_at TEXT);
 CREATE TABLE document_requests(id INTEGER PRIMARY KEY,resident_id INTEGER,user_id INTEGER,document_type TEXT,status TEXT,created_at TEXT);
 CREATE TABLE appointments(id INTEGER PRIMARY KEY,resident_id INTEGER,user_id INTEGER,status TEXT,created_at TEXT);
 CREATE TABLE complaints(id INTEGER PRIMARY KEY,resident_id INTEGER,user_id INTEGER,status TEXT,created_at TEXT);
 CREATE TABLE document_request_status_log(id INTEGER PRIMARY KEY,document_request_id INTEGER,new_status TEXT,created_at TEXT);
 CREATE TABLE admin_action_audit_logs(id INTEGER PRIMARY KEY,action_type TEXT,metadata_json TEXT,created_at TEXT);');
$db->exec("INSERT INTO users VALUES(1,'admin','verified','2026-01-01'),(2,'resident','verified','2026-02-01'),(3,'resident','verified','2026-02-02'),(4,'admin','pending','2026-02-01');
 INSERT INTO residents VALUES(10,2,'FICTIONAL-A','SAME',NULL,'NAME',NULL,'verified','active','2026-01-01'),(11,3,'FICTIONAL-B','SAME',NULL,'NAME',NULL,'verified','active','2026-01-01'),(12,NULL,'FICTIONAL-C','EMPTY',NULL,'RESIDENT',NULL,'unverified','active','2026-01-01');
 INSERT INTO appointments VALUES(1,10,2,'approved','2026-12-01 16:00:00'),(2,NULL,2,'completed','2026-12-02 00:00:00'),(3,11,3,'pending','2026-12-03 00:00:00'),(4,10,3,'approved','2026-12-04 00:00:00'),(5,10,NULL,'cancelled','2026-12-05 00:00:00');
 INSERT INTO document_requests VALUES(1,10,2,'Barangay Certification','released','2026-12-01 15:59:59'),(2,10,2,'Certificate of Indigency','approved','2026-12-03 00:00:00');
 INSERT INTO complaints VALUES(1,10,2,'resolved','2026-12-02 00:00:00'),(2,10,2,'closed','2026-12-04 00:00:00');
 INSERT INTO document_request_status_log VALUES(1,1,'approved','2026-12-02 00:00:00'),(2,1,'released','2026-12-03 01:00:00'),(3,1,'released','2026-12-03 02:00:00');");
$stmt=$db->prepare('INSERT INTO admin_action_audit_logs VALUES(?,?,?,?)');
$stmt->execute([1,'appointment_status_changed',json_encode(['appointment_id'=>2,'new_status'=>'completed']),'2026-12-04 00:00:00']);
$stmt->execute([2,'complaint_status_changed',json_encode(['complaint_id'=>1,'new_status'=>'resolved','private'=>'MUST NOT LEAK']),'2026-12-05 00:00:00']);
$stmt->execute([3,'complaint_response_changed',json_encode(['complaint_id'=>2,'new_status'=>'closed']),'2026-12-06 00:00:00']);
$checks=0;
function ok(bool $pass,string $message):void{global $checks;if(!$pass)throw new RuntimeException($message);++$checks;}
function denies(Closure $call,int $code):void{try{$call();}catch(DocumentWorkflowException $e){ok($e->httpStatus===$code,'wrong denial');return;}throw new RuntimeException('expected denial');}
$s=new AdministrativeRecordService($db);$v=$s->residentUsage(1,10);
ok($v['contract']==='resident-service-history.v1'&&$v['snapshot_consistent'],'contract and snapshot');
ok($v['summary']['total_transactions']===7,'exact service records, no audit join inflation');
ok($v['summary']['services']['appointments']['total']===3,'explicit and uniquely linked historical rows, conflict excluded');
ok($v['summary']['services']['documents']['total']===2&&$v['summary']['services']['complaints']['total']===2,'three service totals');
ok($v['summary']['services']['appointments']['statuses']->approved===1&&$v['summary']['services']['appointments']['statuses']->cancelled===1,'saved status breakdown');
ok($v['profile']['registration_date']==='2026-02-01','registration is actual account date');
ok($v['summary']['most_recent']['reference']==='APT-00000005','actual lifetime latest record');
ok(!str_contains(json_encode($v),'MUST NOT LEAK'),'no raw audit metadata or complaint text');
ok(count(array_unique(array_map(fn($r)=>$r['service'].':'.$r['transaction_id'],$v['transactions'])))===7,'one row per service transaction');
foreach(['DOC-00000001'=>'2026-12-03 02:00:00','APT-00000002'=>'2026-12-04 00:00:00','C-00000001'=>'2026-12-05 00:00:00','C-00000002'=>null,'DOC-00000002'=>null]as $ref=>$expected){
 $r=$s->residentUsage(1,10,['q'=>$ref]);ok($r['pagination']['total']===1&&$r['transactions'][0]['reference']===$ref,'exact service-bound reference');ok($r['transactions'][0]['completed_at']===$expected,'actual terminal audit or unknown');
}
$legacyComplaint=$s->residentUsage(1,10,['q'=>'CMP-00000001']);
ok($legacyComplaint['pagination']['total']===1&&$legacyComplaint['transactions'][0]['reference']==='C-00000001','legacy history search retains the established complaint workflow reference');
$filtered=$s->residentUsage(1,10,['service'=>'documents','status'=>'approved']);ok($filtered['pagination']['total']===1&&$filtered['summary']['total_transactions']===7,'filters never relabel lifetime totals');
ok($s->residentUsage(1,10,['from'=>'2026-12-02','through'=>'2026-12-02'])['pagination']['total']===3,'Manila half-open day boundaries');
ok($s->residentUsage(1,10,['from'=>'2020-01-01','through'=>'2026-12-10'])['pagination']['total']===7,'history supports multiple years');
ok($s->residentUsage(1,10,['q'=>'Indigency'])['pagination']['total']===1,'document type search');
ok($s->residentUsage(1,10,['q'=>"%' OR 1=1 --"])['pagination']['total']===0,'parameterized literal wildcard search');
$first=$s->residentUsage(1,10,['per_page'=>1]);$next=$s->residentUsage(1,10,['per_page'=>1,'page'=>2]);ok($first['transactions'][0]['reference']!==$next['transactions'][0]['reference'],'stable pagination');
ok($s->residentUsage(1,10,['sort'=>'oldest'])['transactions'][0]['reference']==='DOC-00000001','server sorting');
$empty=$s->residentUsage(1,12);ok($empty['summary']['total_transactions']===0&&$empty['transactions']===[]&&$empty['summary']['most_recent']===null,'unlinked empty resident never captures other accounts');
ok($s->residentUsage(1,11)['summary']['total_transactions']===1,'same names do not merge residents');
$db->exec("INSERT INTO residents SELECT 13,2,'AMBIGUOUS',first_name,middle_name,last_name,suffix,verification_status,masterlist_status,created_at FROM residents WHERE id=10");
$ambiguous=$s->residentUsage(1,10);ok(!$ambiguous['account_only_history_included']&&$ambiguous['summary']['total_transactions']===6,'ambiguous account-only rows excluded');
$db->exec('DELETE FROM residents WHERE id=13');
foreach([2,3,4,999]as $actor)denies(fn()=>$s->residentUsage($actor,10),403);
denies(fn()=>$s->residentUsage(1,999),404);
foreach([['page'=>false],['per_page'=>101],['service'=>'invented'],['sort'=>'newest; DROP TABLE users'],['status'=>'invalid'],['from'=>'2026-02-30','through'=>'2026-12-01'],['from'=>'2026-12-01'],['from'=>'2026-12-02','through'=>'2026-12-01'],['q'=>[]]]as $bad)denies(fn()=>$s->residentUsage(1,10,$bad),422);
$db->beginTransaction();denies(fn()=>$s->residentUsage(1,10),409);ok($db->inTransaction(),'caller transaction retained');$db->rollBack();
$db->exec('DROP TABLE complaints');try{$s->residentUsage(1,10);throw new LogicException('missing source returned success');}catch(PDOException){ok(!$db->inTransaction(),'missing table is error and snapshot rolled back');}
echo json_encode(['status'=>'PASS','checks'=>$checks,'database'=>'SQLite memory only','native_mariadb'=>'NOT_TESTED','network_requests'=>0,'production_changed'=>false]),PHP_EOL;

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['sqlite'])exit(2);
// Existing document -> physical cash -> release -> records fixture and actual
// appointment/reporting services, in ONE in-memory database. No genuine KYC claim.
require __DIR__.'/AppointmentReportingIntegrationTest.php';
require_once __DIR__.'/../services/ComplaintWorkflowService.php';
require_once __DIR__.'/../migrations/ComplaintLifecycleSchema.php';
require_once __DIR__.'/../services/OroBotConversation.php';
$integrationStart=$checks;
$db->exec('DROP TABLE complaints');
$db->exec('CREATE TABLE complaints(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,resident_id INTEGER,request_source TEXT,created_by INTEGER,category TEXT,complaint_text TEXT,image TEXT,status TEXT,response TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
foreach(ComplaintLifecycleSchema::statements('sqlite')as $sql)$db->exec($sql);
addColumn($db,'users','phone_number','TEXT');
$input=['category'=>'Noise','complaint_text'=>'SYNTHETIC integration concern','request_key'=>'synthetic-unified-complaint-001'];
$denyIntegration=function(callable $work,string $label):void{
    try{$work();}catch(Throwable $e){check(($e->httpStatus??null)===403,$label);return;}check(false,$label);
};
$db->exec("UPDATE users SET verification_status='pending' WHERE id=2");
$denyIntegration(fn()=>ComplaintWorkflowService::create($db,2,$input,null),'pending cannot submit complaint');
$denyIntegration(fn()=>DocumentResidentProfile::owned($db,2,'Barangay Certification'),'pending cannot retrieve verified document profile');
$denyIntegration(fn()=>AppointmentWorkflowService::book($db,2,2,['date'=>'2099-06-01','reason'=>'SYNTHETIC','official_id'=>987,'request_key'=>'synthetic-unified-book-001']),'pending cannot book appointment');
check((int)$db->query('SELECT COUNT(*) FROM complaints')->fetchColumn()===0,'denied access creates no complaint');
// A pre-existing verified fixture is restored; this is NOT an automatic approval test.
$db->exec("UPDATE users SET verification_status='verified' WHERE id=2");
$r=ComplaintWorkflowService::create($db,2,$input,null)['complaint'];$id=(int)$r['id'];
$db->exec("UPDATE complaints SET created_at='2026-12-03 16:30:00' WHERE id=$id");
$beforeNotices=(int)$db->query('SELECT COUNT(*) FROM user_notifications')->fetchColumn();
check(ComplaintWorkflowService::create($db,2,$input,null)['replayed'],'replayed complaint reuses receipt in shared system');
check((int)$db->query('SELECT COUNT(*) FROM user_notifications')->fetchColumn()===$beforeNotices,'replay cannot duplicate notice');
foreach(['under_review','in_progress','resolved','closed']as $status){
    $change=['id'=>$id,'expected_revision'=>$r['revision'],'status'=>$status,'reason'=>'SYNTHETIC handling reason'];
    if($status==='resolved')$change['resolution']='SYNTHETIC resolution';
    if($status==='closed')$change['closure_reason']='resolved';
    $r=ComplaintWorkflowService::update($db,1,$change,false)['complaint'];
}
check($r['status']==='closed'&&count($r['history'])===5,'actual automatic receipt and staff lifecycle preserve all events');
$report=(new UnifiedAnalytics($db))->dashboard(1,'2026-12-04','2026-12-04',[])['details'];
check($report['services']['complaints']===['closed'=>1],'shared analytics uses actual closed complaint once');
check($report['documents']['total']>0&&isset($report['services']['appointments']['cancelled']),'documents and appointment history retained alongside complaint');
check($report['physical_payments']['collected_centavos']!==$report['expected_fees']['expected_centavos'],'actual cash is still distinct from expected fees');
check((int)$db->query('SELECT COUNT(*) FROM user_notifications WHERE user_id=2')->fetchColumn()>5,'existing store holds document/appointment/complaint notifications');
$integrationFinance=new DocumentFinanceService($db);
$facts=OroBotConversation::facts(['topics'=>['Barangay Certification','appointments','complaints','receipts']],fn($t)=>$integrationFinance->fee($t),null,fn()=>AppointmentWorkflowService::availability($db,'2099-06-01'));
$text=implode(' ',array_column($facts,'text'));
check(str_contains($text,'Pay physically upon pickup')&&str_contains($text,'earliest eligible available time')&&str_contains($text,'Receipt does not confirm the allegations'),'OroBot guidance matches shared workflows');
check(!str_contains(json_encode($report),'SYNTHETIC integration concern'),'private complaint never enters aggregates');
echo json_encode(['status'=>'PASS','new_integration_checks'=>$checks-$integrationStart,'including_inherited'=>$checks,'database'=>'sqlite::memory:','native_HTTP_genuine_approval'=>'NOT TESTED']),PHP_EOL;

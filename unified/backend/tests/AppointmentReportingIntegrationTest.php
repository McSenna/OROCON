<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['sqlite'])exit(2);
require __DIR__.'/AdministrativeRecordsTest.php';
require_once __DIR__.'/../services/AppointmentWorkflowService.php';
$startChecks=$checks;
$db->exec('CREATE TABLE complaints(id INTEGER PRIMARY KEY,status TEXT,created_at TEXT,resident_id INTEGER,user_id INTEGER)'); // Restore only the memory fixture table deliberately dropped by the inherited failure test.
foreach(['reason'=>'TEXT','start_time'=>'TEXT','end_time'=>'TEXT','request_source'=>'TEXT','created_by'=>'INTEGER','official_id'=>'INTEGER','official_name_snapshot'=>'TEXT','official_position_snapshot'=>'TEXT','rejection_reason'=>'TEXT']as $k=>$v)addColumn($db,'appointments',$k,$v);
$db->exec("CREATE TABLE IF NOT EXISTS appointment_settings(id INTEGER PRIMARY KEY,date TEXT UNIQUE,start_working_time TEXT,end_working_time TEXT);
CREATE TABLE IF NOT EXISTS appointment_announcements(id INTEGER PRIMARY KEY,date TEXT,message TEXT,type TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS face_verification_logs(user_id INTEGER,verification_status TEXT);
CREATE TABLE IF NOT EXISTS barangay_officials(id INTEGER PRIMARY KEY,full_name TEXT,position TEXT,is_active INTEGER,appointment_eligible INTEGER);
INSERT INTO barangay_officials VALUES(987,'FICTIONAL SCHEDULER','FICTIONAL OFFICE',1,1);
UPDATE users SET verification_status='verified' WHERE id=2;
UPDATE residents SET verification_status='verified',masterlist_status='active' WHERE id=1;");
$date='2099-06-01';$s=AppointmentWorkflowService::settings($db,$date);
AppointmentWorkflowService::saveSettings($db,1,['date'=>$date,'start_working_time'=>'09:00','end_working_time'=>'11:00','expected_revision'=>$s['revision'],'policy'=>array_replace(AppointmentSchedulePolicy::legacy(),['working_days'=>[1,2,3,4,5,6,7]])]);
$r=AppointmentWorkflowService::book($db,2,2,['date'=>$date,'reason'=>'FICTIONAL reporting integration','official_id'=>987,'request_key'=>'fictional-report-booking-001'])['appointment'];$id=(int)$r['id'];
$db->exec("UPDATE appointments SET created_at='2026-12-03 16:30:00' WHERE id=$id; UPDATE admin_action_audit_logs SET created_at='2026-12-03 16:31:00' WHERE action_type LIKE 'appointment_%'");
$report=fn()=>(new UnifiedAnalytics($db))->dashboard(1,'2026-12-04','2026-12-04',[])['details'];$before=$report()['services']['appointments'];
check(($before['approved']??0)>=1,'automatically approved booking included in actual appointment SQL aggregate');
$activity=(new AdministrativeRecordService($db))->resident(1,1,'2026-12-04','2026-12-04',['per_page'=>100])['activity'];
check(count(array_filter($activity,fn($a)=>$a['source']==='appointment_status_changed'&&$a['state']==='approved'))>=1,'automatic approval appears in resident recorded-event history');
$count=(int)$db->query('SELECT COUNT(*) FROM appointments')->fetchColumn();AppointmentWorkflowService::book($db,2,2,['date'=>$date,'reason'=>'FICTIONAL reporting integration','official_id'=>987,'request_key'=>'fictional-report-booking-001']);
check((int)$db->query('SELECT COUNT(*) FROM appointments')->fetchColumn()===$count&&$report()['services']['appointments']===$before,'idempotent booking cannot inflate analytics totals');
AppointmentWorkflowService::cancel($db,2,$id);$after=$report()['services']['appointments'];
check(($after['cancelled']??0)===($before['cancelled']??0)+1&&($after['approved']??0)===($before['approved']??0)-1,'cancellation reflected exactly once in confirmed and cancelled analytics');
check(AppointmentWorkflowService::availability($db,$date)['available_count']===4,'cancellation releases real availability across reporting integration');
echo json_encode(['status'=>'PASS','new_reporting_checks'=>$checks-$startChecks,'including_inherited'=>$checks,'database'=>'sqlite::memory:']).PHP_EOL;

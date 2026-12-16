<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['mysql'])exit(2);
require_once __DIR__.'/../../services/AppointmentWorkflowService.php';
$mode=$argv[1]??'';$root=$argv[2]??'';
if(!in_array($mode,['setup','worker1','worker2','verify','shutdown'],true)||!str_ends_with(str_replace('\\','/',$root),'/.build-private/appointment-native-20261209-r1'))exit(2);
$c=json_decode(file_get_contents($root.'/fixture-connection.json'),true,8,JSON_THROW_ON_ERROR);
if(($c['port']??null)!==13318||($c['database']??null)!=='oc_appointment_local_20261209_r1')exit(2);
$db=new PDO('mysql:host=127.0.0.1;port=13318;charset=utf8mb4','root',$c['password'],[
 PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
$native=$db->query('SELECT @@port AS port,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
$normal=static fn($s)=>strtolower(rtrim(str_replace('\\','/',$s),'/'));
if((int)$native['port']!==13318||$normal($native['datadir'])!==$normal($root.'/data'))throw new RuntimeException('ISOLATED_APPOINTMENT_DATABASE_REQUIRED');
if($mode==='shutdown'){$db->exec('SHUTDOWN');echo '{"status":"OWNED_FIXTURE_SHUTDOWN_REQUESTED"}',PHP_EOL;exit;}
if($mode==='setup')$db->exec('CREATE DATABASE oc_appointment_local_20261209_r1 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$db->exec('USE oc_appointment_local_20261209_r1');$db->exec('SET SESSION innodb_lock_wait_timeout=5');
if($mode==='setup'){
 $tables=[
 'users'=>'id INT UNSIGNED PRIMARY KEY,role VARCHAR(20),verification_status VARCHAR(20),phone_number VARCHAR(20)',
 'residents'=>"id INT UNSIGNED PRIMARY KEY,user_id INT UNSIGNED,verification_status VARCHAR(20) DEFAULT 'verified',masterlist_status VARCHAR(20) DEFAULT 'active'",
 'face_verification_logs'=>'user_id INT UNSIGNED,verification_status VARCHAR(20)',
 'barangay_officials'=>'id INT UNSIGNED PRIMARY KEY,full_name VARCHAR(255),position VARCHAR(255),is_active INT,appointment_eligible INT',
 'appointments'=>'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED,resident_id INT UNSIGNED,request_source VARCHAR(20),created_by INT UNSIGNED,reason TEXT,appointment_date DATE,start_time TIME,end_time TIME,status VARCHAR(20),official_id INT UNSIGNED,official_name_snapshot VARCHAR(255),official_position_snapshot VARCHAR(255),rejection_reason TEXT,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
 'appointment_settings'=>'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,date DATE UNIQUE,start_working_time TIME,end_working_time TIME',
 'appointment_announcements'=>'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,date DATE,message TEXT,type VARCHAR(30),created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
 'admin_action_audit_logs'=>'id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,action_type VARCHAR(120),actor_user_id INT,target_user_id INT,metadata_json JSON,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
 'user_notifications'=>'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED,title VARCHAR(255),message TEXT'];
 foreach($tables as $table=>$columns)$db->exec('CREATE TABLE '.$table.'('.$columns.') ENGINE=InnoDB');
 $db->exec("INSERT INTO users VALUES(1,'admin','verified','09000000001'),(2,'resident','verified','09000000002'),(3,'resident','verified','09000000003')");
 $db->exec('INSERT INTO residents(id,user_id) VALUES(1,2),(2,3)');
 $db->exec("INSERT INTO barangay_officials VALUES(1,'FICTIONAL OFFICIAL','FICTIONAL OFFICE',1,1)");
 $settings=AppointmentWorkflowService::settings($db,'2099-01-05');
 AppointmentWorkflowService::saveSettings($db,1,['date'=>'2099-01-05','start_working_time'=>'09:00','end_working_time'=>'09:30',
 'expected_revision'=>$settings['revision'],'scope'=>'date','policy'=>array_replace(AppointmentSchedulePolicy::legacy(),
 ['working_days'=>[1,2,3,4,5,6,7],'opening_time'=>'09:00:00','closing_time'=>'09:30:00','slot_capacity'=>1,'daily_capacity'=>1,'instructions'=>'FICTIONAL LOCAL CAPACITY TEST'])]);
 echo json_encode(['status'=>'FICTIONAL_NATIVE_APPOINTMENT_FIXTURE_READY','production_connections'=>0,
 'local_server_version'=>(string)$db->query('SELECT VERSION()')->fetchColumn()]),PHP_EOL;exit;
}
if($mode==='verify'){
 $rows=$db->query('SELECT * FROM appointments')->fetchAll(PDO::FETCH_ASSOC);
 $notices=(int)$db->query('SELECT COUNT(*) FROM user_notifications')->fetchColumn();
 $audits=(int)$db->query('SELECT COUNT(*) FROM admin_action_audit_logs')->fetchColumn();
 $results=[];foreach(['worker1','worker2']as $worker)$results[]=json_decode(file_get_contents($root.'/'.$worker.'.result.json'),true,8,JSON_THROW_ON_ERROR);
 $codes=array_column($results,'http_status');sort($codes);
 $a=AppointmentWorkflowService::availability($db,'2099-01-05');
 if(count($rows)!==1||$rows[0]['status']!=='approved'||$rows[0]['start_time']!=='09:00:00'||$rows[0]['end_time']!=='09:30:00'
 ||$notices!==1||$audits!==4||$codes!==[200,409]||$a['available_count']!==0)throw new RuntimeException('NATIVE_APPOINTMENT_CAPACITY_ACCEPTANCE_FAILED');
 echo json_encode(['status'=>'PASS','native_concurrent_workers'=>2,'approved_appointments'=>1,'rejected_conflicts'=>1,
 'in_app_notifications'=>1,'atomic_audit_rows'=>4,'remaining_available_slots'=>0,'real_provider_calls'=>0,'production_connections'=>0]),PHP_EOL;exit;
}
file_put_contents($root.'/'.$mode.'.ready','SYNTHETIC',LOCK_EX);
$began=microtime(true);while(!is_file($root.'/release-workers')){if(microtime(true)-$began>10)throw new RuntimeException('FIXTURE_BARRIER_TIMEOUT');usleep(10000);}
$owner=$mode==='worker1'?2:3;
try{
 $r=AppointmentWorkflowService::book($db,$owner,$owner,['date'=>'2099-01-05','reason'=>'FICTIONAL concurrent booking','official_id'=>1,'request_key'=>'native-appointment-'.$mode]);
 $result=['http_status'=>200,'approved'=>$r['appointment']['status']==='approved'];
}catch(AppointmentWorkflowException $e){if($e->httpStatus!==409)throw $e;$result=['http_status'=>409,'approved'=>false];}
file_put_contents($root.'/'.$mode.'.result.json',json_encode($result,JSON_THROW_ON_ERROR),LOCK_EX);
echo json_encode(['status'=>'FICTIONAL_WORKER_COMPLETED','http_status'=>$result['http_status']]),PHP_EOL;

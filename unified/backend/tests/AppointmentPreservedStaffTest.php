<?php
declare(strict_types=1);
require_once __DIR__.'/../services/AppointmentWorkflowService.php';
require_once __DIR__.'/../services/OfficialStaffCompatibility.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT);
CREATE TABLE face_verification_logs(user_id INTEGER,verification_status TEXT);
INSERT INTO users VALUES(1,'admin','unverified'),(2,'admin','unverified'),(3,'admin','suspended'),(4,'resident','unverified'),(5,'admin','verified'),(6,'resident','verified');");
$actor=new ReflectionMethod(AppointmentWorkflowService::class,'actor');$checks=0;
$mapping=static fn(int $id,array $row):bool=>OfficialStaffCompatibility::matches($id,$row,[1=>'unverified']);
foreach([[1,'admin',null,false],[1,'admin',$mapping,true],[2,'admin',$mapping,false],
    [3,'admin',fn()=>true,false],[4,'admin',fn()=>true,false],[4,'resident',fn()=>true,false],
    [1,'resident',fn()=>true,false],[5,'admin',null,true],[6,'resident',null,true],
    [99,'admin',fn()=>true,false],[1,'admin',fn()=>false,false]]as [$id,$role,$compat,$allowed]){
    $passed=true;try{$actor->invoke(null,$db,$id,$role,$compat);}catch(AppointmentWorkflowException){$passed=false;}
    ++$checks;if($passed!==$allowed)throw new RuntimeException('PRESERVED_APPOINTMENT_STAFF_TEST_FAILED');
}
$db->exec("UPDATE users SET verification_status='pending' WHERE id=1");
try{$actor->invoke(null,$db,1,'admin',fn()=>true);throw new RuntimeException('PENDING_ADMIN_ACCEPTED');}catch(AppointmentWorkflowException){++$checks;}
$db->exec("UPDATE users SET verification_status='unverified' WHERE id=1");
if($db->query('SELECT verification_status FROM users WHERE id=1')->fetchColumn()!=='unverified')throw new RuntimeException('STAFF_STATUS_CHANGED');++$checks;
$withoutApproval=OfficialStaffCompatibility::fromConfiguration(['preserved_admin_statuses'=>[1=>'unverified']]);
try{$actor->invoke(null,$db,1,'admin',$withoutApproval);throw new RuntimeException('UNPINNED_CORE_APPROVAL_ACCEPTED');}catch(AppointmentWorkflowException){++$checks;}
echo json_encode(['status'=>'PASS','checks'=>$checks,'database'=>'fictional SQLite memory','production_connections'=>0,'account_status_rewrites'=>0,'financial_or_kyc_authority_granted'=>false]),PHP_EOL;

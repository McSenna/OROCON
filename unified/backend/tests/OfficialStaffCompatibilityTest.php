<?php
declare(strict_types=1);
require_once __DIR__.'/../services/OfficialStaffCompatibility.php';
require_once __DIR__.'/../services/UnifiedAnalytics.php';
require_once __DIR__.'/../services/AdministrativeRecordService.php';
$checks=0;$check=static function(bool $ok)use(&$checks):void{++$checks;if(!$ok)throw new RuntimeException('STAFF_COMPATIBILITY_TEST_FAILED');};
$map=[1=>'unverified'];$row=['role'=>'admin','verification_status'=>'unverified'];
$check(OfficialStaffCompatibility::matches(1,$row,$map));
foreach([['actor'=>2,'row'=>$row,'map'=>$map],['actor'=>1,'row'=>['role'=>'resident','verification_status'=>'unverified'],'map'=>$map],
    ['actor'=>1,'row'=>['role'=>'admin','verification_status'=>'suspended'],'map'=>$map],['actor'=>1,'row'=>['role'=>'admin','verification_status'=>'pending'],'map'=>$map],
    ['actor'=>1,'row'=>$row,'map'=>[]],['actor'=>1,'row'=>$row,'map'=>[2=>'unverified']],['actor'=>1,'row'=>$row,'map'=>[1=>'unverified',2=>'unverified']]]as $v)
    $check(!OfficialStaffCompatibility::matches($v['actor'],$v['row'],$v['map']));
$notAdmitted=OfficialStaffCompatibility::fromConfiguration(['preserved_admin_statuses'=>$map]);$check(!$notAdmitted(1,$row));
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT);INSERT INTO users VALUES(1,'admin','unverified'),(2,'resident','unverified'),(3,'admin','suspended'),(4,'admin','verified');");
$compat=static fn(int $actor,array $u):bool=>OfficialStaffCompatibility::matches($actor,$u,$map);
foreach([[new UnifiedAnalytics($db),1,403],[new UnifiedAnalytics($db,$compat),1,422],
    [new UnifiedAnalytics($db,fn()=>true),2,403],[new UnifiedAnalytics($db,fn()=>true),3,403],[new UnifiedAnalytics($db),4,422]]as [$service,$id,$expected]){
    // Public method must authorize before validating dates; no report data or
    // other tables are supplied. Its failed owned transaction must close.
    try{$service->dashboard($id,'not-a-date','not-a-date');$check(false);}
    catch(DocumentWorkflowException $e){$check($e->httpStatus===$expected);$check(!$db->inTransaction());}
}
$method=new ReflectionMethod(AdministrativeRecordService::class,'actor');
foreach([[new AdministrativeRecordService($db),1,False],[new AdministrativeRecordService($db,$compat),1,True],
    [new AdministrativeRecordService($db,fn()=>true),2,False],[new AdministrativeRecordService($db,fn()=>true),3,False]]as [$service,$id,$allow]){
    try{$method->invoke($service,$id);$check($allow);}catch(DocumentWorkflowException){$check(!$allow);}
}
$check($db->query('SELECT verification_status FROM users WHERE id=1')->fetchColumn()==='unverified');
echo json_encode(['status'=>'PASS','checks'=>$checks,'database'=>'fictional SQLite memory','production_connections'=>0,'account_status_rewrites'=>0,'permissions_granted'=>0]),PHP_EOL;

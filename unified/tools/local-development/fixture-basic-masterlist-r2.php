<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../../backend/services/BasicRegistrationLocalRuntime.php';
$c=Module01AProfile::config();$db=Module01AProfile::db();$authority=new BasicRegistrationLocalRuntime($c);$authority->assertBoundary($db);$root=Module01AProfile::root();
$file=$root.'/BASIC-MASTERLIST-FIXTURES-r2.PRIVATE.json';if(file_exists($file))throw new RuntimeException('PRESERVE_BASIC_FIXTURE');
$rows=[];$db->beginTransaction();
try{
 foreach(['approve','reject']as $scenario){$last='BASIC'.strtoupper(bin2hex(random_bytes(5)));
  $q=$db->prepare("INSERT INTO residents(first_name,last_name,birthdate,record_source,masterlist_status,verification_status) VALUES('ANA',?,'1990-01-23','admin_entry','active','pending')");$q->execute([$last]);
  $rows[$scenario]=['resident_id'=>(int)$db->lastInsertId(),'first_name'=>'ANA','last_name'=>$last,'fictional_only'=>true];
 }
 if(file_put_contents($file,json_encode($rows,JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('PRIVATE_FIXTURE_WRITE_FAILED');$db->commit();
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw new RuntimeException('BASIC_FIXTURE_SETUP_STOP');}
echo json_encode(['status'=>'BASIC_FICTIONAL_MASTERLIST_FIXTURES_PREPARED','fictional_records_created'=>2,'production_changed'=>false,'accounts_approved'=>0]),PHP_EOL;

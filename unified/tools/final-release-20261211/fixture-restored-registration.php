<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../../backend/services/BasicRegistrationLocalRuntime.php';
$c=Module01AProfile::config();$db=Module01AProfile::db();
(new BasicRegistrationLocalRuntime($c))->assertBoundary($db);
$root=Module01AProfile::root();$dir=$root.'/restored-registration-ui-20261211-r1';
if(!is_dir($dir)||is_link($dir)||file_exists($dir.'/MASTERLIST.PRIVATE.json'))throw new RuntimeException('PRESERVE_FIXTURE');
$db->beginTransaction();
try{
 $last='RESTORED'.strtoupper(bin2hex(random_bytes(5)));
 $q=$db->prepare("INSERT INTO residents(first_name,last_name,birthdate,record_source,masterlist_status,verification_status) VALUES('ANA',?,'1990-01-23','admin_entry','active','pending')");$q->execute([$last]);
 $record=['resident_id'=>(int)$db->lastInsertId(),'first_name'=>'ANA','last_name'=>$last,'fictional_only'=>true];
 if(file_put_contents($dir.'/MASTERLIST.PRIVATE.json',json_encode($record,JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('FIXTURE_WRITE_FAILED');
 $db->commit();
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw new RuntimeException('FICTIONAL_FIXTURE_STOP');}
echo json_encode(['status'=>'ONE_LOCAL_FICTIONAL_MASTERLIST_ROW_CREATED','production_changed'=>false]),PHP_EOL;

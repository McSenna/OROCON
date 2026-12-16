<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('OROCONNECT_PHOTO_REJECTION_FIXTURE')!=='1')exit(78);
require_once __DIR__.'/../../backend/integration/Authorization.php';require_once __DIR__.'/../../backend/services/BasicRegistrationLocalRuntime.php';
$c=Module01AProfile::config();$db=Module01AProfile::db();(new BasicRegistrationLocalRuntime($c))->assertBoundary($db);
$root=Module01AProfile::root();$f=$root.'/manual-photo-local/CASE-REJECT.PRIVATE.json';if(file_exists($f))throw new RuntimeException('PRESERVE_REJECTION_FIXTURE');
$run=bin2hex(random_bytes(8));$last='MANUALREJECT'.strtr(strtoupper($run),'0123456789','ABCDEFGHIJ');
$db->beginTransaction();try{
 $q=$db->prepare("INSERT INTO residents(first_name,last_name,birthdate,record_source,masterlist_status,verification_status) VALUES('ANA',?,'1990-01-23','admin_entry','active','pending')");$q->execute([$last]);
 $case=['first_name'=>'ANA','last_name'=>$last,'birthdate'=>'1990-01-23','resident_id'=>(int)$db->lastInsertId(),'email'=>'manual-reject-'.$run.'@fixture.invalid','run'=>$run,'fictional_only'=>true];
 if(file_put_contents($f,json_encode($case,JSON_THROW_ON_ERROR))===false)throw new RuntimeException('PRIVATE_FIXTURE_WRITE_REQUIRED');$db->commit();
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
echo json_encode(['status'=>'ONE_FICTIONAL_MANUAL_REJECTION_FIXTURE_PREPARED','production_changed'=>false,'registrations_created'=>0]),PHP_EOL;

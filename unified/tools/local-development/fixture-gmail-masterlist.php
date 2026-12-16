<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(78);
require_once __DIR__.'/../../backend/services/BasicRegistrationLocalRuntime.php';
try{
 $c=Module01AProfile::config();$db=Module01AProfile::db();(new BasicRegistrationLocalRuntime($c))->assertBoundary($db);
 $p=RegistrationMailAcceptance::policy($c);$path=$p['private_directory'].'/MASTERLIST.PRIVATE.json';if(file_exists($path))throw new RuntimeException();
 $db->beginTransaction();$last='GMAILFIXTURE'.strtoupper(bin2hex(random_bytes(5)));
 $q=$db->prepare("INSERT INTO residents(first_name,last_name,birthdate,record_source,masterlist_status,verification_status) VALUES('ANA',?,'1990-01-23','admin_entry','active','pending')");$q->execute([$last]);
 $value=['resident_id'=>(int)$db->lastInsertId(),'first_name'=>'ANA','last_name'=>$last,'fictional_identity_only'=>true];$f=fopen($path,'xb');if(!$f)throw new RuntimeException();
 try{$bytes=json_encode($value,JSON_THROW_ON_ERROR);if(fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))throw new RuntimeException();}finally{fclose($f);}
 $db->commit();echo json_encode(['status'=>'FICTIONAL_GMAIL_MASTERLIST_PREPARED','fictional_masterlist_records'=>1,'smtp_requests'=>0,'production_changed'=>false]),PHP_EOL;
}catch(Throwable){if(isset($db)&&$db->inTransaction())$db->rollBack();echo json_encode(['status'=>'GMAIL_FIXTURE_SETUP_STOP_PRESERVE','smtp_requests'=>0]),PHP_EOL;exit(1);}

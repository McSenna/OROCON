<?php
declare(strict_types=1);
// Read only the previously accepted fictional registration. Never production.
if(PHP_SAPI!=='cli')exit(78);
require_once __DIR__.'/../../backend/services/BasicRegistrationLocalRuntime.php';
$c=Module01AProfile::config();$db=Module01AProfile::db();
(new BasicRegistrationLocalRuntime($c))->assertBoundary($db);
$root=Module01AProfile::root();$d=$root.'/restored-registration-ui-20261211-r1';
$account=json_decode(file_get_contents($d.'/ACCOUNT.PRIVATE.json'),true,16,JSON_THROW_ON_ERROR);
$fixture=json_decode(file_get_contents($d.'/MASTERLIST.PRIVATE.json'),true,16,JSON_THROW_ON_ERROR);
if(($fixture['fictional_only']??null)!==true||!str_ends_with($account['email']??'','@fixture.invalid'))throw new RuntimeException('EXISTING_FICTIONAL_FIXTURE_REQUIRED');
$db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
try{
 $q=$db->prepare('SELECT u.id,u.verification_status,m.id resident_id,i.public_id,i.current_revision,r.sealed_at FROM users u JOIN residents m ON m.user_id=u.id JOIN registration_intakes i ON i.user_id=u.id JOIN registration_intake_revisions r ON r.intake_id=i.id AND r.revision=i.current_revision WHERE u.email=?');
 $q->execute([$account['email']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
 if(count($rows)!==1)throw new RuntimeException('ONE_PRESERVED_REGISTRATION_REQUIRED');$row=$rows[0];
 if($row['verification_status']!=='verified'||(int)$row['resident_id']!==(int)$fixture['resident_id']||$row['sealed_at']===null)throw new RuntimeException('PRESERVED_MANUAL_ACTIVATION_REQUIRED');
 // Only the opaque fictional intake locator leaves this child process, never
 // an email, password, ID contents, person value or encryption material.
 $result=['intake_id'=>$row['public_id'],'revision'=>(int)$row['current_revision'],'verified_masterlist_link_and_sealed_revision'=>true];
 $db->rollBack();echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}

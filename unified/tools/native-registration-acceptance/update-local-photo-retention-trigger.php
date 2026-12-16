<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('OROCONNECT_LOCAL_PHOTO_TRIGGER_CORRECTION')!=='1')exit(78);
require_once __DIR__.'/../../backend/integration/Authorization.php';
require_once __DIR__.'/../../backend/services/BasicRegistrationLocalRuntime.php';
$c=Module01AProfile::config();$db=Module01AProfile::db();(new BasicRegistrationLocalRuntime($c))->assertBoundary($db);
$root=Module01AProfile::root();$marker=$root.'/manual-photo-local/TRIGGER-CORRECTION-ATTEMPT.json';$f=fopen($marker,'xb');if(!$f)throw new RuntimeException('PRESERVE_TRIGGER_ATTEMPT');fwrite($f,'{"production_changed":false}');fclose($f);
$q=$db->query("SELECT EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME='manual_photo_no_update'");$t=$q->fetch(PDO::FETCH_ASSOC);
if(!$t||$t['EVENT_OBJECT_TABLE']!=='registration_intake_manual_photos'||$t['ACTION_TIMING']!=='BEFORE'||$t['EVENT_MANIPULATION']!=='UPDATE'||trim($t['ACTION_STATEMENT'])!=="SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='MANUAL_PHOTO_IMMUTABLE'")throw new RuntimeException('EXACT_EARLIER_FICTIONAL_TRIGGER_REQUIRED');
$parts=explode('-- @statement',file_get_contents(__DIR__.'/../../backend/migrations/registration-manual-photos.sql'));if(count($parts)!==3||!str_starts_with(trim($parts[2]),'CREATE TRIGGER manual_photo_no_update '))throw new RuntimeException('EXACT_NEW_TRIGGER_REQUIRED');
$db->exec('DROP TRIGGER manual_photo_no_update');$db->exec($parts[2]);
echo json_encode(['status'=>'LOCAL_PHOTO_GUARDED_RETENTION_TRIGGER_INSTALLED','rows_changed'=>0,'production_changed'=>false]),PHP_EOL;

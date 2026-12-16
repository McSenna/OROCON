<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('OROCONNECT_MANUAL_PHOTO_LOCAL_INSPECT')!=='1')exit(78);
require_once __DIR__.'/../../backend/integration/Authorization.php';
require_once __DIR__.'/../../backend/services/BasicRegistrationLocalRuntime.php';
$c=Module01AProfile::config();$db=Module01AProfile::db();(new BasicRegistrationLocalRuntime($c))->assertBoundary($db);
$r=json_decode(file_get_contents(Module01AProfile::root().'/manual-photo-local/HTTP-RESULT.json'),true,16,JSON_THROW_ON_ERROR);$id=$r['trace']['intake_id'];RegistrationIntakePersistenceData::hex($id,32);
$q=$db->prepare('SELECT i.user_id,r.id FROM registration_intakes i JOIN registration_intake_revisions r ON r.intake_id=i.id AND r.revision=i.current_revision WHERE i.public_id=?');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
$q=$db->prepare('SELECT COUNT(*) FROM registration_intake_manual_photos WHERE revision_id=?');$q->execute([$row['id']]);$count=(int)$q->fetchColumn();
if(!$row||$row['user_id']!==null||$count!==0)throw new RuntimeException('UNSUBMITTED_KNOWN_ROLLBACK_REQUIRED');
echo json_encode(['status'=>'KNOWN_GUEST_AUDIT_FAILURE_ROLLED_BACK','accounts_created'=>0,'photo_rows'=>0,'database_writes'=>0]),PHP_EOL;

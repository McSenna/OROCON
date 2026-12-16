<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(78);
require_once __DIR__.'/../../backend/integration/Profile.php';
$c=Module01AProfile::config();if($c['environment']!=='isolated-development'||$c['db_port']!==33975||$c['production_enabled']!==false||$c['provider_dispatch_enabled']!==false)exit(78);
$db=Module01AProfile::db();Module01AProfile::verify($db);
$db->exec('SET SESSION TRANSACTION READ ONLY');$db->beginTransaction();
$s=$db->prepare("SELECT GREATEST(0,901-TIMESTAMPDIFF(SECOND,created_at,NOW())) AS wait_seconds FROM rate_limit_events WHERE scope='admin_otp_issue' AND subject_key='admin@fixture.invalid' ORDER BY created_at DESC LIMIT 5");$s->execute();$values=$s->fetchAll(PDO::FETCH_COLUMN);$wait=count($values)<5?0:(int)$values[4];$db->rollBack();
echo json_encode(['status'=>'LOCAL_ADMIN_OTP_WINDOW_READ_ONLY','next_attempt_after_seconds'=>$wait,'rate_limit_rows_changed'=>0,'otp_requests'=>0,'production_changed'=>false]),PHP_EOL;

<?php
declare(strict_types=1);
require_once __DIR__.'/../Authorization.php';
require_once __DIR__.'/../../services/RegistrationIntakeSubmissionService.php';
require_once __DIR__.'/../../services/VerificationService.php';
$db=Module01AProfile::db();$control=Module01AProfile::control();$checks=0;$failed=[];
$check=function(bool $v,string $n)use(&$checks,&$failed):void{$checks++;if(!$v)$failed[]=$n;};
$user=(int)$db->query('SELECT MAX(user_id) FROM registration_intakes WHERE user_id IS NOT NULL')->fetchColumn();
foreach(["UPDATE users SET verification_status='verified' WHERE id=".$user,
 "UPDATE face_verification_logs SET verification_status='manually_approved' WHERE user_id=".$user,
 "UPDATE residents SET verification_status='verified' WHERE user_id=".$user] as $sql){try{$db->exec($sql);$check(false,'activation fence');}catch(PDOException $e){$check(str_contains($e->getMessage(),'MODULE01A_ACTIVATION_FORBIDDEN'),'activation trigger blocks direct SQL');}}
try{VerificationService::syncUserVerificationStatus($db,$user,'verified');$check(false,'legacy shared helper');}catch(PDOException){$check(true,'shared legacy helper also blocked');}
// Existing legitimate accounts can retain their verification; only associated intake is fenced.
$db->exec("UPDATE users SET verification_status='verified' WHERE email='resident@fixture.invalid'");$check(true,'legacy verified account update remains usable');
$q=$db->query('SHOW GRANTS');$grants=implode(' ',$q->fetchAll(PDO::FETCH_COLUMN));$check(!preg_match('/ALL PRIVILEGES|CREATE|ALTER|DROP|TRIGGER|FILE/',$grants),'runtime CRUD only no DDL or filesystem privilege');
// Actual two-connection serialization: a stalled concurrent activation cannot bypass fence.
$control->beginTransaction();$q=$control->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$q->execute([$user]);
$cmd=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql',__DIR__.'/Race.php',(string)$user];$proc=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);if(!is_resource($proc))throw new RuntimeException('INTEGRATION_WORKER_REQUIRED');fclose($pipes[0]);usleep(200000);$control->commit();$raw=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($proc);$check($exit===0 && $raw==='ACTIVATION_DENIED','concurrent activation loses after locked current state');
$q=$db->prepare('SELECT verification_status FROM users WHERE id=?');$q->execute([$user]);$check($q->fetchColumn()==='pending','account remains pending after all attacks');
$check((int)$db->query("SELECT COUNT(*) FROM registration_intake_revisions WHERE sealed_at IS NOT NULL")->fetchColumn()>=2,'real workflow has immutable sealed snapshots');
$check((int)$db->query("SELECT COUNT(*) FROM registration_intake_operations WHERE action='submit' AND status='succeeded'")->fetchColumn()===(int)$db->query('SELECT COUNT(*) FROM registration_intakes WHERE user_id IS NOT NULL')->fetchColumn(),'one submission operation per bound account');
$check((int)$db->query("SELECT COUNT(*) FROM face_verification_logs l JOIN registration_intakes i ON i.verification_log_id=l.id WHERE l.liveness_passed<>0 OR l.face_detected<>0 OR l.match_confidence<>0 OR l.selfie_path IS NOT NULL")->fetchColumn()===0,'no fake biometric data');
// Session-local negative tests on this owned disposable connection only.
foreach([['SET SESSION foreign_key_checks=0','SET SESSION foreign_key_checks=1'],['SET SESSION check_constraint_checks=0','SET SESSION check_constraint_checks=1'],["SET SESSION sql_mode='NO_ENGINE_SUBSTITUTION'","SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'"]] as [$disable,$restore]){
 $db->exec($disable);try{try{Module01AProfile::db();$check(false,'cached connection rejects altered safety state');}catch(RuntimeException $e){$check($e->getMessage()==='INTEGRATION_DB_REFUSED','cached connection rejects altered safety state');}}finally{$db->exec($restore);}
}
echo json_encode(['suite'=>'Integration native guards','checks'=>$checks,'failures'=>$failed],JSON_THROW_ON_ERROR).PHP_EOL;exit($failed?1:0);

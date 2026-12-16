<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('OROCONNECT_BASIC_RETENTION_TEST')!=='1')exit(78);
require_once __DIR__.'/../../backend/integration/Authorization.php';
require_once __DIR__.'/../../backend/services/BasicRegistrationLocalRuntime.php';
require_once __DIR__.'/../../backend/services/RegistrationRecoveryJournal.php';
require_once __DIR__.'/../../backend/helpers/paths.php';
$db=Module01AProfile::db();$c=Module01AProfile::config();(new BasicRegistrationLocalRuntime($c))->assertBoundary($db);
if(!defined('OROCONNECT_UNIFIED_ACTIVE'))define('OROCONNECT_UNIFIED_ACTIVE',true);
$run=getenv('OROCONNECT_BASIC_RETENTION_TEST_RUN');if(!is_string($run)||!preg_match('/^[a-f0-9]{16}$/D',$run))throw new RuntimeException('EXACT_TEST_RUN_REQUIRED');
$dir=Module01AProfile::root().DIRECTORY_SEPARATOR.'basic-retention-'.$run;$case=json_decode(file_get_contents($dir.DIRECTORY_SEPARATOR.'CASE.PRIVATE.json'),true,16,JSON_THROW_ON_ERROR);
if($case['test_run']!==$run||$case['email']!=='retention-'.$run.'@fixture.invalid')throw new RuntimeException('EXACT_NEW_FICTIONAL_CASE_REQUIRED');
$checks=[];$ok=function($v,$n)use(&$checks){if(!$v)throw new RuntimeException('RETENTION_READONLY_ACCEPTANCE_FAILED');$checks[]=$n;};
$db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
try{
 $q=$db->prepare("SELECT i.id,i.public_id AS intake_public,u.email,u.verification_status,r.revision,r.submitted_details_json,r.extraction_summary_json,r.corrections_json,e.* FROM registration_intakes i JOIN users u ON u.id=i.user_id JOIN registration_intake_revisions r ON r.intake_id=i.id AND r.revision=i.current_revision JOIN registration_intake_evidence e ON e.revision_id=r.id WHERE i.public_id=? AND e.public_id=?");$q->execute([$case['intake_id'],$case['evidence_id']]);$e=$q->fetch(PDO::FETCH_ASSOC);
 $ok($e&&$e['email']===$case['email']&&$e['verification_status']==='rejected','new_fictional_rejected_account_preserved');
 $markers=array_map(fn($k)=>json_decode($e[$k],true,16,JSON_THROW_ON_ERROR),['submitted_details_json','extraction_summary_json','corrections_json']);
 $ok($markers[0]===$markers[1]&&$markers[1]===$markers[2]&&($markers[0]['retained']??null)===false,'real_mariadb_sealed_metadata_minimized');
 $ok(($e['retention_state']??null)==='purged'&&$e['purged_at']!==null,'real_mariadb_evidence_purge_tombstone');
 if(!preg_match('~^uploads/id_verify/([a-f0-9]{64}\.(?:jpg|png))$~D',$e['storage_reference'],$m))throw new RuntimeException('OWNED_TEST_PATH_REQUIRED');
 $path=oroconnect_uploads_root().DIRECTORY_SEPARATOR.'id_verify'.DIRECTORY_SEPARATOR.$m[1];$ok(!file_exists($path)&&!is_link($path),'only_new_owned_ciphertext_absence_verified');
 $q=$db->prepare("SELECT action,response_schema_json FROM registration_intake_operations WHERE intake_id=(SELECT id FROM registration_intakes WHERE public_id=?) AND action IN ('retention_reserved','retention_deleted','retention_hold','retention_release')");$q->execute([$case['intake_id']]);$events=$q->fetchAll(PDO::FETCH_ASSOC);$deleted=[];$held=false;$released=false;
 foreach($events as $v){$b=json_decode($v['response_schema_json'],true,16,JSON_THROW_ON_ERROR);if(($b['evidence_id']??null)!==$e['public_id'])continue;if($v['action']==='retention_deleted')$deleted[$b['category']]=$b;if($v['action']==='retention_hold')$held=true;if($v['action']==='retention_release')$released=true;}
 $ok(isset($deleted['intake_metadata'],$deleted['source_images'])&&$deleted['source_images']['source_file_absent']===true,'both_canonical_deletion_audits_persisted');
 $ok($held&&$released,'actual_hold_and_release_audits_preserved');
 $journalDir=$dir.DIRECTORY_SEPARATOR.'journal';$first=json_decode(file_get_contents($journalDir.DIRECTORY_SEPARATOR.'000001.json'),true,16,JSON_THROW_ON_ERROR);$dataset=$first['payload']['dataset_id'];
 $p=['execution_authorized'=>true,'dataset_id'=>$dataset,'directory'=>$journalDir,'key_file'=>$dir.DIRECTORY_SEPARATOR.'journal-test.key','minimum_sequence'=>0,'checkpoint_sha256'=>hash('sha256','oroconnect-recovery-v1:'.$dataset),'expires_at'=>time()+60,'approval_reference'=>'READ ONLY FICTIONAL TEST JOURNAL'];
 $journal=new RegistrationRecoveryJournal($p,(int)$case['admin_id']);$d=RegistrationRecoveryJournal::disposition($journal->snapshot(),$e['public_id'],RegistrationRecoveryJournal::binding($e));
 $ok($d['deleted']&&!$d['held']&&$d['inflight']===[],'real_external_journal_chain_and_tombstone_verified');
 $ok(count($deleted)===2,'no_other_erasure_category_claimed');
 $db->rollBack();echo json_encode(['status'=>'ACTUAL_BASIC_RETENTION_READONLY_ACCEPTANCE_PASS','checks'=>$checks,'database_writes'=>0,'files_changed'=>0,'new_registrations'=>0,'new_manual_decisions'=>0,'genuine_emails_sent'=>0,'sms_sent'=>0,'native_android_tested'=>false,'production_changed'=>false]),PHP_EOL;
}catch(Throwable $x){if($db->inTransaction())$db->rollBack();throw $x;}

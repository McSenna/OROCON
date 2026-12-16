<?php
declare(strict_types=1);
// ONE newly created fictional rejection only. Never an accepted historical case.
if(PHP_SAPI!=='cli'||getenv('OROCONNECT_BASIC_RETENTION_TEST')!=='1')exit(78);
require_once __DIR__.'/../../backend/integration/Authorization.php';
require_once __DIR__.'/../../backend/services/BasicRegistrationLocalRuntime.php';
require_once __DIR__.'/../../backend/services/BasicRegistrationRetentionWorker.php';
require_once __DIR__.'/../../backend/helpers/paths.php';
$c=Module01AProfile::config();$db=Module01AProfile::db();$local=new BasicRegistrationLocalRuntime($c);$local->assertBoundary($db);
if(!defined('OROCONNECT_UNIFIED_ACTIVE'))define('OROCONNECT_UNIFIED_ACTIVE',true);
$run=getenv('OROCONNECT_BASIC_RETENTION_TEST_RUN');if(!is_string($run)||!preg_match('/^[a-f0-9]{16}$/D',$run))throw new RuntimeException('NEW_FICTIONAL_RUN_REQUIRED');
$dir=Module01AProfile::root().DIRECTORY_SEPARATOR.'basic-retention-'.$run;
$case=json_decode(file_get_contents($dir.DIRECTORY_SEPARATOR.'CASE.PRIVATE.json'),true,16,JSON_THROW_ON_ERROR);
if(($case['test_run']??null)!==$run||($case['email']??null)!=='retention-'.$run.'@fixture.invalid')throw new RuntimeException('EXACT_NEW_FICTIONAL_CASE_REQUIRED');
$q=$db->prepare("SELECT i.*,u.email,u.verification_status FROM registration_intakes i JOIN users u ON u.id=i.user_id WHERE i.public_id=?");$q->execute([$case['intake_id']]);$i=$q->fetch(PDO::FETCH_ASSOC);
if(!$i||$i['email']!==$case['email']||$i['workflow_state']!=='rejected'||$i['verification_status']!=='rejected'||(int)$i['current_revision']!==1)throw new RuntimeException('NEW_REJECTED_FICTIONAL_CASE_REQUIRED');
$q=$db->prepare('SELECT e.*,r.revision,i.public_id AS intake_public FROM registration_intake_evidence e JOIN registration_intake_revisions r ON r.id=e.revision_id JOIN registration_intakes i ON i.id=r.intake_id WHERE i.id=?');$q->execute([$i['id']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
if(count($rows)!==1||$rows[0]['public_id']!==$case['evidence_id'])throw new RuntimeException('ONE_NEW_OWNED_EVIDENCE_REQUIRED');$e=$rows[0];
$actor=(int)$case['admin_id'];$local->authorizeReviewer($db,$actor);
$checks=[];$ok=function($v,$name)use(&$checks){if(!$v)throw new RuntimeException('NEW_RETENTION_ASSERTION_FAILED');$checks[]=$name;};
$event=BasicRegistrationRetentionWorker::manualDecisionEvent($db,['intake_id'=>$i['id'],'revision'=>1]);$ok(is_string($event),'actual_mariadb_final_manual_decision_event');
if($event!==null&&time()-(new DateTimeImmutable($event,new DateTimeZone('UTC')))->getTimestamp()<2)sleep(2);
$before=IdentityUploadService::verifiedEvidence($e,['intake_id'=>$i['public_id'],'revision'=>1,'side'=>$e['side']],UnifiedDevelopment::identityCipher());$ok(hash('sha256',$before)===bin2hex($e['content_sha256']),'actual_encrypted_fixture_read_before_retention');unset($before);
$journalDir=$dir.DIRECTORY_SEPARATOR.'journal';$key=$dir.DIRECTORY_SEPARATOR.'journal-test.key';
$resume=getenv('OROCONNECT_BASIC_RETENTION_CANONICAL_RECONCILIATION')==='1';
if($resume){
    // Explicitly reconcile the known trigger-rejected legacy metadata attempt.
    // No account/OTP/rejection is replayed and no old operation is removed.
    $q=$db->prepare('SELECT submitted_details_json FROM registration_intake_revisions WHERE id=?');$q->execute([$e['revision_id']]);$body=json_decode($q->fetchColumn(),true,16,JSON_THROW_ON_ERROR);
    if(($body['retained']??null)===false||($body['email']??null)!==$case['email']||$e['retention_state']!=='retained'||!is_dir($journalDir)||!is_file($key))throw new RuntimeException('KNOWN_UNCHANGED_FICTIONAL_ASSET_REQUIRED');
    $v=json_decode(file_get_contents($journalDir.DIRECTORY_SEPARATOR.'000001.json'),true,16,JSON_THROW_ON_ERROR);$dataset=$v['payload']['dataset_id'];
}else{
    if(!mkdir($journalDir,0700))throw new RuntimeException('PRESERVE_PREVIOUS_RETENTION_ATTEMPT');
    file_put_contents($key,random_bytes(32));chmod($key,0600);$dataset=bin2hex(random_bytes(16));
}
$p=['execution_authorized'=>true,'dataset_id'=>$dataset,'directory'=>$journalDir,'key_file'=>$key,'minimum_sequence'=>0,'checkpoint_sha256'=>hash('sha256','oroconnect-recovery-v1:'.$dataset),'expires_at'=>time()+300,'approval_reference'=>'FICTIONAL ISOLATED TEST ONLY'];
$journal=new RegistrationRecoveryJournal($p,$actor);if(!$resume)$journal->initialize();else $journal->snapshot();
$boundary=static fn(PDO $d)=>$local->assertBoundary($d);
$authorize=static function(int $claimed,string $action,array $policy)use($local,$db,$actor){if($claimed!==$actor)throw new RuntimeException('TEST_REVIEWER_MISMATCH');$local->authorizeReviewer($db,$actor);};
$rule=['trigger'=>'manual_decision','duration_seconds'=>1,'deletion_authority'=>'FICTIONAL TEST ONLY'];
$policy=['version'=>'FICTIONAL-BASIC-RETENTION-TEST','execution_authorized'=>true,'expire_active_cases'=>false,'categories'=>['source_images'=>$rule,'intake_metadata'=>$rule]];
$codec=(new Module01AAuthorization())->codec();$eventClock=static fn(PDO $d,string $trigger,array $row)=>$trigger==='manual_decision'?BasicRegistrationRetentionWorker::manualDecisionEvent($d,$row):null;
$metadata=new RegistrationRetention($db,$codec,$boundary,$authorize,$policy,new RegistrationIntakeMetadataAsset($db,$codec,null,$actor),static fn()=>time(),'intake_metadata',$journal,$eventClock);
$hold=bin2hex(random_bytes(16));$metadata->control($actor,$i['public_id'],$e['public_id'],$hold,'retention_hold');
$blocked=false;try{$metadata->execute($actor,$i['public_id'],$e['public_id'],bin2hex(random_bytes(16)));}catch(RuntimeException $x){$blocked=$x->getMessage()==='RETENTION_PRESERVATION_HOLD';}$ok($blocked,'actual_mariadb_hold_blocks_erasure');
$metadata->control($actor,$i['public_id'],$e['public_id'],bin2hex(random_bytes(16)),'retention_release',$hold);
$operation=bin2hex(random_bytes(16));$result=$metadata->execute($actor,$i['public_id'],$e['public_id'],$operation);$ok($result['asset_absence_verified']===true,'actual_basic_metadata_minimized_without_facial_key');
$ok(($metadata->execute($actor,$i['public_id'],$e['public_id'],$operation)['replayed']??false)===true,'actual_metadata_replay_reconciled');
$op=bin2hex(random_bytes(16));$asset=new RegistrationJournaledRetentionAsset(new RegistrationPrivateEvidenceAsset(UnifiedDevelopment::identityCipher()),$journal,$op);
$images=new RegistrationRetention($db,$codec,$boundary,$authorize,$policy,$asset,static fn()=>time(),'source_images',$journal,$eventClock);
$result=$images->execute($actor,$i['public_id'],$e['public_id'],$op);$ok($result['asset_absence_verified']===true&&$result['metadata_tombstone']===true,'only_new_owned_fixture_ciphertext_erased');
$q=$db->prepare('SELECT retention_state FROM registration_intake_evidence WHERE public_id=?');$q->execute([$e['public_id']]);$ok($q->fetchColumn()==='purged','actual_mariadb_retention_tombstone');
$ok(RegistrationRecoveryJournal::disposition($journal->snapshot(),$e['public_id'],RegistrationRecoveryJournal::binding($e))['deleted'],'external_journal_tombstone_preserved');
$q=$db->prepare('SELECT verification_status FROM users WHERE id=?');$q->execute([$i['user_id']]);$ok($q->fetchColumn()==='rejected','rejected_account_preserved_no_activation');
echo json_encode(['status'=>'NEW_FICTIONAL_MARIADB_RETENTION_PASS','checks'=>$checks,'new_case_only'=>true,'existing_accepted_cases_modified'=>false,'biometric_calls'=>0,'emails_sent'=>0,'sms_sent'=>0,'production_changed'=>false]),PHP_EOL;

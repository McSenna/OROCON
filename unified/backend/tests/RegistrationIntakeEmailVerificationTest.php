<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/RegistrationIntakeEmailVerification.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE registration_intake_operations(id INTEGER PRIMARY KEY,intake_id INTEGER,revision INTEGER,action TEXT,status TEXT,response_schema_json TEXT)');
$db->exec('CREATE TABLE registration_email_otps(id INTEGER PRIMARY KEY,email TEXT,verified_at TEXT,consumed_at TEXT)');
$checks=[];
function check(string $name,bool $pass):void{global $checks;$checks[]=['check'=>$name,'pass'=>$pass];if(!$pass)throw new RuntimeException('EMAIL_STATUS_REGRESSION');}
function op(int $case,int $rev,string $action,array|string $body,string $status='succeeded'):void{global $db;$q=$db->prepare('INSERT INTO registration_intake_operations(intake_id,revision,action,status,response_schema_json)VALUES(?,?,?,?,?)');$q->execute([$case,$rev,$action,$status,is_array($body)?json_encode($body,JSON_THROW_ON_ERROR):$body]);}
function proof(int $id,string $email='applicant@fixture.invalid',?string $verified='2026-12-10 01:00:00',?string $consumed='2026-12-10 01:01:00'):void{global $db;$q=$db->prepare('INSERT INTO registration_email_otps VALUES(?,?,?,?)');$q->execute([$id,$email,$verified,$consumed]);}
function bound(int $case,int $rev,string $id):void{op($case,$rev,'email_otp',['challenge_id'=>$id]);op($case,$rev,'otp_verify',['challenge_id'=>$id,'verified'=>true]);}
$email='applicant@fixture.invalid';
try{RegistrationIntakeEmailVerification::forRevision($db,1,1,$email);check('snapshot_required',false);}catch(LogicException){check('snapshot_required',true);}
$db->beginTransaction();
check('missing_proof_is_unknown',RegistrationIntakeEmailVerification::forRevision($db,1,1,$email)===null);
bound(1,1,'1');proof(1);check('bound_verified_consumed_proof_visible',RegistrationIntakeEmailVerification::forRevision($db,1,1,strtoupper($email))===true);
check('no_cross_revision_proof',RegistrationIntakeEmailVerification::forRevision($db,1,2,$email)===null);
check('no_cross_intake_proof',RegistrationIntakeEmailVerification::forRevision($db,2,1,$email)===null);
check('different_email_unknown',RegistrationIntakeEmailVerification::forRevision($db,1,1,'other@fixture.invalid')===null);
bound(2,1,'2');proof(2,$email,null);check('unverified_challenge_unknown',RegistrationIntakeEmailVerification::forRevision($db,2,1,$email)===null);
bound(3,1,'3');proof(3,$email,'2026-12-10 01:00:00',null);check('unconsumed_proof_not_submitted_verification',RegistrationIntakeEmailVerification::forRevision($db,3,1,$email)===null);
bound(4,1,'4');check('deleted_challenge_unknown',RegistrationIntakeEmailVerification::forRevision($db,4,1,$email)===null);
bound(5,1,'5');proof(5);op(5,1,'email_otp',['challenge_id'=>'6']);check('newer_issue_invalidates_old_ledger_binding',RegistrationIntakeEmailVerification::forRevision($db,5,1,$email)===null);
bound(6,1,'6');proof(6);op(6,1,'otp_verify',['challenge_id'=>'6','verified'=>false]);check('negative_ledger_not_promoted',RegistrationIntakeEmailVerification::forRevision($db,6,1,$email)===null);
bound(7,1,'7');proof(7);op(7,1,'otp_verify','{broken');check('malformed_latest_proof_unknown',RegistrationIntakeEmailVerification::forRevision($db,7,1,$email)===null);
bound(8,1,'8');proof(8);op(8,1,'otp_verify',['challenge_id'=>'8','verified'=>false],'failed');check('failed_attempt_does_not_replace_successful_proof',RegistrationIntakeEmailVerification::forRevision($db,8,1,$email)===true);
check('invalid_email_unknown',RegistrationIntakeEmailVerification::forRevision($db,1,1,'not-an-email')===null);
$dto=['email_verified'=>RegistrationIntakeEmailVerification::forRevision($db,1,1,$email)];check('result_contains_boolean_only',json_encode($dto)==='{"email_verified":true}');
$db->rollBack();
echo json_encode(['status'=>'REGISTRATION_EMAIL_STATUS_DATABASE_REGRESSION_PASS','checks'=>$checks,'database'=>'SQLite in-memory fictional rows','production_calls'=>0,'accounts_activated'=>0,'codes_or_challenges_returned'=>false,'actual_http_tested'=>false],JSON_THROW_ON_ERROR).PHP_EOL;

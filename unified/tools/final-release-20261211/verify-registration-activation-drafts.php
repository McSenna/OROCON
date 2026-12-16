<?php
declare(strict_types=1);
// Only the new packet is exercised. No config loader, DB, OCR, mail or HTTP.
if(PHP_SAPI!=='cli'||extension_loaded('pdo_mysql'))exit(78);
require_once __DIR__.'/../../backend/services/BasicRegistrationPrivatePolicy.php';
if($argc>2||($argc===2&&$argv[1]!=='--retention-r4'))exit(78);
$current=$argc===2;
$root=realpath(__DIR__.($current?'/../../releases/registration-activation-v16-20261211-r4':'/../../releases/registration-activation-v16-20261211-r1'));
if($root===false)exit(1);$n=0;
function checkDraft(bool $v):void{global $n;if(!$v)throw new RuntimeException('ACTIVATION_DRAFT_CHECK_FAILED');$n++;}
function readDraft(string $name):array{global $root;$p=$root.'/'.$name;if(!is_file($p)||is_link($p))throw new RuntimeException('DRAFT_CUSTODY_REQUIRED');return json_decode(file_get_contents($p),true,24,JSON_THROW_ON_ERROR);}
function refuseDraft(Closure $fn,string $code):void{try{$fn();}catch(RuntimeException $e){checkDraft($e->getMessage()===$code);return;}throw new RuntimeException('INACTIVE_DRAFT_WAS_ACCEPTED');}
$release=readDraft('drafts/release.DRAFT.json');$artifacts=[];
foreach(BasicRegistrationProductionPolicy::ARTIFACTS as $key)$artifacts[$key]=readDraft('drafts/'.$key.'.DRAFT.json');
checkDraft(array_keys($release['institutional'])===BasicRegistrationProductionPolicy::INSTITUTIONAL);
foreach($release['institutional']as $row)checkDraft($row===['approved'=>false,'reference'=>null,'sha256'=>null]);
foreach($release['accepted']as $value)checkDraft($value===false);
checkDraft($release['public_registration_authorized']===false&&$release['real_id_processing_authorized']===false);
checkDraft($release['biometric_processing_authorized']===false&&$release['automatic_account_activation_authorized']===false);
checkDraft($artifacts['basic']['reviewer_ids']===[]&&$artifacts['profiles']['variants']===[]);
foreach($artifacts['basic']['capabilities']as $value)checkDraft($value===false);
refuseDraft(fn()=>new BasicRegistrationCapabilities($artifacts['basic'],false),'BASIC_REGISTRATION_POLICY_REQUIRED');
$plan=readDraft('PRIVATE-CONFIGURATION-CHANGESET.DRAFT.json');$candidate=$plan['intended_after_approval'];
refuseDraft(fn()=>BasicRegistrationProductionPolicy::validate($candidate,$release,$artifacts,time()),'BASIC_INSTITUTIONAL_ACTIVATION_REQUIRED');
// The preparation supplies no server enablement or real files. Prove that the
// actual production factory refuses before accessing private policy contents.
foreach(['OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED','OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256','OROCONNECT_UNIFIED_CONFIG','OROCONNECT_UNIFIED_CONFIG_SHA256']as $name)putenv($name);
refuseDraft(fn()=>BasicRegistrationPrivatePolicy::fromServer(),'BASIC_PRODUCTION_RUNTIME_DISABLED');
checkDraft($plan['status']==='INACTIVE_DRAFT_NOT_A_LOADABLE_CONFIGURATION');
checkDraft(!array_key_exists('db_password',$candidate)&&!array_key_exists('smtp',$candidate));
checkDraft($plan['sms']['activate']===false&&$plan['sms']['send_tests']===false);
checkDraft($artifacts['masterlist']['automatic_record_creation']===false&&$artifacts['masterlist']['manual_unique_match_required']===true);
if($current){
 checkDraft($artifacts['retention']['execution_authorized']===false&&$artifacts['retention']['expires_at']===0);
 checkDraft($candidate['retention_operator_user_id']===null);
 checkDraft($candidate['registration_recovery']['execution_authorized']===false);
 checkDraft($candidate['registration_recovery']['journal']['execution_authorized']===false);
 checkDraft($plan['conditional_private_operator_authorization']['capabilities']===[]);
}
echo json_encode(['status'=>'INACTIVE_REGISTRATION_DRAFTS_DENIED_AS_REQUIRED','checks'=>$n,'institutional_approval_claimed'=>false,'database_connections'=>0,'http_requests'=>0,'emails_sent'=>0,'sms_sent'=>0,'private_configuration_read'=>false,'production_changed'=>false]),PHP_EOL;

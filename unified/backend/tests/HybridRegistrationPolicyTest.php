<?php
declare(strict_types=1);
// Inert unit metadata only (reuses the basic production-policy fixture).
// No runtime activation, file custody, DB, email, images or institutional claim.
if(PHP_SAPI!=='cli'||extension_loaded('pdo_mysql'))exit(78);
ob_start();require __DIR__.'/BasicRegistrationProductionPolicyTest.php';ob_end_clean();
$base=$n;
verifiedBasicPolicy(BasicRegistrationProductionPolicy::validate($c,$r,$a,$now)->enabled('registration'),'manual basic fixture still valid');

$hc=$c;$hc['automatic_account_activation_authorized']=true;
$hr=$r;$hr['automatic_account_activation_authorized']=true;
foreach(BasicRegistrationProductionPolicy::HYBRID_INSTITUTIONAL as $key)$hr['institutional'][$key]=['approved'=>true,'reference'=>'INERT-ONLY','sha256'=>str_repeat('e',64)];
foreach(BasicRegistrationProductionPolicy::HYBRID_ACCEPTANCE as $key)$hr['accepted'][$key]=true;
$ha=$a;$ha['masterlist']['automatic_unique_match_allowed']=true;
$ha['automatic_approval']=['schema'=>'oroconnect.hybrid-registration-auto-approval.v1','approved'=>true,'synthetic_only'=>false,'version'=>'INERT-ONLY','approved_by'=>'INERT UNIT TEST','approval_reference'=>'INERT-ONLY',
 'policy_sha256'=>str_repeat('f',64),'expires_at'=>$now+300,'name_matching'=>'strict-normalized-four-field','fuzzy_matching'=>false,'required_corroboration'=>['birthdate'],
 'require_verified_email'=>true,'allowed_email_domains'=>['gmail.com'],'accepted_id_types'=>$a['basic']['accepted_id_types'],'duplicate_checks'=>['email','masterlist_link','pending_claim'],
 'corrected_identity_fields'=>'manual-review','biometric_verification'=>false,'liveness_detection'=>false];
bindBasicArtifacts($hr,$ha);
$cap=BasicRegistrationProductionPolicy::validate($hc,$hr,$ha,$now);
verifiedBasicPolicy($cap->enabled('registration')&&$cap->enabled('manual_review')&&!$cap->enabled('enhanced_facial_comparison'),'hybrid mode validates with manual review kept and no facial comparison');
verifiedBasicPolicy(BasicRegistrationProductionPolicy::hybridRequested($hc,$hr)&&!BasicRegistrationProductionPolicy::hybridRequested($c,$r),'hybrid detection needs both pinned records');

// Hybrid never relaxes the biometric prohibition.
foreach([[$hc,'c'],[$hr,'r']]as [$x,$which]){$x['biometric_processing_authorized']=true;
 refusedBasicPolicy(fn()=>$which==='c'?BasicRegistrationProductionPolicy::validate($x,$hr,$ha,$now):BasicRegistrationProductionPolicy::validate($hc,$x,$ha,$now),'biometrics stay forbidden in hybrid ('.$which.')');}
// Both records must agree.
refusedBasicPolicy(fn()=>BasicRegistrationProductionPolicy::validate($hc,$r,$a,$now),'configuration alone cannot enable automatic activation');
$x=$hr;bindBasicArtifacts($x,$a);refusedBasicPolicy(fn()=>BasicRegistrationProductionPolicy::validate($c,$x,$a,$now),'release alone cannot enable automatic activation');
// Exact artifact set in each mode.
refusedBasicPolicy(fn()=>BasicRegistrationProductionPolicy::validate($hc,$hr,$a+['masterlist'=>$ha['masterlist']],$now),'hybrid requires the automatic-approval artifact');
$x=$r;bindBasicArtifacts($x,$ha);refusedBasicPolicy(fn()=>BasicRegistrationProductionPolicy::validate($c,$x,$ha,$now),'manual mode refuses an automatic-approval artifact');
$m=$a;$m['masterlist']['automatic_unique_match_allowed']=true;$x=$r;bindBasicArtifacts($x,$m);refusedBasicPolicy(fn()=>BasicRegistrationProductionPolicy::validate($c,$x,$m,$now),'manual mode refuses automatic Masterlist matching');
// Institutional records and acceptance are mandatory, never defaulted.
foreach(BasicRegistrationProductionPolicy::HYBRID_INSTITUTIONAL as $key){$x=$hr;unset($x['institutional'][$key]);refusedBasicPolicy(fn()=>BasicRegistrationProductionPolicy::validate($hc,$x,$ha,$now),'hybrid institutional record '.$key);}
foreach(BasicRegistrationProductionPolicy::HYBRID_ACCEPTANCE as $key){$x=$hr;$x['accepted'][$key]=false;refusedBasicPolicy(fn()=>BasicRegistrationProductionPolicy::validate($hc,$x,$ha,$now),'hybrid acceptance '.$key);}
$x=$ha;$x['masterlist']['automatic_unique_match_allowed']=false;$y=$hr;bindBasicArtifacts($y,$x);refusedBasicPolicy(fn()=>BasicRegistrationProductionPolicy::validate($hc,$y,$x,$now),'Masterlist custodian must allow automatic unique matching');
// Artifact content is pinned and strictly validated.
$x=$ha;$x['automatic_approval']['fuzzy_matching']=true;refusedBasicPolicy(fn()=>BasicRegistrationProductionPolicy::validate($hc,$hr,$x,$now),'artifact change breaks the release pin');
foreach(['fuzzy_matching'=>true,'liveness_detection'=>true,'biometric_verification'=>true,'synthetic_only'=>true,'expires_at'=>$now,'accepted_id_types'=>['passport'],'corrected_identity_fields'=>'automatic']as $key=>$value){
 $x=$ha;$x['automatic_approval'][$key]=$value;$y=$hr;bindBasicArtifacts($y,$x);refusedBasicPolicy(fn()=>BasicRegistrationProductionPolicy::validate($hc,$y,$x,$now),'automatic artifact refuses '.$key);}
$x=$ha;$x['automatic_approval']['accepted_id_types']=['national_id','postal_id'];$y=$hr;bindBasicArtifacts($y,$x);
if(!in_array('postal_id',$a['basic']['accepted_id_types'],true))refusedBasicPolicy(fn()=>BasicRegistrationProductionPolicy::validate($hc,$y,$x,$now),'automatic ID types cannot exceed basic policy');

echo json_encode(['status'=>'HYBRID_REGISTRATION_POLICY_CONTRACT_PASS','base_checks'=>$base,'hybrid_checks'=>$n-$base,'institutional_approval_claimed'=>false,'database_connections'=>0,'production_changed'=>false]),PHP_EOL;

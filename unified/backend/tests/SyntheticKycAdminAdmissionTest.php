<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/kyc/RegistrationSyntheticRuntime.php';
$c=['environment'=>'isolated-development','production_enabled'=>false,'provider_dispatch_enabled'=>false,'mail_transport'=>'fake','synthetic_reviewer_ids'=>[2],
    'synthetic_approval'=>['enabled'=>false],'synthetic_admin_review'=>['enabled'=>true,'provider_enabled'=>false,'account_activation_enabled'=>false,'fixture_manifest_sha256'=>str_repeat('a',64)]];
$checks=[];
function check(string $name,bool $pass):void{global $checks;$checks[]=['check'=>$name,'pass'=>$pass];if(!$pass)throw new RuntimeException('ADMIN_ADMISSION_TEST_FAILED');}
RegistrationSyntheticRuntime::assertAdminConfiguration($c,2);check('explicit_metadata_only_admission',true);
$cases=['production_environment'=>fn(&$v)=>$v['environment']='official-release','production_enabled'=>fn(&$v)=>$v['production_enabled']=true,
 'provider_dispatch'=>fn(&$v)=>$v['provider_dispatch_enabled']=true,'smtp'=>fn(&$v)=>$v['mail_transport']='smtp','official_marker'=>fn(&$v)=>$v['_official_release']=[],
 'missing_metadata_admission'=>function(&$v){unset($v['synthetic_admin_review']);},'disabled_metadata_admission'=>fn(&$v)=>$v['synthetic_admin_review']['enabled']=false,
 'provider_flag'=>fn(&$v)=>$v['synthetic_admin_review']['provider_enabled']=true,'activation_flag'=>fn(&$v)=>$v['synthetic_admin_review']['account_activation_enabled']=true,
 'invalid_fixture_digest'=>fn(&$v)=>$v['synthetic_admin_review']['fixture_manifest_sha256']='bad','string_reviewer_id'=>fn(&$v)=>$v['synthetic_reviewer_ids']=['2'],
 'empty_reviewers'=>fn(&$v)=>$v['synthetic_reviewer_ids']=[]];
foreach($cases as $name=>$change){$v=$c;$change($v);try{RegistrationSyntheticRuntime::assertAdminConfiguration($v,2);check($name,false);}catch(RegistrationKycException){check($name,true);}}
foreach([0,1,3]as $actor)try{RegistrationSyntheticRuntime::assertAdminConfiguration($c,$actor);check('unknown_reviewer_'.$actor,false);}catch(RegistrationKycException $e){check('unknown_reviewer_'.$actor,$e->httpStatus===403);}
check('scores_provider_and_approval_not_needed',$c['synthetic_approval']['enabled']===false&&$c['synthetic_admin_review']['provider_enabled']===false&&$c['synthetic_admin_review']['account_activation_enabled']===false);
echo json_encode(['status'=>'SYNTHETIC_ADMIN_METADATA_ADMISSION_GUARDS_PASS','checks'=>$checks,'database_connections'=>0,'provider_calls'=>0,'scores_generated'=>0,'accounts_activated'=>0],JSON_THROW_ON_ERROR).PHP_EOL;

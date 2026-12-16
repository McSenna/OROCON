<?php
declare(strict_types=1);
// Inert scope regression only. Real admission must still reject without its
// private policy; this test never supplies one or grants reviewer authority.
if(PHP_SAPI!=='cli'||extension_loaded('pdo_mysql'))exit(78);
require_once __DIR__.'/../services/OfficialStaffCompatibility.php';
require_once __DIR__.'/../services/BasicRegistrationProductionPolicy.php';
$checks=0;function staffScopeCheck(bool $ok):void{global $checks;if(!$ok)throw new RuntimeException('BASIC_STAFF_SCOPE_REGRESSION');$checks++;}
foreach(['OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED','OROCONNECT_UNIFIED_CONFIG','OROCONNECT_UNIFIED_CONFIG_SHA256','OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256']as $key)putenv($key);
$basic=['release_scope'=>BasicRegistrationProductionPolicy::SCOPE,'_official_release'=>['release_scope'=>BasicRegistrationProductionPolicy::SCOPE],'preserved_admin_statuses'=>[1=>'unverified']];
$row=['role'=>'admin','verification_status'=>'unverified'];
$compat=OfficialStaffCompatibility::fromConfiguration($basic);
// A recognized basic scope must reach the SAME real private verifier rather
// than silently discarding the existing exact compatibility mapping.
$denied=false;try{$compat(1,$row);}catch(RuntimeException $e){$denied=$e->getMessage()==='BASIC_PRODUCTION_RUNTIME_DISABLED';}
staffScopeCheck($denied);
foreach([[2,$row],[1,['role'=>'resident','verification_status'=>'unverified']],[1,['role'=>'admin','verification_status'=>'suspended']],[1,['role'=>'admin','verification_status'=>'pending']]]as [$id,$account])staffScopeCheck($compat($id,$account)===false);
foreach([[],[2=>'unverified'],[1=>'unverified',2=>'unverified']]as $mapping){$bad=$basic;$bad['preserved_admin_statuses']=$mapping;staffScopeCheck(OfficialStaffCompatibility::fromConfiguration($bad)(1,$row)===false);}
$bad=$basic;$bad['_official_release']['release_scope']='other';staffScopeCheck(OfficialStaffCompatibility::fromConfiguration($bad)(1,$row)===false);
staffScopeCheck($row['verification_status']==='unverified');
echo json_encode(['status'=>'BASIC_PRESERVED_STAFF_SCOPE_BOUNDARY_PASS','checks'=>$checks,'private_admission_required'=>true,'private_configurations_loaded'=>0,'database_connections'=>0,'reviewer_permissions_granted'=>0,'account_status_rewrites'=>0,'provider_calls'=>0,'production_changed'=>false]),PHP_EOL;

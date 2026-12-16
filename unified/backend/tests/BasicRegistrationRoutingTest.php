<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||extension_loaded('pdo_mysql'))exit(78);
require_once __DIR__.'/../config/UnifiedDevelopment.php';
require_once __DIR__.'/../config/RegistrationHttpAdmission.php';
$checks=0;function routeCheck(bool $v):void{global $checks;if(!$v)throw new RuntimeException('BASIC_ROUTING_CHECK_FAILED');$checks++;}
$approval=str_repeat('b',64);$c=['environment'=>'genuine-development','production_enabled'=>false,'release_scope'=>BasicRegistrationProductionPolicy::SCOPE,
 '_official_release'=>['release_scope'=>BasicRegistrationProductionPolicy::SCOPE],'official_release'=>['sha256'=>$approval],
 'db_name'=>'oro_live_v2','backend_sapi'=>'apache2handler','backend_port'=>443];
$server=['HTTP_HOST'=>'oroconnect.tech','SERVER_NAME'=>'oroconnect.tech','HTTPS'=>'on','SERVER_PORT'=>'443','REMOTE_ADDR'=>'127.0.0.1',
 'OROCONNECT_BASIC_VHOST'=>hash('sha256','oroconnect-basic-registration:'.$approval.':oro_live_v2')];
routeCheck(RegistrationHttpAdmission::admitted($c,$server,'apache2handler'));
$fpm=$c;$fpm['backend_sapi']='fpm-fcgi';routeCheck(RegistrationHttpAdmission::admitted($fpm,$server,'fpm-fcgi'));
foreach([['HTTP_HOST'=>'other.invalid'],['HTTP_X_FORWARDED_PROTO'=>'https'],['HTTP_FORWARDED'=>'proto=https'],['HTTP_X_FORWARDED_FOR'=>'127.0.0.1'],['OROCONNECT_BASIC_VHOST'=>'bad']]as $v)routeCheck(!RegistrationHttpAdmission::admitted($c,array_replace($server,$v),'apache2handler'));
routeCheck(!RegistrationHttpAdmission::admitted($c,$server,'cli-server'));
foreach(['register','register/intake/synthetic-fixture','registration/kyc/verify','face/verify','face/review/approve','admin/auto-approval/reinstate','admin/registration-intake/kyc-review','register/intake%2fsubmit']as $route){
 routeCheck(CoreReleasePolicy::blocked($route)&&!BasicRegistrationProductionPolicy::identityRouteAllowed('POST',$route));
}
foreach(['register/intake','register/intake/evidence','register/intake/extract','register/intake/review','register/email-otp/request','register/email-otp/verify','register/intake/submit','admin/registration-intake/basic-decision']as $route)routeCheck(BasicRegistrationProductionPolicy::identityRouteAllowed('POST',$route));
routeCheck(!CoreReleasePolicy::blocked('admin/auto-approval/suspend'));
routeCheck(!CoreReleasePolicy::emailAllowed($c));
$mail=$c;$mail['notifications']['email_enabled']=true;routeCheck(!CoreReleasePolicy::emailAllowed($mail));
$mail['_official_release']['email_delivery_authorized']=true;routeCheck(CoreReleasePolicy::emailAllowed($mail));
$mail['_official_release']['release_scope']='core-services-kyc-disabled';routeCheck(!CoreReleasePolicy::emailAllowed($mail));
echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'SHARED_NATIVE_ADMISSION_CLOSED_BASIC_ROUTES_AND_SEPARATE_EMAIL_GRANT',
 'native_http_sapi_executed'=>false,'database_connections'=>0,'smtp_calls'=>0,'production_changed'=>false]),PHP_EOL;

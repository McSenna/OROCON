<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[]||extension_loaded('curl'))exit(78);
require_once __DIR__.'/../services/BasicRegistrationProductionRuntime.php';
$checks=0;function runtimeCheck(bool $pass):void{global $checks;if(!$pass)throw new RuntimeException('BASIC_RUNTIME_INERT_CHECK_FAILED');++$checks;}
$approval=str_repeat('b',64);$c=['backend_sapi'=>'apache2handler','release_scope'=>BasicRegistrationProductionPolicy::SCOPE,'db_name'=>'oro_live_v2'];
$server=['HTTPS'=>'on','SERVER_PORT'=>'443','SERVER_NAME'=>'oroconnect.tech','REMOTE_ADDR'=>'127.0.0.1','OROCONNECT_BASIC_VHOST'=>hash('sha256','oroconnect-basic-registration:'.$approval.':oro_live_v2')];
runtimeCheck(BasicRegistrationProductionRuntime::httpAdmitted($c,$server,'apache2handler',$approval));
$fpm=$c;$fpm['backend_sapi']='fpm-fcgi';runtimeCheck(BasicRegistrationProductionRuntime::httpAdmitted($fpm,$server,'fpm-fcgi',$approval));
foreach([['HTTPS'=>'off'],['SERVER_PORT'=>'80'],['SERVER_NAME'=>'other.invalid'],['REMOTE_ADDR'=>'not an IP'],['OROCONNECT_BASIC_VHOST'=>'fake'],['HTTP_ORIGIN'=>'http://oroconnect.tech'],['HTTP_ORIGIN'=>'https://other.invalid'],['OROCONNECT_STAGING_PROFILE'=>'1'],['OROCONNECT_MODULE01A_PROFILE'=>'1'],['OROCONNECT_LINUX_ACCEPTANCE_PROFILE'=>'1']]as $change)runtimeCheck(!BasicRegistrationProductionRuntime::httpAdmitted($c,array_replace($server,$change),'apache2handler',$approval));
$fake=$server;unset($fake['OROCONNECT_BASIC_VHOST']);$fake['HTTP_OROCONNECT_BASIC_VHOST']=$server['OROCONNECT_BASIC_VHOST'];$fake['HTTP_X_FORWARDED_PROTO']='https';runtimeCheck(!BasicRegistrationProductionRuntime::httpAdmitted($c,$fake,'apache2handler',$approval));
foreach(['cli','cli-server','cgi-fcgi']as $sapi)runtimeCheck(!BasicRegistrationProductionRuntime::httpAdmitted($c,$server,$sapi,$approval));
runtimeCheck(!BasicRegistrationProductionRuntime::httpAdmitted($c,$server,'apache2handler',str_repeat('a',64)));
runtimeCheck(!BasicRegistrationProductionRuntime::httpAdmitted(array_replace($c,['release_scope'=>'core-services-kyc-disabled']),$server,'apache2handler',$approval));
$flags=['OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED','OROCONNECT_UNIFIED_CONFIG','OROCONNECT_UNIFIED_CONFIG_SHA256','OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256'];$old=[];foreach($flags as $flag){$old[$flag]=getenv($flag);putenv($flag);}
try{
 $_SERVER['HTTP_X_OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED']='1';$_SESSION=['basic_registration_execution_enabled'=>true];$denied=false;
 try{BasicRegistrationProductionRuntime::fromServer();}catch(RuntimeException $e){$denied=$e->getMessage()==='BASIC_PRODUCTION_RUNTIME_DISABLED';}runtimeCheck($denied);
 $class=new ReflectionClass(BasicRegistrationProductionRuntime::class);runtimeCheck($class->getConstructor()->isPrivate());
 foreach([BasicRegistrationReviewAuthority::class,RegistrationIntakeSubmissionAuthorization::class,RegistrationIntakeOcrAuthorization::class,RegistrationIntakeManualMode::class,RegistrationIntakeBoundOtpDelivery::class]as $interface)runtimeCheck($class->implementsInterface($interface));
 echo json_encode(['status'=>'BASIC_PRODUCTION_RUNTIME_INERT_ADMISSION_PASS','checks'=>$checks,'scope'=>'PURE_NATIVE_HTTP_ADMISSION_AND_DISABLED_FACTORY','actual_runtime_constructed'=>false,'database_connections'=>0,'smtp_calls'=>0,'identity_processing_calls'=>0,'router_wired'=>false,'production_changed'=>false]),PHP_EOL;
}finally{foreach($old as $key=>$value)putenv($value===false?$key:$key.'='.$value);}

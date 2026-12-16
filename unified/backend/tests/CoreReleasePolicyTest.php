<?php
declare(strict_types=1);
require_once __DIR__.'/../services/kyc/RegistrationRuntimeConfiguration.php';
require_once __DIR__.'/../config/RegistrationHttpAdmission.php';
$checks=0;
$check=static function(bool $v)use(&$checks):void{++$checks;if(!$v)throw new RuntimeException('CORE_RELEASE_TEST_FAILED');};
$deny=static function(Closure $f)use($check):void{try{$f();}catch(RegistrationKycException){$check(true);return;}$check(false);};
$tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-core-policy-'.bin2hex(random_bytes(8));
mkdir($tmp,0700);mkdir($tmp.'/data',0700);
try{
    // In-memory fictional approval only; no environment flag, private release file or DB is supplied.
    $c=['environment'=>'official-release','release_scope'=>CoreReleasePolicy::SCOPE,'production_enabled'=>true,
        'provider_dispatch_enabled'=>true,'mail_transport'=>'smtp','backend_sapi'=>'apache2handler','backend_port'=>443,
        'db_host'=>'127.0.0.1','db_port'=>3306,'db_name'=>'oro_live_v2','db_user'=>'oro_live_svc','db_password'=>str_repeat('fictional-',4),
        'private_root'=>realpath($tmp),'private_datadir'=>realpath($tmp.'/data')];
    $c+=array_fill_keys(CoreReleasePolicy::DISABLED,false);
    $b=[];foreach(['db_host','db_port','db_name','db_user','private_datadir','private_root']as $k)$b[$k]=$c[$k];
    $gates=['backup_restore','migration_rehearsal','core_workflows','security_review','rollback_prepared'];
    $r=['release_scope'=>CoreReleasePolicy::SCOPE,'application_id'=>'com.oroconnect.mobile','api_origin'=>CoreReleasePolicy::ORIGIN,
        'version'=>'fictional-test','approved_by'=>'FICTIONAL TEST ONLY','approval_reference'=>'NOT ACTUAL APPROVAL','issued_at'=>100,'expires_at'=>200,
        'acceptance_sha256'=>str_repeat('a',64),'source_manifest_sha256'=>str_repeat('b',64),
        'database_binding_sha256'=>hash('sha256',RegistrationIntakePersistenceData::json($b)),
        'signer_sha256'=>'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b','accepted'=>array_fill_keys($gates,true)];
    $r+=array_fill_keys(CoreReleasePolicy::DISABLED,false);
    RegistrationReleaseAdmission::validate($c,$r,150);$check(true);
    $preserved=$c;$preserved['preserved_admin_statuses']=[1=>'unverified'];RegistrationReleaseAdmission::validate($preserved,$r,150);$check(true);
    foreach([[2=>'unverified'],[1=>'verified'],[1=>'suspended'],[1=>'unverified',2=>'unverified']]as $map){
        $bad=$c;$bad['preserved_admin_statuses']=$map;$deny(fn()=>RegistrationReleaseAdmission::validate($bad,$r,150));
    }
    foreach(CoreReleasePolicy::DISABLED as $key){
        $bad=$c;$bad[$key]=true;$deny(fn()=>RegistrationReleaseAdmission::validate($bad,$r,150));
        $bad=$r;unset($bad[$key]);$deny(fn()=>RegistrationReleaseAdmission::validate($c,$bad,150));
    }
    foreach($gates as $key){$bad=$r;$bad['accepted'][$key]=false;$deny(fn()=>RegistrationReleaseAdmission::validate($c,$bad,150));}
    foreach(['db_name'=>'oroconnect_db','db_port'=>33939,'backend_sapi'=>'cli-server','production_enabled'=>false]as $k=>$v){
        $bad=$c;$bad[$k]=$v;$deny(fn()=>RegistrationReleaseAdmission::validate($bad,$r,150));
    }
    $deny(fn()=>RegistrationReleaseAdmission::validate($c,$r,200));
    $bad=$r;$bad['release_scope']='full-registration';$deny(fn()=>RegistrationReleaseAdmission::validate($c,$bad,150));
    $normalized=$c;$normalized['environment']='genuine-development';$normalized['production_enabled']=false;$normalized['_official_release']=$r;
    $deny(fn()=>RegistrationRuntimeConfiguration::load($normalized,150));
    $server=['HTTP_HOST'=>'oroconnect.tech','HTTPS'=>'on','SERVER_PORT'=>'443','REMOTE_ADDR'=>'192.0.2.1',
        'OROCONNECT_CORE_VHOST'=>hash('sha256','oroconnect-core-release:oro_live_v2:'.CoreReleasePolicy::ORIGIN)];
    $check(RegistrationHttpAdmission::admitted($normalized,$server,'apache2handler'));
    foreach(['HTTP_HOST'=>'evil.invalid','HTTPS'=>'off','SERVER_PORT'=>'80','OROCONNECT_CORE_VHOST'=>'bad','HTTP_X_FORWARDED_PROTO'=>'https']as $k=>$v)
        $check(!RegistrationHttpAdmission::admitted($normalized,array_replace($server,[$k=>$v]),'apache2handler'));
    $forged=$server;$forged['HTTP_OROCONNECT_CORE_VHOST']=$forged['OROCONNECT_CORE_VHOST'];unset($forged['OROCONNECT_CORE_VHOST']);
    $check(!RegistrationHttpAdmission::admitted($normalized,$forged,'apache2handler'));
    // Derive coverage from the actual API map, including all legacy face/OCR/approval paths.
    $routes=require __DIR__.'/../routes/api.php';
    foreach($routes as $byMethod)foreach(array_keys($byMethod)as $route){
        if($route!=='admin/auto-approval/suspend'&&preg_match('~^(register(?:/|$)|face/|ocr/|admin/(?:auto-approval|enrichment))~',$route))$check(CoreReleasePolicy::blocked($route));
    }
    foreach(['registration/kyc/capture','admin/registration-intake/submit','face/selfie/123','%66ace/verify','/ocr/extract-id/']as $route)$check(CoreReleasePolicy::blocked($route));
    foreach(['login','me','csrf-token','admin/auth/verify-otp','password/recovery/request','documents/request','appointment/create',
        'complaint/create','admin/activity-logs','services/assistant','registration/status','admin/auto-approval/suspend']as $route)$check(!CoreReleasePolicy::blocked($route));
    $check(CoreReleasePolicy::capabilities()['facial_kyc_available']===false);
}finally{rmdir($tmp.'/data');rmdir($tmp);}
echo json_encode(['status'=>'PASS','checks'=>$checks,'database_connections'=>0,'network_requests'=>0,'real_approvals'=>0,'real_biometric_processing'=>false]),PHP_EOL;

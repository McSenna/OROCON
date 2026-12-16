<?php
declare(strict_types=1);
require_once __DIR__.'/../../tools/official-release-config/OfficialCoreRuntimeConfiguration.php';
require_once __DIR__.'/../services/local/HostedOroBotComposition.php';
$checks=0;
$check=static function(bool $ok)use(&$checks):void{++$checks;if(!$ok)throw new RuntimeException('OFFICIAL_RUNTIME_RENDER_TEST_FAILED');};
$deny=static function(Closure $work)use($check):void{try{$work();}catch(Throwable){$check(true);return;}$check(false);};
// Fictional in-memory source/approval only. Never write or activate this receipt.
$password='Fictional-only-database-password-12345!';
$environment="OROCONNECT_ENV=production\nOROCONNECT_DB_HOST=127.0.0.1\nOROCONNECT_DB_PORT=3306\nOROCONNECT_DB_NAME=oro_live_v2\nOROCONNECT_DB_USER=oro_live_svc\nOROCONNECT_DB_PASSWORD=$password\n";
$mail=['OROCONNECT_SMTP_HOST'=>'smtp.gmail.com','OROCONNECT_SMTP_PORT'=>'587','OROCONNECT_SMTP_USERNAME'=>'fictional@example.invalid',
    'OROCONNECT_SMTP_PASSWORD'=>'Fictional-only-mail-password','OROCONNECT_SMTP_FROM_EMAIL'=>'fictional@example.invalid',
    'OROCONNECT_SMTP_FROM_NAME'=>'Fictional Test','OROCONNECT_SMS_API_KEY'=>'Fictional-must-not-be-copied'];
$mailRaw='<?php return '.var_export($mail,true).';';
$source=str_repeat('a',64);$acceptance=str_repeat('b',64);
$binding=['db_host'=>'127.0.0.1','db_port'=>3306,'db_name'=>'oro_live_v2','db_user'=>'oro_live_svc',
    'private_datadir'=>'/var/lib/mysql','private_root'=>OfficialCoreRuntimeConfiguration::PRIVATE_ROOT];
$json=static fn(array $v):string=>json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$r=['version'=>'FICTIONAL_TEST_ONLY','approved_by'=>'FICTIONAL TEST NOT A REAL APPROVER','approval_reference'=>'fictional-test-only',
    'release_scope'=>'core-services-kyc-disabled','application_id'=>'com.oroconnect.mobile','api_origin'=>'https://oroconnect.tech',
    'issued_at'=>100,'expires_at'=>200,'source_manifest_sha256'=>$source,'acceptance_sha256'=>$acceptance,
    'database_binding_sha256'=>hash('sha256',$json($binding)),'signer_sha256'=>OfficialCoreRuntimeConfiguration::SIGNER,
    'email_delivery_authorized'=>true,'accepted'=>array_fill_keys(['backup_restore','migration_rehearsal','core_workflows','security_review','rollback_prepared'],true)];
foreach(['public_registration_authorized','real_id_processing_authorized','biometric_processing_authorized','automatic_account_activation_authorized']as $key)$r[$key]=false;
$envBefore=getenv('OROCONNECT_RELEASE_EXECUTION_ENABLED');
$plan=OfficialCoreRuntimeConfiguration::render($environment,$mailRaw,$json($r),$source,$acceptance,150);
$c=json_decode($plan['private_files']['runtime.json'],true,24,JSON_THROW_ON_ERROR);
$check($c['db_password']===$password&&$c['db_name']==='oro_live_v2'&&$c['db_user']==='oro_live_svc');
$check($c['uploads_root']==='/var/lib/oroconnect/uploads');
$check($c['staff_capabilities']===[]&&!isset($c['document_cashier'],$c['document_service_policy']));
$check($c['preserved_admin_statuses']===[1=>'unverified']);
$check($plan['configuration_installed']===false&&$plan['filesystem_admission_validated']===false);
$check(getenv('OROCONNECT_RELEASE_EXECUTION_ENABLED')===$envBefore);
$check(!str_contains($json($plan['server_environment']),$password));
$check($plan['server_environment']['OROCONNECT_UNIFIED_CONFIG_SHA256']===hash('sha256',$plan['private_files']['runtime.json']));
$check(hash('sha256',$plan['private_files']['approval.json'])===$c['official_release']['sha256']);
$privateMail=json_decode($plan['private_files']['notifications.json'],true,8,JSON_THROW_ON_ERROR);
$check(count($privateMail)===6&&$privateMail['OROCONNECT_SMTP_PASSWORD']===$mail['OROCONNECT_SMTP_PASSWORD']&&!isset($privateMail['OROCONNECT_SMS_API_KEY']));
$check($c['notifications']['sms_enabled']===false);
$check(HostedOroBotComposition::factory($plan['private_files']['orobot-factory.json'],$c['official_release']['sha256'])instanceof Closure);
$check(hash_file('sha256',__DIR__.'/../../local-ai/release_orobot.py')===OfficialCoreRuntimeConfiguration::GUARD);
$check($c['private_root']==='/etc/oroconnect/release-20261209-r2');
$check($plan['server_environment']['OROCONNECT_UNIFIED_CONFIG']===$c['private_root'].'/runtime.json');
$future='/etc/oroconnect/release-20261210-r3';
$deny(fn()=>OfficialCoreRuntimeConfiguration::render($environment,$mailRaw,$json($r),$source,$acceptance,150,$future));
$futureBinding=$binding;$futureBinding['private_root']=$future;$futureReceipt=$r;
$futureReceipt['database_binding_sha256']=hash('sha256',$json($futureBinding));
$futurePlan=OfficialCoreRuntimeConfiguration::render($environment,$mailRaw,$json($futureReceipt),$source,$acceptance,150,$future);
$check($futurePlan['server_environment']['OROCONNECT_UNIFIED_CONFIG']===$future.'/runtime.json');
$futureConfig=json_decode($futurePlan['private_files']['runtime.json'],true,24,JSON_THROW_ON_ERROR);
$check($futureConfig['private_root']===$future&&$futureConfig['official_release']['path']===$future.'/approval.json');
$futureFactory=json_decode($futurePlan['private_files']['orobot-factory.json'],true,8,JSON_THROW_ON_ERROR);
$check($futureFactory['lock_directory']===HostedOroBotComposition::LOCK&&$futureFactory['guard_sha256']===OfficialCoreRuntimeConfiguration::GUARD);
foreach(['/var/lib/oroconnect/release-20261208-r1','/etc/oroconnect/../unsafe','/etc/oroconnect/release-20261209-r2/','/tmp/runtime','/etc/oroconnect/release-20261209-r0']as $unsafe)
    $deny(fn()=>OfficialCoreRuntimeConfiguration::render($environment,$mailRaw,$json($r),$source,$acceptance,150,$unsafe));
foreach(['oro_live_v2'=>'oroconnect_db','127.0.0.1'=>'localhost','3306'=>'33939','oro_live_svc'=>'root']as $old=>$new)
    $deny(fn()=>OfficialCoreRuntimeConfiguration::database(str_replace($old,$new,$environment)));
$deny(fn()=>OfficialCoreRuntimeConfiguration::database($environment."OROCONNECT_DB_NAME=oro_live_v2\n"));
$deny(fn()=>OfficialCoreRuntimeConfiguration::database($environment."OROCONNECT_TEST_DB_NAME=retired_lab\n"));
$deny(fn()=>OfficialCoreRuntimeConfiguration::database(str_replace($password,'too-short',$environment)));
$deny(fn()=>OfficialCoreRuntimeConfiguration::render($environment,$mailRaw,$json($r),str_repeat('c',64),$acceptance,150));
$deny(fn()=>OfficialCoreRuntimeConfiguration::render($environment,$mailRaw,$json($r),$source,str_repeat('c',64),150));
$deny(fn()=>OfficialCoreRuntimeConfiguration::render($environment,$mailRaw,$json($r),$source,$acceptance,200));
foreach($r['accepted']as $gate=>$value){$bad=$r;$bad['accepted'][$gate]=false;$deny(fn()=>OfficialCoreRuntimeConfiguration::render($environment,$mailRaw,$json($bad),$source,$acceptance,150));}
foreach(['public_registration_authorized','real_id_processing_authorized','biometric_processing_authorized','automatic_account_activation_authorized']as $key){
    $check($c[$key]===false);$bad=$r;$bad[$key]=true;$deny(fn()=>OfficialCoreRuntimeConfiguration::render($environment,$mailRaw,$json($bad),$source,$acceptance,150));
}
foreach(['signer_sha256'=>str_repeat('c',64),'database_binding_sha256'=>str_repeat('c',64),'email_delivery_authorized'=>false]as $key=>$value){
    $bad=$r;$bad[$key]=$value;$deny(fn()=>OfficialCoreRuntimeConfiguration::render($environment,$mailRaw,$json($bad),$source,$acceptance,150));
}
echo json_encode(['status'=>'PASS','checks'=>$checks,'fixture'=>'FICTIONAL_MEMORY_ONLY','actual_credentials_read'=>false,
    'real_approvals_created'=>false,'configuration_installed'=>false,'environment_changed'=>false,'database_connections'=>0,'model_calls'=>0,'email_sent'=>0]),PHP_EOL;

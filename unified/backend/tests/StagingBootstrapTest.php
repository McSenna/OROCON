<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Forbidden.');}
require_once __DIR__.'/../staging/StagingBootstrap.php';
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;};
$valid=[
 'profile'=>'staging-v1','environment'=>'staging','db_host'=>'127.0.0.1','db_port'=>'3317',
 'db_name'=>'oroconnect_acceptance_local','db_user'=>'oroconnect_acceptance_app',
 'db_secret_file'=>'C:/xampp/oroconnect-staging/config/staging-db-secret.dpapi',
 'expected_datadir'=>'C:/xampp/oroconnect-staging/mariadb/data',
 'api_origin'=>'https://oroconnect-staging.test:8443','admin_origin'=>'https://oroconnect-staging.test:8444',
 'session_name'=>'oroconnect_staging_session','session_path'=>'C:/xampp/oroconnect-staging/private/sessions',
 'upload_root'=>'C:/xampp/oroconnect-staging/private/uploads','log_root'=>'C:/xampp/oroconnect-staging/private/logs',
 'mail_capture_root'=>'C:/xampp/oroconnect-staging/private/mail-capture','sms_capture_root'=>'C:/xampp/oroconnect-staging/private/sms-capture',
 'synthetic_sms_recipients'=>['STAGING-SMS-RESIDENT-1'],'notification_mode'=>'private-file-capture-v1',
 'capture_manifest'=>['run_id'=>str_repeat('a',64),'recipients'=>['resident@synthetic.invalid'],
   'not_before'=>1000,'expires_at'=>1600,'retention_seconds'=>120,'max_messages'=>2]
];
$check(StagingBootstrap::validateConfig($valid)['db_name']==='oroconnect_acceptance_local','accepts complete pinned staging config');
$bad=$valid;unset($bad['capture_manifest']);
try{StagingBootstrap::validateConfig($bad);$check(false,'rejects absent capture manifest');}catch(InvalidArgumentException){$check(true,'rejects absent capture manifest');}
foreach([null,[],array_replace($valid['capture_manifest'],['recipients'=>['person@gmail.com']]),
    array_replace($valid['capture_manifest'],['retention_seconds'=>301]),array_replace($valid['capture_manifest'],['verified'=>true])] as $manifest){
    $bad=array_replace($valid,['capture_manifest'=>$manifest]);
    try{StagingBootstrap::validateConfig($bad);$check(false,'rejects invalid or self-approved capture manifest');}catch(InvalidArgumentException){$check(true,'rejects invalid or self-approved capture manifest');}
}
foreach([['key'=>'STAGING-SMS-RESIDENT-1'],['STAGING-SMS-RESIDENT-1','STAGING-SMS-RESIDENT-1'],
    array_map(static fn($n)=>'STAGING-SMS-'.$n,range(1,33))] as $smsRecipients){
    $bad=array_replace($valid,['synthetic_sms_recipients'=>$smsRecipients]);
    try{StagingBootstrap::validateConfig($bad);$check(false,'rejects ambiguous or overlong SMS membership');}catch(InvalidArgumentException){$check(true,'rejects ambiguous or overlong SMS membership');}
}
foreach(['profile','environment','db_host','db_port','db_name','db_user','db_secret_file','expected_datadir','api_origin','admin_origin','session_name','session_path','upload_root','log_root','mail_capture_root','sms_capture_root','synthetic_sms_recipients','notification_mode'] as $key){$bad=$valid;unset($bad[$key]);try{StagingBootstrap::validateConfig($bad);$check(false,'rejects missing '.$key);}catch(InvalidArgumentException){$check(true,'rejects missing '.$key);}}
foreach([['db_port'=>'3306'],['db_port'=>'3307'],['db_name'=>'oroconnect_db'],['db_name'=>'oroconnect_restore_test'],['db_name'=>'oroconnect_func_test'],['db_host'=>'localhost'],['environment'=>'production'],['api_origin'=>'http://oroconnect-staging.test:8443'],['admin_origin'=>'https://wrong.test:8444']] as $override){$bad=array_replace($valid,$override);try{StagingBootstrap::validateConfig($bad);$check(false,'rejects unsafe override '.json_encode($override));}catch(InvalidArgumentException){$check(true,'rejects unsafe override '.json_encode($override));}}
$bad=$valid;$bad['smtp_password']='unexpected';try{StagingBootstrap::validateConfig($bad);$check(false,'rejects provider configuration');}catch(InvalidArgumentException){$check(true,'rejects provider configuration');}
$bad=$valid;$bad['db_pass']='plaintext-is-not-allowed';try{StagingBootstrap::validateConfig($bad);$check(false,'rejects plaintext credential field');}catch(InvalidArgumentException){$check(true,'rejects plaintext credential field');}
$bad=$valid;$bad['db_secret_file']='C:/xampp/oroconnect/config/db.secret';try{StagingBootstrap::validateConfig($bad);$check(false,'rejects secret path outside staging config');}catch(InvalidArgumentException){$check(true,'rejects secret path outside staging config');}
$goodIdentity=['database'=>'oroconnect_acceptance_local','port'=>3317,'datadir'=>'C:/xampp/oroconnect-staging/mariadb/data','account'=>'oroconnect_acceptance_app@localhost'];
$check(StagingBootstrap::assertDatabaseIdentity($goodIdentity,$valid),'accepts exact database identity');
foreach([['database'=>'oroconnect_db','port'=>3317,'datadir'=>'C:/xampp/oroconnect-staging/mariadb/data','account'=>'oroconnect_acceptance_app@localhost'],['database'=>'oroconnect_acceptance_local','port'=>3306,'datadir'=>'C:/xampp/oroconnect-staging/mariadb/data','account'=>'oroconnect_acceptance_app@localhost'],['database'=>'oroconnect_acceptance_local','port'=>3317,'datadir'=>'C:/other/data','account'=>'oroconnect_acceptance_app@localhost'],['database'=>'oroconnect_acceptance_local','port'=>3317,'datadir'=>'C:/xampp/oroconnect-staging/mariadb/data','account'=>'root@localhost']] as $identity){try{StagingBootstrap::assertDatabaseIdentity($identity,$valid);$check(false,'rejects mismatched live identity');}catch(RuntimeException){$check(true,'rejects mismatched live identity');}}
$check(StagingBootstrap::assertLeastPrivilegeGrants(['GRANT USAGE ON *.* TO `oroconnect_acceptance_app`@`localhost`','GRANT SELECT, INSERT, UPDATE, DELETE ON `oroconnect_acceptance_local`.* TO `oroconnect_acceptance_app`@`localhost`']),'accepts schema-only DML grants');
foreach([['GRANT ALL PRIVILEGES ON *.* TO `oroconnect_acceptance_app`@`localhost`'],['GRANT SELECT ON `oroconnect_db`.* TO `oroconnect_acceptance_app`@`localhost`'],['GRANT SELECT ON `oroconnect_acceptance_local`.* TO `x` WITH GRANT OPTION'],['GRANT USAGE ON *.* TO `oroconnect_acceptance_app`@`localhost`']] as $grants){try{StagingBootstrap::assertLeastPrivilegeGrants($grants);$check(false,'rejects broad, protected, or insufficient grants');}catch(RuntimeException){$check(true,'rejects broad, protected, or insufficient grants');}}
$check(StagingBootstrap::assertProcessEnvironment(['OROCONNECT_STAGING_PROFILE'=>'staging-v1','OROCONNECT_ENV'=>'staging'],$valid),'accepts staging process identity');
foreach([['OROCONNECT_STAGING_PROFILE'=>'staging-v1','OROCONNECT_ENV'=>'production'],['OROCONNECT_STAGING_PROFILE'=>'wrong','OROCONNECT_ENV'=>'staging'],['OROCONNECT_STAGING_PROFILE'=>'staging-v1','OROCONNECT_ENV'=>'staging','OROCONNECT_TEST_DB_NAME'=>'oroconnect_db']] as $environment){try{StagingBootstrap::assertProcessEnvironment($environment,$valid);$check(false,'rejects inherited environment conflict');}catch(RuntimeException){$check(true,'rejects inherited environment conflict');}}
try{StagingBootstrap::assertProcessEnvironment(['OROCONNECT_STAGING_PROFILE'=>'staging-v1','OROCONNECT_TEST_DB_PASS'=>'synthetic-inherited-secret'],$valid);$check(false,'rejects inherited database password');}catch(RuntimeException){$check(true,'rejects inherited database password');}
foreach([['OROCONNECT_STAGING_PROFILE'=>'staging-v1','OROCONNECT_API_ORIGIN'=>'https://evil.test'],['OROCONNECT_STAGING_PROFILE'=>'staging-v1','OROCONNECT_SMTP_PASSWORD'=>'real-looking-secret'],['OROCONNECT_STAGING_PROFILE'=>'staging-v1','OROCONNECT_TRUSTED_PROXIES'=>'127.0.0.1']] as $environment){try{StagingBootstrap::assertProcessEnvironment($environment,$valid);$check(false,'rejects provider/origin/proxy override');}catch(RuntimeException){$check(true,'rejects provider/origin/proxy override');}}
foreach([['OROCONNECT_STAGING_PROFILE'=>'staging-v1','OROCONNECT_E2E_MODE'=>'1'],['OROCONNECT_STAGING_PROFILE'=>'staging-v1','OROCONNECT_LOCAL_APACHE_PROFILE'=>'registration-v1'],['OROCONNECT_STAGING_PROFILE'=>'staging-v1','OROCONNECT_NOTIFICATION_ALLOW_DELIVERY'=>'1']] as $environment){try{StagingBootstrap::assertProcessEnvironment($environment,$valid);$check(false,'rejects Phase 7/test or provider-delivery profile');}catch(RuntimeException){$check(true,'rejects Phase 7/test or provider-delivery profile');}}
$goodRequest=['HTTPS'=>'on','HTTP_HOST'=>'oroconnect-staging.test:8443','HTTP_ORIGIN'=>'https://oroconnect-staging.test:8444'];
$check(StagingBootstrap::assertRequestContext($goodRequest),'accepts exact HTTPS API request context');
foreach([['HTTPS'=>'off','HTTP_HOST'=>'oroconnect-staging.test:8443'],['HTTPS'=>'on','HTTP_HOST'=>'wrong.test:8443'],['HTTPS'=>'on','HTTP_HOST'=>'oroconnect-staging.test:8443','HTTP_X_FORWARDED_FOR'=>'127.0.0.1'],['HTTPS'=>'on','HTTP_HOST'=>'oroconnect-staging.test:8443','HTTP_ORIGIN'=>'https://evil.test']] as $request){try{StagingBootstrap::assertRequestContext($request);$check(false,'rejects insecure or hostile request context');}catch(RuntimeException){$check(true,'rejects insecure or hostile request context');}}
echo 'PASS: '.$checks.' database-free staging bootstrap checks'.PHP_EOL;

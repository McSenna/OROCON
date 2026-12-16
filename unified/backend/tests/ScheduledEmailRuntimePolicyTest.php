<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../services/scheduled/ScheduledEmailRuntime.php';
$checks=0;
function rc(bool $value):void {global $checks;if(!$value)throw new RuntimeException('RUNTIME_POLICY_CHECK_FAILED');++$checks;}
function refuse(Closure $work):void {try{$work();}catch(Throwable){rc(true);return;}throw new RuntimeException('RUNTIME_POLICY_EXPECTED_REFUSAL');}
$now=1000;$pin=str_repeat('a',64);$mail=str_repeat('b',64);
$c=['release_scope'=>CoreReleasePolicy::SCOPE,'_official_release'=>['release_scope'=>CoreReleasePolicy::SCOPE,
    'email_delivery_authorized'=>true,'expires_at'=>2000],'official_release'=>['sha256'=>$pin],
    'notifications'=>['email_enabled'=>true,'configuration'=>['sha256'=>$mail]]];
$p=['version'=>'scheduled-email.v1','enabled'=>true,'release_approval_sha256'=>$pin,'issued_at'=>900,'expires_at'=>1500,
    'approval_reference'=>'SYNTHETIC_LOCAL_TECHNICAL_TEST','notification_configuration_sha256'=>$mail,
    'schema_sha256'=>hash_file('sha256',__DIR__.'/../migrations/20261209_scheduled_email_dispatches.REVIEW.sql'),
    'source_sha256'=>[],'worker_unit_sha256'=>str_repeat('c',64),'worker_timer_sha256'=>str_repeat('d',64)];
foreach(ScheduledEmailRuntime::SOURCES as $name)$p['source_sha256'][$name]=hash_file('sha256',__DIR__.'/../'.$name);
ScheduledEmailRuntime::validatePolicy($c,$p,$now);rc(true);
$basic=$c;$basic['release_scope']=BasicRegistrationProductionPolicy::SCOPE;
$basic['_official_release']['release_scope']=BasicRegistrationProductionPolicy::SCOPE;
ScheduledEmailRuntime::validatePolicy($basic,$p,$now);rc(true);
foreach(['scope-mismatch','missing-email-grant','email-disabled','changed-source-pin','expired-policy']as $fault){
    $bad=$basic;$policy=$p;
    if($fault==='scope-mismatch')$bad['_official_release']['release_scope']=CoreReleasePolicy::SCOPE;
    if($fault==='missing-email-grant')$bad['_official_release']['email_delivery_authorized']=false;
    if($fault==='email-disabled')$bad['notifications']['email_enabled']=false;
    if($fault==='changed-source-pin')$policy['source_sha256'][ScheduledEmailRuntime::SOURCES[0]]=str_repeat('e',64);
    if($fault==='expired-policy')$policy['expires_at']=$now;
    refuse(fn()=>ScheduledEmailRuntime::validatePolicy($bad,$policy,$now));
}
foreach (['enabled'=>false,'version'=>'legacy','release_approval_sha256'=>str_repeat('e',64),'issued_at'=>1001,
    'expires_at'=>1000,'approval_reference'=>'','notification_configuration_sha256'=>str_repeat('e',64),
    'schema_sha256'=>str_repeat('e',64),'source_sha256'=>[],'worker_unit_sha256'=>'','worker_timer_sha256'=>''] as $key=>$value) {
    $bad=$p;$bad[$key]=$value;refuse(fn()=>ScheduledEmailRuntime::validatePolicy($c,$bad,$now));
}
$bad=$p;$bad['expires_at']=2001;refuse(fn()=>ScheduledEmailRuntime::validatePolicy($c,$bad,$now));
$bad=$p;$bad['source_sha256'][ScheduledEmailRuntime::SOURCES[0]]=str_repeat('e',64);refuse(fn()=>ScheduledEmailRuntime::validatePolicy($c,$bad,$now));
$bad=$p;$bad['source_sha256']['unreviewed.php']=$pin;refuse(fn()=>ScheduledEmailRuntime::validatePolicy($c,$bad,$now));
foreach (['email_enabled','email_delivery_authorized'] as $field) {
    $bad=$c;if($field==='email_enabled')$bad['notifications'][$field]=false;else$bad['_official_release'][$field]=false;
    refuse(fn()=>ScheduledEmailRuntime::validatePolicy($bad,$p,$now));
}
$group='0::/system.slice/oroconnect-scheduled-email.service';$limits=['memory.max'=>'134217728','memory.swap.max'=>'0','pids.max'=>'32','cpu.max'=>'10000 100000'];
ScheduledEmailRuntime::validateNativeProfile($group,$limits,2147483648);rc(true);
foreach (['memory.max'=>'max','memory.swap.max'=>'1','pids.max'=>'64','cpu.max'=>'max 100000'] as $key=>$value) {
    $bad=$limits;$bad[$key]=$value;refuse(fn()=>ScheduledEmailRuntime::validateNativeProfile($group,$bad,2147483648));
}
foreach (['20000 100000','10000 0','0 100000'] as $cpu) {
    $bad=$limits;$bad['cpu.max']=$cpu;refuse(fn()=>ScheduledEmailRuntime::validateNativeProfile($group,$bad,2147483648));
}
refuse(fn()=>ScheduledEmailRuntime::validateNativeProfile('0::/system.slice/apache2.service',$limits,2147483648));
refuse(fn()=>ScheduledEmailRuntime::validateNativeProfile($group,$limits,2147483647));
$account=['role'=>'admin','verification_status'=>'verified','email'=>'fictional-staff@example.org'];
rc(ScheduledEmailRuntime::accountEligible($c,$account,2));
foreach(['unverified','pending','rejected','suspended'] as $status)rc(!ScheduledEmailRuntime::accountEligible($c,array_replace($account,['verification_status'=>$status]),2));
rc(!ScheduledEmailRuntime::accountEligible($c,array_replace($account,['role'=>'resident']),2));
rc(!ScheduledEmailRuntime::accountEligible($c,array_replace($account,['email'=>'fictional@demo.invalid']),2));
rc(!ScheduledEmailRuntime::accountEligible($c,array_replace($account,['email'=>'fictional@example.invalid']),2));
rc(!ScheduledEmailRuntime::accountEligible($c,array_replace($account,['verification_status'=>'unverified']),1));
$preserved=$c;$preserved['preserved_admin_statuses']=[1=>'unverified'];
rc(ScheduledEmailRuntime::accountEligible($preserved,array_replace($account,['verification_status'=>'unverified']),1));
rc(!ScheduledEmailRuntime::accountEligible($preserved,array_replace($account,['verification_status'=>'unverified']),2));
echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'PURE_FICTIONAL_RUNTIME_POLICY_AND_NATIVE_PROFILE',
    'private_configuration_read'=>false,'systemd_commands'=>0,'database_connections'=>0,'worker_started'=>false,'real_provider_calls'=>0]),PHP_EOL;

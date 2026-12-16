<?php
declare(strict_types=1);
require_once __DIR__.'/../services/local/HostedOroBotAdmission.php';
$checks=0;$check=static function(bool $v)use(&$checks):void{++$checks;if(!$v)throw new RuntimeException('HOSTED_ADMISSION_TEST_FAILED');};
$deny=static function(Closure $f)use($check):void{try{$f();}catch(RuntimeException){$check(true);return;}$check(false);};
$guard=str_repeat('a',64);$installation=str_repeat('b',64);$server=str_repeat('c',64);
$a=new HostedOroBotAdmission($guard,$installation,$server);
$u=['Id'=>HostedOroBotAdmission::UNIT,'ActiveState'=>'active','MainPID'=>'1234','InvocationID'=>str_repeat('d',32),
    'ControlGroup'=>HostedOroBotAdmission::GROUP,'DynamicUser'=>'yes','NoNewPrivileges'=>'yes','ProtectSystem'=>'strict','ProtectHome'=>'yes',
    'PrivateDevices'=>'yes','MemoryMax'=>'2147483648','MemorySwapMax'=>'0','SystemCallFilter'=>'~connect mount umount2',
    'IPAddressDeny'=>'0.0.0.0/0 ::/0'];
$r=['schema'=>'oroconnect.hosted-orobot-admission.v1','unit'=>HostedOroBotAdmission::UNIT,'invocation_id'=>$u['InvocationID'],
    'guard_pid'=>1234,'server_pid'=>1235,'guard_sha256'=>$guard,'installed_manifest_sha256'=>$installation,'server_sha256'=>$server,
    'model_sha256'=>LocalLlamaQwenProvider::MODEL_SHA256,'native_guard_sha256'=>'d50b16678b14463186ed153f18e965230b665d7c7ea295a96c348b25228b452a',
    'outbound_connect_denied'=>true,'server_arguments'=>HostedOroBotAdmission::arguments()];
$n=['guard_group'=>HostedOroBotAdmission::GROUP,'server_group'=>HostedOroBotAdmission::GROUP,'uid'=>65000,'guard_uid'=>65000,'server_uid'=>65000,
    'guard_affinity'=>'0','server_affinity'=>'0','guard_seccomp'=>'2','guard_arguments'=>['/usr/bin/python3','-I','-S','-B',HostedOroBotAdmission::CODE],
    'server_arguments'=>HostedOroBotAdmission::arguments(),'memory_max'=>2147483648,'memory_current'=>650000000,'swap_max'=>0,'swap_current'=>0,
    'quota'=>100000,'period'=>100000,'events'=>['max'=>0,'oom'=>0,'oom_kill'=>0],'listener'=>'0100007F:2CAA'];
$check($a->validate($u,$r,$n)===LocalLlamaQwenProvider::requiredAdmission());
foreach(['Id'=>'apache2.service','ActiveState'=>'inactive','MainPID'=>'9999','InvocationID'=>str_repeat('e',32),'ControlGroup'=>'/system.slice/other.service',
    'DynamicUser'=>'no','NoNewPrivileges'=>'no','ProtectSystem'=>'no','ProtectHome'=>'no','PrivateDevices'=>'no','MemoryMax'=>'max','MemorySwapMax'=>'max',
    'SystemCallFilter'=>'','IPAddressDeny'=>'']as $k=>$v)$deny(fn()=>$a->validate(array_replace($u,[$k=>$v]),$r,$n));
foreach(['schema'=>'other','unit'=>'other.service','guard_pid'=>9999,'server_pid'=>0,'guard_sha256'=>str_repeat('0',64),
    'installed_manifest_sha256'=>str_repeat('0',64),'server_sha256'=>str_repeat('0',64),'model_sha256'=>str_repeat('0',64),
    'native_guard_sha256'=>str_repeat('0',64),'outbound_connect_denied'=>false,'server_arguments'=>['UNTRUSTED_COMMAND']]as $k=>$v)
    $deny(fn()=>$a->validate($u,array_replace($r,[$k=>$v]),$n));
foreach(['guard_group'=>'/other','server_group'=>'/other','uid'=>0,'guard_uid'=>0,'server_uid'=>0,'guard_affinity'=>'0-1','server_affinity'=>'0-1',
    'guard_seccomp'=>'0','guard_arguments'=>['/usr/bin/python3',HostedOroBotAdmission::CODE],'server_arguments'=>['UNTRUSTED_COMMAND'],
    'memory_max'=>4294967296,'memory_current'=>2147483649,'swap_max'=>1,'swap_current'=>1,'quota'=>200000,'period'=>0,'listener'=>'00000000:2CAA']as $k=>$v)
    $deny(fn()=>$a->validate($u,$r,array_replace($n,[$k=>$v])));
foreach(['max','oom','oom_kill']as $event){$bad=$n;$bad['events'][$event]=1;$deny(fn()=>$a->validate($u,$r,$bad));}
$deny(fn()=>new HostedOroBotAdmission('UNPINNED',$installation,$server));
echo json_encode(['status'=>'PASS','checks'=>$checks,'native_observations_doubled'=>true,'services_started'=>false,'model_generations'=>0,
    'native_runtime_verified'=>false,'real_release_authorized'=>false],JSON_THROW_ON_ERROR),PHP_EOL;

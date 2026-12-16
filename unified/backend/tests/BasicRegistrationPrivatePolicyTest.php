<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||extension_loaded('pdo_mysql'))exit(78);
ob_start();require __DIR__.'/BasicRegistrationProductionPolicyTest.php';ob_end_clean();$contractChecks=$n;
require_once __DIR__.'/../services/BasicRegistrationPrivatePolicy.php';
$private=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-basic-private-policy-test-'.bin2hex(random_bytes(8));if(!mkdir($private,0700))throw new RuntimeException();$private=realpath($private);mkdir($private.DIRECTORY_SEPARATOR.'data',0700);$files=[];
function saveBasicPrivate(string $path,string $raw):void{global $files;if(!in_array($path,$files,true))$files[]=$path;if(file_put_contents($path,$raw)!==strlen($raw))throw new RuntimeException();chmod($path,0600);}
function basicPrivateFixture(array $c,array $r,array $a):array{global $private;
 $c['private_root']=$private;$c['private_datadir']=realpath($private.DIRECTORY_SEPARATOR.'data');
 $binding=[];foreach(['db_host','db_port','db_name','db_user','private_datadir','private_root']as $key)$binding[$key]=$c[$key];$r['database_binding_sha256']=hash('sha256',RegistrationIntakePersistenceData::json($binding));
 $source=dirname(__DIR__,2);$lines='';foreach(['backend/services/BasicRegistrationProductionPolicy.php','backend/services/BasicRegistrationPrivatePolicy.php']as $name)$lines.=hash_file('sha256',$source.'/'.$name).'  '.$name."\n";
 $path=$private.DIRECTORY_SEPARATOR.'SOURCE-SHA256SUMS.txt';saveBasicPrivate($path,$lines);$c['source_manifest']=['path'=>$path,'sha256'=>hash('sha256',$lines)];$r['source_manifest_sha256']=$c['source_manifest']['sha256'];
 foreach($a as $key=>$value){$raw=json_encode($value,JSON_THROW_ON_ERROR);$path=$private.DIRECTORY_SEPARATOR.$key.'.json';saveBasicPrivate($path,$raw);$c['basic_registration_artifacts'][$key]=['path'=>$path,'sha256'=>hash('sha256',$raw)];}
 bindBasicArtifacts($r,$a);$raw=json_encode($r,JSON_THROW_ON_ERROR);$path=$private.DIRECTORY_SEPARATOR.'RELEASE.json';saveBasicPrivate($path,$raw);$c['official_release']=['path'=>$path,'sha256'=>hash('sha256',$raw)];
 $raw=json_encode($c,JSON_THROW_ON_ERROR);$path=$private.DIRECTORY_SEPARATOR.'CONFIGURATION.json';saveBasicPrivate($path,$raw);return [$path,hash('sha256',$raw),$c,$r];
}
$baseC=$c;$baseR=$r;$baseA=$a;$flags=['OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED','OROCONNECT_UNIFIED_CONFIG','OROCONNECT_UNIFIED_CONFIG_SHA256','OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256'];$before=[];foreach($flags as $flag)$before[$flag]=getenv($flag);
try{
 [$path,$pin,$c,$r]=basicPrivateFixture($baseC,$baseR,$baseA);$loaded=BasicRegistrationPrivatePolicy::inspect($path,$pin,$now);
 verifiedBasicPolicy($loaded->capabilities()->enabled('manual_review'),'private inspected capabilities retained');verifiedBasicPolicy(count($loaded->artifacts())===5,'exact independent artifact set loaded');verifiedBasicPolicy(json_encode($loaded)==='{}','private configuration is not implicitly JSON serializable');
 putenv('OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED');$_SERVER['HTTP_X_OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED']='1';$_SESSION=['basic_registration_execution_enabled'=>true];
 refusedBasicPolicy(fn()=>BasicRegistrationPrivatePolicy::fromServer(),'request or session cannot enable factory');
 putenv('OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED=1');putenv('OROCONNECT_UNIFIED_CONFIG='.$path);putenv('OROCONNECT_UNIFIED_CONFIG_SHA256='.$pin);putenv('OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256='.$c['official_release']['sha256']);
 verifiedBasicPolicy(BasicRegistrationPrivatePolicy::fromServer()->capabilities()->enabled('registration'),'explicit private server pins inspect inert fixture only');
 require_once __DIR__.'/../config/UnifiedDevelopment.php';
 $normalized=UnifiedDevelopment::configuration();
 verifiedBasicPolicy(BasicRegistrationProductionPolicy::active($normalized)&&$normalized['environment']==='genuine-development'&&$normalized['production_enabled']===false,'shared configuration selects independently pinned basic scope');
 BasicRegistrationPrivatePolicy::verifyNormalized($normalized);
 require_once __DIR__.'/../integration/Authorization.php';$nativeStopped=false;
 try{Module01AAuthorization::forRuntime();}catch(RuntimeException $e){$nativeStopped=$e->getMessage()==='BASIC_NATIVE_SERVER_ADMISSION_REQUIRED';}
 verifiedBasicPolicy($nativeStopped,'basic scope never falls back to fictional/enhanced authorization under CLI');
 $altered=$normalized;$altered['db_name']='unauthorized_database';refusedBasicPolicy(fn()=>BasicRegistrationPrivatePolicy::verifyNormalized($altered),'normalized database binding cannot change');
 $altered=$normalized;$altered['_official_release']['public_registration_authorized']=false;refusedBasicPolicy(fn()=>BasicRegistrationPrivatePolicy::verifyNormalized($altered),'normalized approval cannot change');
 putenv('OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256='.str_repeat('0',64));refusedBasicPolicy(fn()=>BasicRegistrationPrivatePolicy::fromServer(),'changed approval environment pin denied');
 refusedBasicPolicy(fn()=>BasicRegistrationPrivatePolicy::inspect($path,str_repeat('0',64),$now),'changed configuration pin denied');
 $file=$c['basic_registration_artifacts']['notices']['path'];saveBasicPrivate($file,'{}');refusedBasicPolicy(fn()=>BasicRegistrationPrivatePolicy::inspect($path,$pin,$now),'changed artifact bytes denied');
 [$path,$pin,$c,$r]=basicPrivateFixture($baseC,$baseR,$baseA);
 $link=$private.DIRECTORY_SEPARATOR.'NOTICE-HARDLINK.json';$files[]=$link;verifiedBasicPolicy(link($c['basic_registration_artifacts']['notices']['path'],$link),'native inert file hardlink fixture created');clearstatcache();refusedBasicPolicy(fn()=>BasicRegistrationPrivatePolicy::inspect($path,$pin,$now),'hardlinked private artifact denied');unlink($link);clearstatcache();
 $expired=$baseR;$expired['expires_at']=$now;[$path,$pin]=basicPrivateFixture($baseC,$expired,$baseA);refusedBasicPolicy(fn()=>BasicRegistrationPrivatePolicy::inspect($path,$pin,$now),'expired release denied');
 [$path,$pin,$c,$r]=basicPrivateFixture($baseC,$baseR,$baseA);$source=$c['source_manifest']['path'];$raw=file_get_contents($source);$raw[0]=$raw[0]==='0'?'1':'0';saveBasicPrivate($source,$raw);
 refusedBasicPolicy(fn()=>BasicRegistrationPrivatePolicy::inspect($path,$pin,$now),'changed source manifest denied');
 // Even re-pinning a forged manifest cannot satisfy actual source hashes.
 $c['source_manifest']['sha256']=hash('sha256',$raw);$r['source_manifest_sha256']=$c['source_manifest']['sha256'];$releaseRaw=json_encode($r,JSON_THROW_ON_ERROR);saveBasicPrivate($c['official_release']['path'],$releaseRaw);$c['official_release']['sha256']=hash('sha256',$releaseRaw);$configRaw=json_encode($c,JSON_THROW_ON_ERROR);saveBasicPrivate($path,$configRaw);
 refusedBasicPolicy(fn()=>BasicRegistrationPrivatePolicy::inspect($path,hash('sha256',$configRaw),$now),'re-pinned wrong source hash denied');
 [$path,$pin,$c,$r]=basicPrivateFixture($baseC,$baseR,$baseA);$raw="0000000000000000000000000000000000000000000000000000000000000000  ../outside.php\n";saveBasicPrivate($c['source_manifest']['path'],$raw);$c['source_manifest']['sha256']=hash('sha256',$raw);$r['source_manifest_sha256']=$c['source_manifest']['sha256'];$releaseRaw=json_encode($r,JSON_THROW_ON_ERROR);saveBasicPrivate($c['official_release']['path'],$releaseRaw);$c['official_release']['sha256']=hash('sha256',$releaseRaw);$configRaw=json_encode($c,JSON_THROW_ON_ERROR);saveBasicPrivate($path,$configRaw);
 refusedBasicPolicy(fn()=>BasicRegistrationPrivatePolicy::inspect($path,hash('sha256',$configRaw),$now),'source traversal denied');
 echo json_encode(['status'=>'BASIC_PRIVATE_POLICY_CUSTODY_PASS_INERT_ONLY','contract_checks_reused'=>$contractChecks,'additional_private_checks'=>$n-$contractChecks,'runtime_dispatcher_wired'=>false,'database_connections'=>0,'smtp_calls'=>0,'identity_processing_calls'=>0,'production_changed'=>false]),PHP_EOL;
}finally{
 foreach($before as $key=>$value)putenv($value===false?$key:$key.'='.$value);
 // Delete only explicitly created inert files in the verified private test root.
 $prefix=realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'oroconnect-basic-private-policy-test-';if(!str_starts_with($private,$prefix))throw new RuntimeException('PRIVATE_TEST_CLEANUP_REFUSED');
 foreach($files as $file)if(dirname($file)===$private&&is_file($file)&&!is_link($file))unlink($file);rmdir($private.DIRECTORY_SEPARATOR.'data');rmdir($private);
}

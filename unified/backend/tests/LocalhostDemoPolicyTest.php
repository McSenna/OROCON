<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||extension_loaded('pdo_mysql'))exit(78);
require_once __DIR__.'/../config/LocalhostDemo.php';
$root=sys_get_temp_dir().'/oroconnect-unified-local-demo-policy-'.bin2hex(random_bytes(5));mkdir($root,0700);
$file=$root.'/configuration.json';$oldPath=getenv('OROCONNECT_UNIFIED_CONFIG');$oldPin=getenv('OROCONNECT_UNIFIED_CONFIG_SHA256');$checks=0;
$c=['localhost_demo'=>true,'environment'=>'isolated-development','production_enabled'=>false,'provider_dispatch_enabled'=>false,'mail_transport'=>'fake','db_host'=>'127.0.0.1','db_port'=>3306,'db_name'=>'oroconnect_local_demo','db_user'=>'oc_local_demo','db_password'=>str_repeat('x',48),'private_root'=>$root,'private_datadir'=>$root,'review_key'=>str_repeat('a',64)];
$verify=function(array $value,bool $expected)use($file,&$checks):void{file_put_contents($file,json_encode($value,JSON_THROW_ON_ERROR));putenv('OROCONNECT_UNIFIED_CONFIG='.$file);putenv('OROCONNECT_UNIFIED_CONFIG_SHA256='.hash_file('sha256',$file));$pass=true;try{LocalhostDemo::validate($value);}catch(Throwable){$pass=false;}if($pass!==$expected)throw new RuntimeException('LOCAL_DEMO_POLICY_REGRESSION');$checks++;};
try{
 $verify($c,true);
 $verify(['db_name'=>'oroconnect_db']+$c,true);
 foreach(['oroconnect_db2','oroconnect_db_backup','barangay','OROCONNECT_DB','oroconnect_db;']as $name)$verify(['db_name'=>$name]+$c,false);
 foreach(['production_enabled'=>true,'provider_dispatch_enabled'=>true,'environment'=>'official-release','db_name'=>'oro_live_v2','db_host'=>'oroconnect.tech','db_port'=>3307,'db_user'=>'root','mail_transport'=>'smtp','db_password'=>'','review_key'=>'bad','private_root'=>dirname(__DIR__)]as $key=>$value)$verify([$key=>$value]+$c,false);
 foreach(['_official_release','official_release','assistant_provider','synthetic_approval']as $key)$verify([$key=>[]]+$c,false);
 $verify($c,true);putenv('OROCONNECT_UNIFIED_CONFIG_SHA256='.str_repeat('b',64));$refused=false;try{LocalhostDemo::validate($c);}catch(Throwable){$refused=true;}if(!$refused)throw new RuntimeException('Changed private config admitted');$checks++;
 echo json_encode(['status'=>'PASS','checks'=>$checks,'database_connections'=>0,'production_changed'=>false]),PHP_EOL;
}finally{putenv('OROCONNECT_UNIFIED_CONFIG'.($oldPath===false?'':'='.$oldPath));putenv('OROCONNECT_UNIFIED_CONFIG_SHA256'.($oldPin===false?'':'='.$oldPin));unlink($file);rmdir($root);}

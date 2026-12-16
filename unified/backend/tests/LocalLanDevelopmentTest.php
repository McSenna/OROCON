<?php
declare(strict_types=1);
require_once __DIR__.'/../config/LocalLanDevelopment.php';
require_once __DIR__.'/../config/RegistrationHttpAdmission.php';
$checks=0;
function check(bool $ok):void {global $checks;++$checks;if(!$ok)throw new RuntimeException('LOCAL_LAN_BOUNDARY_FAILED');}
$now=1800000000;
$c=['environment'=>'isolated-development','production_enabled'=>false,'provider_dispatch_enabled'=>false,'mail_transport'=>'fake',
 'lan_development'=>['enabled'=>true,'fictional_only'=>true,'host'=>'172.20.10.2','prefix'=>28,'api_port'=>33939,'expires_at'=>$now+3600]];
$p=LocalLanDevelopment::profile($c,$now,'1');check($p!==null);
$server=['REMOTE_ADDR'=>'172.20.10.3','HTTP_HOST'=>'172.20.10.2:33939','SERVER_PORT'=>'33939'];
check(LocalLanDevelopment::admitted($p,$server));
foreach(['172.20.10.18','172.20.11.3','192.168.1.3','8.8.8.8','127.0.0.1','::1','2001:db8::1']as $remote)check(!LocalLanDevelopment::admitted($p,array_replace($server,['REMOTE_ADDR'=>$remote])));
foreach(['oroconnect.tech','172.20.10.2:80','172.20.10.3:33939','localhost:33939']as $host)check(!LocalLanDevelopment::admitted($p,array_replace($server,['HTTP_HOST'=>$host])));
check(!LocalLanDevelopment::admitted($p,array_replace($server,['SERVER_PORT'=>'80'])));
foreach(['genuine-development','official-release','production']as $mode)check(LocalLanDevelopment::profile(array_replace($c,['environment'=>$mode]),$now,'1')===null);
foreach(['0',false,'true']as $flag)check(LocalLanDevelopment::profile($c,$now,$flag)===null);
foreach([['production_enabled'=>true],['provider_dispatch_enabled'=>true],['mail_transport'=>'smtp']]as $change)check(LocalLanDevelopment::profile(array_replace($c,$change),$now,'1')===null);
foreach([['host'=>'oroconnect.tech'],['host'=>'8.8.8.8'],['host'=>'127.0.0.1'],['prefix'=>0],['prefix'=>16],['prefix'=>31],['fictional_only'=>false],['api_port'=>3306],['expires_at'=>$now],['expires_at'=>$now+86401]]as $change){$bad=$c;$bad['lan_development']=array_replace($p,$change);check(LocalLanDevelopment::profile($bad,$now,'1')===null);}
$loop=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:33939','SERVER_PORT'=>'33939'];
check(RegistrationHttpAdmission::admitted($c,$loop,'cli-server'));
check(!RegistrationHttpAdmission::admitted($c,$loop,'apache2handler'));
check(!RegistrationHttpAdmission::admitted($c,array_replace($loop,['HTTP_X_FORWARDED_FOR'=>'127.0.0.1']),'cli-server'));
echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'PURE_SYNTHETIC_LAN_ADMISSION','database_connections'=>0,'services_started'=>false]),PHP_EOL;

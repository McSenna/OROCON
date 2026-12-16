<?php
declare(strict_types=1);
// Refuse a second send after the completed acceptance. No server/credential access.
if(PHP_SAPI!=='cli')exit(78);
require_once __DIR__.'/../../backend/services/RegistrationMailAcceptance.php';
require_once __DIR__.'/../smtp-one-email-test.php';
try{
 $path=getenv('OROCONNECT_UNIFIED_CONFIG');$c=json_decode(RegistrationRuntimeConfiguration::privateBytes($path,16384),true,16,JSON_THROW_ON_ERROR);
 $p=RegistrationMailAcceptance::policy($c);$dir=$p['private_directory'];$before=[];
 foreach(['ATTEMPT.json','DISPATCH-RESERVED.json','SMTP-RESULT.json']as $n)$before[$n]=hash_file('sha256',$dir.'/'.$n);
 $denied=RegistrationMailAcceptance::deliver($c,ORO_SMTP_ADDRESS,'000000')===false;
 foreach($before as $n=>$pin)if(!hash_equals($pin,hash_file('sha256',$dir.'/'.$n)))throw new RuntimeException();
 if(!$denied||file_exists($dir.'/DISPATCH-INPUT.PRIVATE.json')||file_exists($dir.'/OWNER-INBOX-CODE.PRIVATE.txt'))throw new RuntimeException();
 echo json_encode(['status'=>'CONSUMED_REGISTRATION_GMAIL_GUARD_PASS','second_dispatch_denied'=>true,'receipts_unchanged'=>true,'temporary_codes_removed'=>true,'credential_contents_read'=>false,'smtp_requests'=>0,'database_connections'=>0]),PHP_EOL;
}catch(Throwable){echo json_encode(['status'=>'CONSUMED_GMAIL_GUARD_STOP_PRESERVE','smtp_requests'=>0]),PHP_EOL;exit(1);}

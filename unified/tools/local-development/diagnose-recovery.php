<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../../backend/config/UnifiedDevelopment.php';
require_once __DIR__.'/../../backend/services/PasswordRecoveryService.php';
$c=UnifiedDevelopment::configuration();if($c['environment']!=='isolated-development'||$c['db_port']!==33975||$c['provider_dispatch_enabled']!==false)exit(3);
$db=UnifiedDevelopment::database();$root=$c['private_root'];$account=json_decode(file_get_contents($root.'/registration-client-http-r4/FICTIONAL-ACCOUNT.PRIVATE.json'),true,16,JSON_THROW_ON_ERROR);
if(!str_ends_with($account['email'],'@fixture.invalid'))exit(4);
$q=$db->prepare('SELECT COUNT(*) FROM password_reset_otps WHERE email_key=?');$q->execute([hash('sha256',$account['email'])]);
$before=(int)$q->fetchColumn();$out=['status'=>'LOCAL_RECOVERY_DIAGNOSTIC','existing_fixture_challenges'=>$before,'credentials_printed'=>false,'real_email_sent'=>false,'production_changes'=>0];
try{
 if($before!==0)throw new RuntimeException('EXISTING_CHALLENGE_PRESERVE');
 $r=PasswordRecoveryService::request($db,$account['email'],'127.0.0.1',static function(string $to,?string $code)use($root):bool{
  // Capture only this fixed fictional development fixture,never SMTP.
  if(!str_ends_with($to,'@fixture.invalid')||$code===null)return false;
  $file=fopen($root.'/personal-access-verification/DIAGNOSTIC-OTP.PRIVATE.json','xb');if(!$file)return false;
  try{$raw=json_encode(['email'=>$to,'code'=>$code],JSON_THROW_ON_ERROR);return fwrite($file,$raw)===strlen($raw);}finally{fclose($file);}
 });$out['http_status']=$r['status'];
}catch(Throwable $e){
 $out['exception_class']=get_class($e);$out['sqlstate']=$e instanceof PDOException?(string)$e->getCode():null;$out['native_sql_code']=$e instanceof PDOException?($e->errorInfo[1]??null):null;
 $allowed=['Apply the credential-version migration before enabling password recovery.','Credential version schema unavailable.','Password recovery is busy.','EXISTING_CHALLENGE_PRESERVE'];
 $out['fixed_reason']=in_array($e->getMessage(),$allowed,true)?$e->getMessage():null;
 $out['function_stack']=array_map(static fn(array $v):string=>($v['class']??'').($v['type']??'').($v['function']??''),array_slice($e->getTrace(),0,5));
}
file_put_contents($root.'/personal-access-verification/RECOVERY-DIAGNOSTIC.PRIVATE.json',json_encode($out,JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR),PHP_EOL;

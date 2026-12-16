<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[]||extension_loaded('curl'))exit(78);
require_once __DIR__.'/../services/BasicRegistrationMailQuota.php';
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-basic-mail-quota-test-'.bin2hex(random_bytes(8));mkdir($root,0700);$root=realpath($root);$dirs=[];$checks=0;
function checkQuota(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function denyQuota(Closure $call,string $code):void{try{$call();}catch(RuntimeException $e){checkQuota($e->getMessage()===$code,'Expected '.$code);return;}throw new RuntimeException('Expected refusal');}
function quotaCase(array $limits):array{global $root,$dirs;$dir=$root.DIRECTORY_SEPARATOR.bin2hex(random_bytes(4));mkdir($dir,0700);$dirs[]=$dir;$path=$dir.DIRECTORY_SEPARATOR.'basic-registration-mail-quota.json';return [new BasicRegistrationMailQuota($path,str_repeat('a',64),$limits),$path];}
$limits=['per_hour'=>2,'per_utc_day'=>3,'per_recipient_per_hour'=>1,'total_per_release'=>4];$recipient=hash('sha256','INERT RECIPIENT TOKEN');$other=hash('sha256','OTHER INERT TOKEN');$now=gmmktime(23,59,0,12,10,2026);
try{
 [$quota,$file]=quotaCase($limits);$quota->reserve(hash('sha256','first'),$recipient,$now);$state=json_decode(file_get_contents($file),true,12,JSON_THROW_ON_ERROR);
 checkQuota(count($state['reservations'])===1,'first durable reservation');
 checkQuota(!str_contains(file_get_contents($file),'@')&&!str_contains(file_get_contents($file),'INERT RECIPIENT TOKEN'),'no address or challenge retained');
 denyQuota(fn()=>$quota->reserve(hash('sha256','first'),$recipient,$now),'BASIC_MAIL_ALREADY_RESERVED_NO_RETRY');
 denyQuota(fn()=>$quota->reserve(hash('sha256','second'),$recipient,$now),'BASIC_MAIL_QUOTA_EXHAUSTED');
 $quota->reserve(hash('sha256','second'),$other,$now);denyQuota(fn()=>$quota->reserve(hash('sha256','third'),hash('sha256','third recipient'),$now),'BASIC_MAIL_QUOTA_EXHAUSTED');
 $quota->reserve(hash('sha256','third'),$recipient,$now+120);checkQuota(count(json_decode(file_get_contents($file),true)['reservations'])===3,'new UTC day has independent hour and day counters');
 $quota->reserve(hash('sha256','fourth'),$other,$now+120);denyQuota(fn()=>$quota->reserve(hash('sha256','fifth'),$recipient,$now+86400),'BASIC_MAIL_QUOTA_EXHAUSTED');
 $changed=new BasicRegistrationMailQuota($file,str_repeat('b',64),$limits);denyQuota(fn()=>$changed->reserve(hash('sha256','new release'),$recipient,$now+86400),'BASIC_MAIL_LEDGER_INVALID');
 $changed=new BasicRegistrationMailQuota($file,str_repeat('a',64),['per_hour'=>3,'per_utc_day'=>3,'per_recipient_per_hour'=>1,'total_per_release'=>4]);denyQuota(fn()=>$changed->reserve(hash('sha256','new limits'),$recipient,$now+86400),'BASIC_MAIL_LEDGER_INVALID');
 [$dayQuota,$dayFile]=quotaCase($limits);$dayQuota->reserve(hash('sha256','day1'),$recipient,$now-23*3600);$dayQuota->reserve(hash('sha256','day2'),$recipient,$now-22*3600);$dayQuota->reserve(hash('sha256','day3'),$recipient,$now-21*3600);denyQuota(fn()=>$dayQuota->reserve(hash('sha256','day4'),$recipient,$now),'BASIC_MAIL_QUOTA_EXHAUSTED');
 [$bad,$badFile]=quotaCase($limits);file_put_contents($badFile,'');chmod($badFile,0600);denyQuota(fn()=>$bad->reserve(hash('sha256','uncertain'),$recipient,$now),'BASIC_MAIL_LEDGER_INVALID');checkQuota(filesize($badFile)===0,'uncertain empty ledger preserved');
 file_put_contents($badFile,'BROKEN PRIOR RESERVATION');denyQuota(fn()=>$bad->reserve(hash('sha256','uncertain'),$recipient,$now),'BASIC_MAIL_LEDGER_INVALID');checkQuota(file_get_contents($badFile)==='BROKEN PRIOR RESERVATION','corrupt ledger never reset');
 [$busy,$busyFile]=quotaCase($limits);$busy->reserve(hash('sha256','busy initial'),$recipient,$now);$lock=fopen($busyFile,'r+b');flock($lock,LOCK_EX|LOCK_NB);try{denyQuota(fn()=>$busy->reserve(hash('sha256','busy second'),$other,$now),'BASIC_MAIL_LEDGER_BUSY');}finally{flock($lock,LOCK_UN);fclose($lock);}
 [$future,$futureFile]=quotaCase($limits);$future->reserve(hash('sha256','time initial'),$recipient,$now);denyQuota(fn()=>$future->reserve(hash('sha256','time reversal'),$other,$now-1),'BASIC_MAIL_LEDGER_INVALID');
 denyQuota(fn()=>$future->reserve('not stable hash',$recipient,$now),'BASIC_MAIL_RESERVATION_ID_REQUIRED');
 foreach([['per_hour'=>0],['per_recipient_per_hour'=>3],['unapproved_extra'=>1]]as $extra){$invalid=array_replace($limits,$extra);denyQuota(fn()=>new BasicRegistrationMailQuota($futureFile,str_repeat('a',64),$invalid),'BASIC_MAIL_QUOTA_POLICY_REQUIRED');}
 $link=dirname($futureFile).DIRECTORY_SEPARATOR.'hardlink';checkQuota(link($futureFile,$link),'native hardlink fixture');clearstatcache();denyQuota(fn()=>$future->reserve(hash('sha256','hardlink'),$other,$now),'BASIC_MAIL_LEDGER_CUSTODY_REQUIRED');unlink($link);
 echo json_encode(['status'=>'BASIC_MAIL_DURABLE_RESERVATION_PASS','checks'=>$checks,'database_connections'=>0,'smtp_calls'=>0,'real_email_sent'=>0,'runtime_dispatcher_wired'=>false,'production_changed'=>false]),PHP_EOL;
}finally{
 $prefix=realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'oroconnect-basic-mail-quota-test-';if(!str_starts_with($root,$prefix))throw new RuntimeException('TEST_CLEANUP_REFUSED');
 foreach($dirs as $dir){$file=$dir.DIRECTORY_SEPARATOR.'basic-registration-mail-quota.json';if(is_file($file)&&!is_link($file))unlink($file);rmdir($dir);}rmdir($root);
}

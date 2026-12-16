<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Forbidden.');}
require_once __DIR__.'/../staging/StagingBootstrap.php';
require_once __DIR__.'/../staging/StagingNotificationAdapters.php';
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;};
$manifest=['run_id'=>str_repeat('a',64),'recipients'=>['resident-1@synthetic.invalid'],
    'not_before'=>1000,'expires_at'=>1600,'retention_seconds'=>120,'max_messages'=>2];
$check(!StagingNotificationAdapters::validEmail('resident-1@synthetic.invalid'),'missing fixture manifest refuses even a synthetic address');
$check(StagingNotificationAdapters::validEmail('resident-1@synthetic.invalid',$manifest,1000),'allows exact fixture email during its run');
foreach(['other@synthetic.invalid','resident-1@synthetic.test','Resident-1@synthetic.invalid',"resident-1@synthetic.invalid\r\nBcc:x"] as $email)$check(!StagingNotificationAdapters::validEmail($email,$manifest,1001),'rejects unlisted malformed or nonexact synthetic email');
$check(!StagingNotificationAdapters::validEmail('resident-1@synthetic.invalid',$manifest,1600),'expired run denies membership');
$check(!StagingNotificationAdapters::validEmail('resident-1@synthetic.invalid',$manifest),'missing explicit clock denies membership');
foreach(['person@example.com','resident@oroconnect.com','x@invalid.test.evil','bad address'] as $email)$check(!StagingNotificationAdapters::validEmail($email),'rejects non-synthetic email '.$email);
$allow=['STAGING-SMS-RESIDENT-1'];
$check(StagingNotificationAdapters::isAllowedSmsRecipient($allow[0],$allow),'allows explicitly configured synthetic SMS recipient');
$check(!StagingNotificationAdapters::isAllowedSmsRecipient('09123456789',$allow),'rejects arbitrary phone recipient');
$check(!StagingNotificationAdapters::isAllowedSmsRecipient('STAGING-SMS-OTHER',$allow),'rejects unconfigured synthetic SMS recipient');
$check(!StagingNotificationAdapters::email('resident@synthetic.test','Test','OTP 123456'),'capture fails closed without active staging profile');
$check(!StagingNotificationAdapters::sms('STAGING-SMS-RESIDENT-1','Test'),'SMS capture fails closed without active staging profile');
// No Apache spoofing or private-state injection: invoke only the closed writer
// boundary. Restricted runner disables path probes and every filesystem writer.
$writer=new ReflectionMethod(StagingNotificationAdapters::class,'write');
$denied=false;
try { $writer->invoke(null,__DIR__.'/never-created-capture',['body'=>'OTP 123456']); }
catch(RuntimeException $e) { $denied=str_contains($e->getMessage(),'unavailable') && !str_contains($e->getMessage(),'123456'); }
$check($denied,'native writer refuses before storage probes and emits no capture value');
$denied=false;
try { StagingBootstrap::boot(); } catch(RuntimeException) { $denied=true; }
$check($denied && !function_exists('getDatabase') && !defined('OROCONNECT_STAGING_ACTIVE'),'CLI cannot establish Apache identity or initialize database/capture');
$source=file_get_contents(__DIR__.'/../staging/StagingNotificationAdapters.php');
$check(is_string($source) && !preg_match('/\b(?:mail|curl_init|fsockopen|stream_socket_client)\s*\(/i',$source),'adapter has no native mail or network transport calls');
$mail=file_get_contents(__DIR__.'/../services/MailService.php');$sms=file_get_contents(__DIR__.'/../services/SMSService.php');
$mailDelegate=is_string($mail)?strpos($mail,'return StagingNotificationAdapters::email('):false;
$smtp=is_string($mail)?strpos($mail,'$mail->isSMTP()'):false;
$smsDelegate=is_string($sms)?strpos($sms,'return StagingNotificationAdapters::sms('):false;
$provider=is_string($sms)?strpos($sms,'curl_init('):false;
$check($mailDelegate!==false && $smtp!==false && $mailDelegate<$smtp,'mail returns staging failure before SMTP setup');
$check($smsDelegate!==false && $provider!==false && $smsDelegate<$provider,'SMS returns staging failure before provider transport');
echo 'PASS: '.$checks.' database-free staging notification checks'.PHP_EOL;

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../staging/StagingBootstrap.php';
require_once __DIR__.'/../services/MailService.php';
require_once __DIR__.'/../services/SMSService.php';
$root=__DIR__.'/.registration-capture-'.bin2hex(random_bytes(12));
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;};
$check(!file_exists($root),'unused synthetic path absent before test');
try{
    define('OROCONNECT_STAGING_ACTIVE',true);putenv('OROCONNECT_STAGING_PROFILE=staging-v1');
    // Test-only reflection: model the completed bootstrap using an exclusive,
    // nonexistent fixture. The native capture writer intentionally refuses
    // runtime activation; this test must not re-enable it to manufacture PASS.
    $now=time();
    $config=new ReflectionProperty(StagingBootstrap::class,'activeConfig');
    $config->setValue(null,['mail_capture_root'=>$root,'sms_capture_root'=>$root,
        'synthetic_sms_recipients'=>['09000000000'],'notification_mode'=>'private-file-capture-v1',
        'capture_manifest'=>['run_id'=>str_repeat('a',64),'recipients'=>['resident@synthetic.invalid'],
            'not_before'=>$now,'expires_at'=>$now+600,'retention_seconds'=>120,'max_messages'=>2]]);
    $check(!MailService::send('resident@synthetic.invalid','Synthetic registration','<p>Synthetic capture only.</p>'),'unavailable native capture fails closed before SMTP');
    $check(!SMSService::send('09000000000','Synthetic registration capture only.'),'unavailable native capture fails closed before SMS provider');
    $check(!MailService::send('resident@example.com','Synthetic','No delivery.'),'real email refused');
    $check(!SMSService::send('09123456789','No delivery.'),'unlisted phone refused');
    $check(!file_exists($root),'refused delivery creates no directory or capture');
    $template=require __DIR__.'/../staging/staging.config.example.php';$template['synthetic_sms_recipients']=['09000000000'];
    $template['capture_manifest']=['run_id'=>str_repeat('a',64),'recipients'=>['resident@synthetic.invalid'],
        'not_before'=>$now,'expires_at'=>$now+600,'retention_seconds'=>120,'max_messages'=>2];
    $check(StagingBootstrap::validateConfig($template)['synthetic_sms_recipients']===['09000000000'],'bootstrap accepts only explicit synthetic registration phone');
    echo "$checks native mail/SMS containment checks passed; capture activation remains unavailable.\n";
}finally{
    $config->setValue(null,null);
}

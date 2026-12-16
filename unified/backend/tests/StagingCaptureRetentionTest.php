<?php
declare(strict_types=1);

// Pure declarations + supplied metadata only. No app/bootstrap execution or I/O.
if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) { exit(2); }
$checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void {
    ++$checks;
    if (!$ok) { throw new RuntimeException('FAIL: '.$label); }
};
$refuses=static function(callable $call): bool {
    try { $call(); return false; } catch (InvalidArgumentException|RuntimeException) { return true; }
};
$path=__DIR__.'/../staging/StagingCaptureRetention.php';
$check(is_file($path),'staging manifest and retention contract exists');
require_once $path;
$manifest=['run_id'=>str_repeat('a',64),'recipients'=>['resident@synthetic.invalid','admin@synthetic.invalid'],
    'not_before'=>1000,'expires_at'=>1600,'retention_seconds'=>120,'max_messages'=>2];
$check(StagingCaptureRetention::validateManifest($manifest)===$manifest,'valid existing fixture format preserved exactly');
foreach (array_keys($manifest) as $key) {
    $bad=$manifest; unset($bad[$key]);
    $check($refuses(static fn()=>StagingCaptureRetention::validateManifest($bad)),'missing manifest field refused');
}
foreach ([['run_id'=>'staging'],['run_id'=>str_repeat('A',64)],['recipients'=>[]],['recipients'=>['x'=>'a@synthetic.invalid']],
    ['recipients'=>['person@gmail.com']],['recipients'=>['a@synthetic.test']],['recipients'=>['A@synthetic.invalid']],
    ['recipients'=>[null]],['recipients'=>['a@synthetic.invalid','a@synthetic.invalid']],
    ['recipients'=>["a@synthetic.invalid\r\nBcc:x"]],['not_before'=>-1],['not_before'=>'1000'],['expires_at'=>1000],
    ['expires_at'=>4601],['expires_at'=>1600.0],['retention_seconds'=>0],['retention_seconds'=>301],
    ['max_messages'=>0],['max_messages'=>65],['max_messages'=>'2'],['approved'=>true],['hostname'=>'isolated.test']] as $patch) {
    $bad=array_replace($manifest,$patch);
    $check($refuses(static fn()=>StagingCaptureRetention::validateManifest($bad)),'malformed or extra manifest claims refused');
}
$bad=$manifest; $bad['recipients']=array_map(static fn($n)=>'r'.$n.'@synthetic.invalid',range(1,33));
$check($refuses(static fn()=>StagingCaptureRetention::validateManifest($bad)),'recipient count bounded');
foreach (['person@gmail.com','other@synthetic.invalid','resident@synthetic.test','Resident@synthetic.invalid',
    'resident@sub.synthetic.invalid','',"resident@synthetic.invalid\n"] as $recipient) {
    $check(!StagingCaptureRetention::allowsEmail($recipient,$manifest,1000),'only exact synthetic membership accepted');
}
$check(StagingCaptureRetention::allowsEmail('resident@synthetic.invalid',$manifest,1000),'start boundary accepts exact recipient');
$check(StagingCaptureRetention::allowsEmail('resident@synthetic.invalid',$manifest,1599),'last in-run second accepted');
$check(!StagingCaptureRetention::allowsEmail('resident@synthetic.invalid',$manifest,999),'pre-run denied');
$check(!StagingCaptureRetention::allowsEmail('resident@synthetic.invalid',$manifest,1600),'exact expiry denied');
$check(!StagingCaptureRetention::allowsEmail('resident@synthetic.invalid',[],1001),'missing manifest denies membership');
foreach ([[],['verified'=>true],['OROCONNECT_STAGING_PROFILE'=>'staging-v1'],['host'=>'oroconnect-staging.test','port'=>3317],
    ['runtime_identity'=>true,'storage_verified'=>true],$manifest] as $claims) {
    $check($refuses(static fn()=>StagingCaptureRetention::requireRuntime($claims)),'caller claims cannot install runtime capture or cleanup');
}
$record=['id'=>str_repeat('0',31).'1','run_id'=>str_repeat('a',64),'channel'=>'email','recipient'=>'resident@synthetic.invalid',
    'captured_at'=>1001,'expires_at'=>1121,'sha256'=>str_repeat('b',64)];
$second=array_replace($record,['id'=>str_repeat('0',31).'2','recipient'=>'admin@synthetic.invalid','captured_at'=>1002,'expires_at'=>1122]);
$plan=StagingCaptureRetention::reconcile($manifest,[$record],1001);
$check($plan['retain']===[$record] && $plan['expired']===[] && $plan['can_capture']===['email'=>true,'sms'=>true],'one retained record leaves bounded room');
$plan=StagingCaptureRetention::reconcile($manifest,[$record,$second],1002);
$check($plan['can_capture']===['email'=>false,'sms'=>true] && $plan['retain']===[$record,$second],'quota counts retained channel without overwrite');
$plan=StagingCaptureRetention::reconcile($manifest,[$record,$second],1121);
$check($plan['expired']===[$record] && $plan['retain']===[$second],'expiry boundary selects exact metadata only');
$check($plan['retain'][0]['id']===str_repeat('0',31).'2','string IDs and leading zeroes preserved');
$plan=StagingCaptureRetention::reconcile($manifest,[$record,$second],1600);
$check($plan['expired']===[$record,$second] && $plan['can_capture']===['email'=>false,'sms'=>false],'run end permits expiry proposal but no new capture');
$check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,[],999)),'pre-run reconciliation denied');
$check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,[],1100,1101)),'backward clock denied');
foreach ([['run_id'=>str_repeat('c',64)],['recipient'=>'other@synthetic.invalid'],['channel'=>'push'],['captured_at'=>999],
    ['captured_at'=>1003,'expires_at'=>1123],['expires_at'=>1120],['expires_at'=>1601],['sha256'=>'changed'],
    ['id'=>1],['otp'=>'123456'],['path'=>'C:/unowned/file']] as $patch) {
    $bad=array_replace($record,$patch);
    $check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,[$bad],1002)),'unowned malformed future or secret-bearing metadata refused');
}
$check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,[$record,$record],1002)),'duplicate capture identity refused');
$check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,['key'=>$record],1002)),'non-list metadata refused');
$third=array_replace($second,['id'=>str_repeat('0',31).'3']);
$check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,[$record,$second,$third],1002)),'over-quota storage state refused');
$late=array_replace($record,['captured_at'=>1599,'expires_at'=>1600]);
$check(StagingCaptureRetention::reconcile($manifest,[$late],1599)['retain']===[$late],'last capture retention clipped exactly to run end');
$sms=array_replace($record,['channel'=>'sms','recipient'=>'STAGING-SMS-RESIDENT-1']);
$allow=['STAGING-SMS-RESIDENT-1'];
$check(StagingCaptureRetention::reconcile($manifest,[$sms],1001,null,$allow)['retain']===[$sms],'SMS requires exact separate synthetic allowlist');
$check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,[$sms],1001)),'missing SMS membership denied');
$check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,[],1001,null,['09123456789'])),'real SMS allowlist denied');
$check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,[],1001,null,[$allow[0],$allow[0]])),'duplicate SMS allowlist refused');
$expected=[$record,$second];
$check(StagingCaptureRetention::cleanupPlan($manifest,$expected,array_reverse($expected),1121)===[$record],'independent matching set yields only expired cleanup proposal');
$check(StagingCaptureRetention::cleanupPlan($manifest,$expected,$expected,1002)===[],'unexpired records never proposed for deletion');
$check($refuses(static fn()=>StagingCaptureRetention::cleanupPlan($manifest,$expected,null,1121)),'missing observer or interrupted cleanup refuses');
foreach ([[$record],[$record,$second,$third],[$record,array_replace($second,['sha256'=>str_repeat('c',64)])],
    [array_replace($record,['run_id'=>str_repeat('c',64)]),$second]] as $observed) {
    $check($refuses(static fn()=>StagingCaptureRetention::cleanupPlan($manifest,$expected,$observed,1121)),'changed missing extra or cross-run receipts refuse cleanup');
}
$otherRun=array_replace($manifest,['run_id'=>str_repeat('c',64)]);
$check($refuses(static fn()=>StagingCaptureRetention::reconcile($otherRun,[$record],1001)),'new run cannot read old-run capture metadata');
$check(!str_contains(json_encode(StagingCaptureRetention::reconcile($manifest,[$record],1001),JSON_THROW_ON_ERROR),'123456'),'retention proposals contain metadata only');
foreach([['recipients'=>[false]],['recipients'=>[['nested']]],['not_before'=>null],['expires_at'=>null],
    ['retention_seconds'=>1.0],['max_messages'=>true]] as $patch){
    $check($refuses(static fn()=>StagingCaptureRetention::validateManifest(array_replace($manifest,$patch))),'invalid nested manifest types refused');
}
foreach(array_keys($record) as $key){
    $bad=$record;unset($bad[$key]);
    $check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,[$bad],1002)),'missing capture metadata field refused');
}
$boundary=array_replace($manifest,['not_before'=>0,'expires_at'=>3600,'retention_seconds'=>300,'max_messages'=>64,
    'recipients'=>array_map(static fn($n)=>'r'.$n.'@synthetic.invalid',range(1,32))]);
$check(StagingCaptureRetention::validateManifest($boundary)===$boundary,'maximum run recipient retention and quota boundaries accepted');
$boundary=array_replace($manifest,['expires_at'=>1001,'retention_seconds'=>1,'max_messages'=>1]);
$check(StagingCaptureRetention::allowsEmail('resident@synthetic.invalid',$boundary,1000),'minimum run retention and quota accepted');
$edge=array_replace($manifest,['not_before'=>PHP_INT_MAX-2,'expires_at'=>PHP_INT_MAX]);
$edgeRecord=array_replace($record,['captured_at'=>PHP_INT_MAX-1,'expires_at'=>PHP_INT_MAX]);
$check(StagingCaptureRetention::reconcile($edge,[$edgeRecord],PHP_INT_MAX-1)['retain']===[$edgeRecord],'timestamp clipping does not overflow');
$check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,[],1001,-1)),'negative prior clock refused');
$check($refuses(static fn()=>StagingCaptureRetention::reconcile($manifest,[],1001,null,[['nested']])),'nonscalar SMS allowlist refused without side effects');
$changed=array_replace($record,['sha256'=>str_repeat('0',64)]);
$check($refuses(static fn()=>StagingCaptureRetention::cleanupPlan($manifest,[$record],[$changed],1121)),'validly shaped changed fingerprint still refuses cleanup');
$check($refuses(static fn()=>StagingCaptureRetention::cleanupPlan($manifest,[$record],[$record],1121,1122)),'stale cleanup observation time refuses');
$withExtra=array_replace($record,['id'=>str_repeat('f',32)]);
$check($refuses(static fn()=>StagingCaptureRetention::cleanupPlan($manifest,[$record],[$withExtra],1121)),'replacement identity refuses even with matching contents');
$check($expected===[$record,$second],'retention and cleanup proposals never mutate caller records');
echo "PASS: $checks database-free capture retention checks; no activation or filesystem mutation.\n";

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/KycSyntheticFixture.php';
$boundary=new KycSyntheticBoundary();$store=new KycMemoryStore();$service=new RegistrationKycService($boundary,$store);
$consents=[];foreach(RegistrationKycService::PURPOSES as $purpose){$n=$boundary->notice($purpose);$consents[$purpose]=['notice_version'=>$n['version'],'notice_sha256'=>$n['sha256'],'accepted'=>true];}
$challenge=$service->begin(4,['intake_id'=>str_repeat('a',32),'request_id'=>str_repeat('d',32),'consents'=>$consents]);
$view=$service->submitCapture(4,['attempt_id'=>$challenge['attempt_id'],'request_id'=>str_repeat('e',32),
    'challenge_nonce'=>$challenge['challenge_nonce'],'capture_evidence_id'=>str_repeat('c',32)]);
// Only public final metadata. Never emit the one-time nonce or private record.
echo json_encode($view,JSON_THROW_ON_ERROR),PHP_EOL;

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/support/KycSyntheticFixture.php';
$passed=0;$failed=[];
function check(bool $ok,string $label):void{global $passed,$failed;if($ok)$passed++;else $failed[]=$label;}
function expect(string $reason,callable $work,string $label):void{
    try{$work();check(false,$label);}catch(RegistrationKycException $e){check($e->reason===$reason,$label);}catch(Throwable){check(false,$label);}
}
function fixture():array{
    $boundary=new KycSyntheticBoundary();$store=new KycMemoryStore();$service=new RegistrationKycService($boundary,$store);
    $consents=[];foreach(RegistrationKycService::PURPOSES as $purpose){$n=$boundary->notice($purpose);$consents[$purpose]=['notice_version'=>$n['version'],'notice_sha256'=>$n['sha256'],'accepted'=>true];}
    return [$boundary,$store,$service,['intake_id'=>str_repeat('a',32),'request_id'=>str_repeat('d',32),'consents'=>$consents]];
}
function captureRequest(array $start):array{return ['attempt_id'=>$start['attempt_id'],'request_id'=>str_repeat('e',32),'challenge_nonce'=>$start['challenge_nonce'],'capture_evidence_id'=>str_repeat('c',32)];}

[$b,$s,$k,$request]=fixture();
expect('KYC_INTEGRATION_DISABLED',fn()=>(new RegistrationKycService())->begin(4,$request),'deny without server adapters');
$b->allow=false;expect('KYC_REAL_DATA_DISABLED',fn()=>$k->begin(4,$request),'deny non-synthetic boundary');check($s->rows===[],'denied boundary writes nothing');
foreach(['verified','rejected','suspended'] as $status){
    [$b,$s,$k,$r]=fixture();$b->context['registration_status']=$status;
    expect('KYC_PENDING_INTAKE_REQUIRED',fn()=>$k->begin(4,$r),'pending status required '.$status);
}
[$b,$s,$k,$r]=fixture();$b->context['synthetic_only']=false;expect('KYC_REAL_DATA_DISABLED',fn()=>$k->begin(4,$r),'real evidence context denied');
[$b,$s,$k,$r]=fixture();$b->context['id_type']='postal_id';expect('KYC_PROFILE_NOT_APPROVED',fn()=>$k->begin(4,$r),'Postal layout not invented');
[$b,$s,$k,$r]=fixture();$b->context['profile_id']='physical-national-front';expect('KYC_PROFILE_NOT_APPROVED',fn()=>$k->begin(4,$r),'unapproved physical layout denied');
[$b,$s,$k,$r]=fixture();expect('KYC_INTAKE_NOT_FOUND',fn()=>$k->begin(5,$r),'cross-account intake denied');
foreach(['liveness_passed'=>true,'match_confidence'=>100,'role'=>'admin','verification_status'=>'verified','owner_id'=>4] as $key=>$value){
    [$b,$s,$k,$r]=fixture();$r[$key]=$value;expect('KYC_REQUEST_FIELDS',fn()=>$k->begin(4,$r),'privileged input '.$key);
}
foreach(RegistrationKycService::PURPOSES as $purpose){
    foreach(['missing','denied','version','digest','timestamp'] as $change){
        [$b,$s,$k,$r]=fixture();
        if($change==='missing')unset($r['consents'][$purpose]);
        elseif($change==='denied')$r['consents'][$purpose]['accepted']=false;
        elseif($change==='version')$r['consents'][$purpose]['notice_version']='invented';
        elseif($change==='digest')$r['consents'][$purpose]['notice_sha256']=str_repeat('0',64);
        else $r['consents'][$purpose]['recorded_at']=1;
        expect($change==='timestamp'?'KYC_REQUEST_FIELDS':'KYC_CONSENT_REQUIRED',fn()=>$k->begin(4,$r),'distinct consent '.$purpose.' '.$change);
        check($s->rows===[],'failed consent creates no attempt');
    }
}
[$b,$s,$k,$r]=fixture();$before=$r;$start=$k->begin(4,$r);
check($r===$before,'input not mutated');check(strlen($start['attempt_id'])===32&&strlen($start['challenge_nonce'])===64,'server random IDs/nonce');
check($start['capture_steps'][0]==='face_front'&&count(array_unique($start['capture_steps']))===4,'front and randomized three guidance steps');
check($start['capture_guidance_only']===true&&$start['capture_enabled']===false,'gestures cannot claim live capture readiness');
check($start['liveness_score']===null&&$start['face_match_score']===null,'no invented biometric scores');
check($start['automatic_activation']===false&&$start['registration_status']==='pending','no automatic activation');
$row=$s->rows[$start['attempt_id']];check(!str_contains(json_encode($row),$start['challenge_nonce']),'nonce not stored in plaintext');
check($row['consents']['facial_capture']['recorded_at']===$b->time,'server controls consent time');
check(!isset($k->status(4,$start['attempt_id'])['challenge_nonce']),'nonce returned only at begin');
expect('KYC_ATTEMPT_ALREADY_EXISTS',fn()=>$k->begin(4,$r),'duplicate begin cannot create parallel attempt');check(count($s->rows)===1,'exactly one attempt');
expect('KYC_ATTEMPT_NOT_FOUND',fn()=>$k->status(5,$start['attempt_id']),'cross-account status denied');
$bad=captureRequest($start);$bad['challenge_nonce']=str_repeat('0',64);expect('KYC_CHALLENGE_MISMATCH',fn()=>$k->submitCapture(4,$bad),'forged nonce denied');
$bad=captureRequest($start);$bad['request_id']=$r['request_id'];expect('KYC_REQUEST_REPLAY',fn()=>$k->submitCapture(4,$bad),'start request replay denied');
$bad=captureRequest($start);$bad['liveness_passed']=true;expect('KYC_REQUEST_FIELDS',fn()=>$k->submitCapture(4,$bad),'gesture Boolean never authoritative');
$bad=captureRequest($start);$bad['capture_evidence_id']='../../image.png';expect('KYC_IDENTIFIER_INVALID',fn()=>$k->submitCapture(4,$bad),'no paths from clients');
$b->captureOverrides=['user_id'=>5];expect('KYC_CAPTURE_OWNERSHIP',fn()=>$k->submitCapture(4,captureRequest($start)),'cross-account capture denied');
$b->captureOverrides=['attempt_id'=>str_repeat('0',32)];expect('KYC_CAPTURE_OWNERSHIP',fn()=>$k->submitCapture(4,captureRequest($start)),'cross-attempt capture denied');
$b->captureOverrides=['synthetic_only'=>false];expect('KYC_CAPTURE_OWNERSHIP',fn()=>$k->submitCapture(4,captureRequest($start)),'non-synthetic capture denied');
foreach([['mime'=>'application/x-php'],['byte_count'=>4000001],['byte_count'=>0],['byte_count'=>'68']] as $metadata){
    $b->captureOverrides=$metadata;expect('KYC_CAPTURE_METADATA',fn()=>$k->submitCapture(4,captureRequest($start)),'capture envelope bound');
}
$b->captureOverrides=[];$result=$k->submitCapture(4,captureRequest($start));
check($result['state']==='manual_review_required','actual fallback routes to review');
check($result['biometric_assessment']==='not_performed'&&!$result['biometric_verified']&&!$result['liveness_assessed']&&!$result['face_match_assessed'],'manual fallback cannot masquerade as biometric result');
check($s->rows[$start['attempt_id']]['nonce_sha256']===null,'nonce consumed after capture');
check(count($s->rows[$start['attempt_id']]['events'])===2,'safe audit history recorded atomically');
expect('KYC_REQUEST_REPLAY',fn()=>$k->submitCapture(4,captureRequest($start)),'same request replay denied');
$bad=captureRequest($start);$bad['request_id']=str_repeat('f',32);expect('KYC_CAPTURE_ALREADY_CONSUMED',fn()=>$k->submitCapture(4,$bad),'new request cannot reuse consumed nonce');
$review=['attempt_id'=>$start['attempt_id'],'expected_version'=>2,'outcome'=>'in_person_review_pending','reason'=>'provider_not_configured'];
expect('KYC_REVIEW_FORBIDDEN',fn()=>$k->recordManualReview(4,$review),'resident cannot self-review');
$bad=$review;$bad['outcome']='approved';expect('KYC_MANUAL_OUTCOME',fn()=>$k->recordManualReview(2,$bad),'manual fallback has no approval outcome');
$bad=$review;$bad['expected_version']=1;expect('KYC_STALE_REVIEW',fn()=>$k->recordManualReview(2,$bad),'stale staff revision denied');
$view=$k->recordManualReview(2,$review);check($view['state']==='manual_review_pending'&&$view['manual_outcome']==='in_person_review_pending','staff records pending task');
check(!$view['automatic_activation']&&!$view['biometric_verified'],'staff task never activates account');
expect('KYC_STALE_REVIEW',fn()=>$k->recordManualReview(2,$review),'duplicate manual acknowledgment denied');
[$b,$s,$k,$r]=fixture();$start=$k->begin(4,$r);$b->time+=180;
expect('KYC_CHALLENGE_EXPIRED',fn()=>$k->submitCapture(4,captureRequest($start)),'expiry exact boundary');check($k->status(4,$start['attempt_id'])['state']==='expired','read-only expired presentation');
[$b,$s,$k,$r]=fixture();$start=$k->begin(4,$r);$b->time--;expect('KYC_CLOCK_UNCERTAIN',fn()=>$k->submitCapture(4,captureRequest($start)),'backwards clock denied');
[$b,$s,$k,$r]=fixture();$start=$k->begin(4,$r);$b->context['revision']=2;expect('KYC_STALE_INTAKE',fn()=>$k->submitCapture(4,captureRequest($start)),'revised intake invalidates challenge');
[$b,$s,$k,$r]=fixture();$start=$k->begin(4,$r);$b->noticeOverrides['facial_processing']=['version'=>'synthetic-rotated','sha256'=>str_repeat('9',64)];
expect('KYC_NOTICE_CHANGED',fn()=>$k->submitCapture(4,captureRequest($start)),'notice rotation invalidates capture consent');
check($s->rows[$start['attempt_id']]['state']==='capture_pending','notice refusal does not consume capture');
foreach(['insert','commit'] as $fault){
    [$b,$s,$k,$r]=fixture();$s->fault=$fault;expect('KYC_STORAGE_UNCONFIRMED',fn()=>$k->begin(4,$r),'safe storage error '.$fault);check($s->rows===[],'synthetic rollback '.$fault);
}
foreach(['audit','cas'] as $fault){
    [$b,$s,$k,$r]=fixture();$start=$k->begin(4,$r);$before=$s->rows;$s->fault=$fault;
    expect($fault==='cas'?'KYC_STALE_ATTEMPT':'KYC_STORAGE_UNCONFIRMED',fn()=>$k->submitCapture(4,captureRequest($start)),'atomic capture fault '.$fault);
    check($s->rows===$before,'fault cannot consume capture without audit '.$fault);
}
echo json_encode(['suite'=>'Module01B synthetic metadata foundation','passed'=>$passed,'failed'=>count($failed),'failures'=>$failed,'database_connected'=>false,'biometric_engine_run'=>false,'real_images_processed'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
exit($failed?1:0);

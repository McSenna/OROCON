<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/support/KycSyntheticFixture.php';
require_once __DIR__.'/../services/local/LocalCaptureOwnership.php';
$checks=0;
function ok(bool $value):void{global $checks;$checks++;if(!$value)throw new RuntimeException('LOCAL_CAPTURE_OWNER_TEST_FAILED');}
function denied(callable $work):void{try{$work();}catch(Throwable){ok(true);return;}ok(false);}
$b=new KycSyntheticBoundary();$s=new KycMemoryStore();$service=new RegistrationKycService($b,$s);$consents=[];
foreach(RegistrationKycService::PURPOSES as $p){$n=$b->notice($p);$consents[$p]=['notice_version'=>$n['version'],'notice_sha256'=>$n['sha256'],'accepted'=>true];}
$start=$service->begin(4,['intake_id'=>$b->context['intake_id'],'request_id'=>str_repeat('d',32),'consents'=>$consents]);
$attempt=$start['attempt_id'];$evidence=str_repeat('c',32);
$r=$s->rows[$attempt];$r['state']='provider_creating';$r['capture']=$b->ownedCapture(4,$attempt,$evidence);$s->rows[$attempt]=$r;
$resolver=new LocalCaptureOwnership($s,$b,4);$valid=$resolver(4,$attempt,$evidence);
ok($valid['binding']['intake_id']===$b->context['intake_id']&&$valid['capture']===$r['capture']);
denied(fn()=>$resolver(5,$attempt,$evidence));denied(fn()=>$resolver(4,$attempt,str_repeat('f',32)));
denied(fn()=>$resolver(4,'../../bad',$evidence));
$saved=$s->rows;
foreach(['owner','state','expiry','revision','evidence','synthetic','consent']as $case){
    $s->rows=$saved;
    if($case==='owner')$s->rows[$attempt]['user_id']=5;
    if($case==='state')$s->rows[$attempt]['state']='manual_review_required';
    if($case==='expiry')$s->rows[$attempt]['expires_at']=$b->now();
    if($case==='revision')$s->rows[$attempt]['context']['revision']=2;
    if($case==='evidence')$s->rows[$attempt]['capture']['evidence_id']=str_repeat('f',32);
    if($case==='synthetic')$s->rows[$attempt]['capture']['synthetic_only']=false;
    if($case==='consent')$s->rows[$attempt]['consents']['facial_capture']['affirmative_action']=false;
    denied(fn()=>$resolver(4,$attempt,$evidence));
}
$s->rows=$saved;$b->noticeOverrides['facial_processing']=['version'=>'CHANGED','sha256'=>str_repeat('0',64)];
denied(fn()=>$resolver(4,$attempt,$evidence));$b->noticeOverrides=[];
denied(fn()=>(new LocalCaptureOwnership($s,$b,4,false))(4,$attempt,$evidence));
ok($resolver(4,$attempt,$evidence)===$valid);
echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'fictional memory store; native PDO acceptance NOT TESTED','database_connections'=>0,'network_requests'=>0]),PHP_EOL;

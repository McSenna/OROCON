<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/support/KycSyntheticFixture.php';
require_once __DIR__.'/../services/local/LocalKycCaptureOperations.php';
/** FICTIONAL protocol double, not an institutional authority or genuine KYC. */
final class FictionalLocalAuthority implements RegistrationKycLocalAdvisoryBoundary
{
    public bool $allowed=true;public bool $profile=true;public KycSyntheticBoundary $fixture;
    public function __construct(){$this->fixture=new KycSyntheticBoundary();$this->fixture->context['synthetic_only']=false;$this->fixture->context['profile_id']='fictional-authorized-local';}
    public function assertSyntheticDevelopment():void{throw new RegistrationKycException('FICTIONAL_LOCAL_NEVER_SYNTHETIC');}
    public function assertLocalProcessingAuthorized():void{if(!$this->allowed)throw new RegistrationKycException('FICTIONAL_LOCAL_DENIED');}
    public function localProfileApproved(string $type,string $profile):bool{return $this->profile&&$type==='national_id'&&$profile==='fictional-authorized-local';}
    public function ownedPendingIntake(int $user,string $intake):array{return $this->fixture->ownedPendingIntake($user,$intake);}
    public function notice(string $purpose):array{return $this->fixture->notice($purpose);}
    public function now():int{return $this->fixture->now();}
    public function ownedCapture(int $user,string $attempt,string $evidence):array{$v=$this->fixture->ownedCapture($user,$attempt,$evidence);$v['synthetic_only']=false;return $v;}
    public function requireReviewer(int $user):void{$this->fixture->requireReviewer($user);}
}
$checks=0;
function checkLocal(bool $v,string $label):void{global $checks;$checks++;if(!$v)throw new RuntimeException('FAIL '.$label);}
function rejectLocal(callable $work):void{try{$work();}catch(Throwable){checkLocal(true,'denial');return;}throw new RuntimeException('UNEXPECTED_LOCAL_ADMISSION');}
function localFixture():array{
    $b=new FictionalLocalAuthority();$s=new KycMemoryStore();$service=new RegistrationKycService($b,$s,180,false,null,true);$consents=[];
    foreach(RegistrationKycService::PURPOSES as $purpose){$n=$b->notice($purpose);$consents[$purpose]=['notice_version'=>$n['version'],'notice_sha256'=>$n['sha256'],'accepted'=>true];}
    $v=$service->begin(4,['intake_id'=>$b->fixture->context['intake_id'],'request_id'=>str_repeat('d',32),'consents'=>$consents]);
    $r=['attempt_id'=>$v['attempt_id'],'request_id'=>str_repeat('e',32),'challenge_nonce'=>$v['challenge_nonce'],'capture_evidence_id'=>str_repeat('c',32),'expected_version'=>1];
    return [$b,$s,$service,$v,$r];
}
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-advisory-protocol-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try{
    [$b,$s,$service,$view,$request]=localFixture();
    checkLocal($view['synthetic_only']===false&&!$view['biometric_verified']&&!$view['automatic_activation'],'advisory not mislabeled or verified');
    checkLocal($view['capture_guidance_only']&&!$view['liveness_assessed'],'gestures never PAD');
    checkLocal(count($view['capture_steps'])===4,'existing guidance sequence retained');
    rejectLocal(fn()=>$service->submitCapture(4,array_diff_key($request,['expected_version'=>1])));
    $calls=0;$job=null;
    $owned=static function():array{return ['synthetic_only'=>false,'original_document_sha256'=>hash('sha256','FICTIONAL ID PLACEHOLDER, NO FACE'),
        'document_bytes'=>'FICTIONAL ID PLACEHOLDER, NO FACE','selfie_bytes'=>'SYNTHETIC NON-BIOMETRIC CAPTURE PLACEHOLDER','portrait_box'=>[0,0,1,1]];};
    $worker=static function(array $j)use(&$calls,&$job):array{
        $calls++;$job=$j;return ['schema'=>'oroconnect.local-assessment.v1','job_id'=>$j['job_id'],'context_sha256'=>$j['context_sha256'],
            'document_sha256'=>$j['document_sha256'],'selfie_sha256'=>$j['selfie_sha256'],'engine'=>'opencv-yunet-sface',
            'model_hashes'=>['yunet'=>str_repeat('1',64),'sface'=>str_repeat('2',64)],'comparison'=>['metric'=>'cosine_similarity','value'=>0.1,'calibrated'=>false],
            'pad'=>['status'=>'not_performed','reason'=>'validated_pad_model_not_configured'],'biometric_verified'=>false,'automatic_activation'=>false,'registration_status'=>'pending','synthetic_only'=>false];
    };
    $guard=new LocalAiJobGuard($dir,fn()=>8192,fn()=>true);
    $a=new LocalKycAssessment($b,$s,$owned,$worker,$guard,false);
    $result=$a->assess(4,$request);
    checkLocal($result['comparison_recorded']&&$calls===1&&!$job['synthetic_only'],'bound processing mode and numerical protocol');
    checkLocal($result['state']==='manual_review_required'&&$result['registration_status']==='pending'&&!$result['automatic_activation']&&!$result['biometric_verified'],'no account authority');
    $status=$service->status(4,$request['attempt_id']);
    checkLocal($status['face_match_assessed']&&!$status['liveness_assessed']&&$status['face_match_score']===null,'truthful private advisory state');
    rejectLocal(fn()=>$a->assess(4,$request));checkLocal($calls===1,'no replay inference');
    foreach(['biometric_verified'=>true,'automatic_activation'=>true,'synthetic_only'=>true,'registration_status'=>'verified']as $key=>$value){
        $v=$worker($job);$v[$key]=$value;rejectLocal(fn()=>LocalKycAssessment::validateResult($v,$job));
    }
    foreach(['authority','profile','scope']as $failure){
        [$bb,$ss,$kk,$vv,$rr]=localFixture();
        if($failure==='authority')$bb->allowed=false;
        if($failure==='profile')$bb->profile=false;
        if($failure==='scope')$bb->fixture->context['synthetic_only']=true;
        rejectLocal(fn()=>$kk->status(4,$rr['attempt_id']));
    }
    rejectLocal(fn()=>new RegistrationKycService(new KycSyntheticBoundary(),new KycMemoryStore(),180,false,null,true));
    rejectLocal(fn()=>new RegistrationKycService($b,$s,180,true,null,true));
    $b->allowed=false;rejectLocal(fn()=>$a->cancel(4,$request['attempt_id']));
    rejectLocal(fn()=>new LocalKycCaptureOperations($service,$a,new RegistrationKycEvidenceEnvelope(str_repeat('x',32),'fixture'),fn()=>true,fn()=>null,fn()=>[],false));
    echo json_encode(['status'=>'PASS','checks'=>$checks,'fixtures'=>'FICTIONAL_PROTOCOL_DOUBLES_NO_BIOMETRICS','models_executed'=>0,'database_connections'=>0,'network_calls'=>0,'approval_enabled'=>false]),PHP_EOL;
}finally{if(is_file($dir.'/local-ai.job.lock'))unlink($dir.'/local-ai.job.lock');rmdir($dir);}

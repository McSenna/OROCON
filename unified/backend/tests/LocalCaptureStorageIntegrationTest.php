<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/support/KycSyntheticFixture.php';
require_once __DIR__.'/../services/local/LocalCaptureOwnership.php';
require_once __DIR__.'/../services/local/LocalPrivateCaptureStorage.php';
require_once __DIR__.'/../services/local/LocalOwnedEvidence.php';
require_once __DIR__.'/../services/local/LocalKycCaptureOperations.php';
$checks=0;
function ok(bool $v):void{global $checks;$checks++;if(!$v)throw new RuntimeException('LOCAL_CAPTURE_STORAGE_INTEGRATION_FAILED');}
function denied(callable $work):void{try{$work();}catch(Throwable){ok(true);return;}ok(false);}
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oro-capture-integration-'.bin2hex(random_bytes(8));
mkdir($root,0700);$root=realpath($root);mkdir($root.DIRECTORY_SEPARATOR.'evidence',0700);
$b=new KycSyntheticBoundary();$s=new KycMemoryStore();$service=new RegistrationKycService($b,$s);$consents=[];
foreach(RegistrationKycService::PURPOSES as $p){$n=$b->notice($p);$consents[$p]=['notice_version'=>$n['version'],'notice_sha256'=>$n['sha256'],'accepted'=>true];}
$start=$service->begin(4,['intake_id'=>$b->context['intake_id'],'request_id'=>str_repeat('d',32),'consents'=>$consents]);
$codec=new RegistrationKycEvidenceEnvelope(random_bytes(32),'SYNTHETIC-EPHEMERAL');
$owner=new LocalCaptureOwnership($s,$b,4);
$storage=new LocalPrivateCaptureStorage($root.DIRECTORY_SEPARATOR.'evidence',$codec,Closure::fromCallable($owner),fn()=>true,fileowner($root));
$normalized='SERVER NORMALIZED FICTIONAL NON-IDENTITY DOCUMENT';$photo='FICTIONAL CAPTURE BYTES; NO BIOMETRIC INFORMATION';
$document=new class($b->context,$normalized)implements RegistrationKycDocumentSource{
    public function __construct(private array $c,private string $bytes){}
    public function ownedDocument(int $user,string $intake,int $revision):array{
        if($user!==4||$intake!==$this->c['intake_id']||$revision!==1)throw new RuntimeException('TEST_DOCUMENT_OWNER');
        return ['user_id'=>4,'intake_id'=>$intake,'revision'=>1,'id_type'=>'national_id','profile_id'=>'synthetic-national-front',
            'evidence_id'=>$this->c['id_evidence_id'],'bytes'=>$this->bytes,'original_sha256'=>$this->c['id_evidence_sha256'],
            'sha256'=>hash('sha256',$this->bytes),'normalization'=>'server_upright_v1','synthetic_only'=>true,'side'=>'front'];
    }
};
$profiles=['synthetic-national-front'=>['id_type'=>'national_id','side'=>'front','synthetic_only'=>true,'layout_approved'=>true,'validation_sha256'=>str_repeat('1',64),'portrait_box'=>[0,0,1,1]]];
$inputs=new LocalOwnedEvidence($document,Closure::fromCallable([$storage,'read']),$codec,$profiles);
$calls=0;
$worker=function($job)use(&$calls,$normalized,$photo){
    $calls++;ok($job['document_sha256']===hash('sha256',$normalized)&&$job['selfie_sha256']===hash('sha256',$photo));
    return ['schema'=>'oroconnect.local-assessment.v1','job_id'=>$job['job_id'],'context_sha256'=>$job['context_sha256'],
        'document_sha256'=>$job['document_sha256'],'selfie_sha256'=>$job['selfie_sha256'],'engine'=>'opencv-yunet-sface',
        'model_hashes'=>['yunet'=>str_repeat('1',64),'sface'=>str_repeat('2',64)],'comparison'=>['metric'=>'cosine_similarity','value'=>0.1,'calibrated'=>false],
        'pad'=>['status'=>'not_performed','reason'=>'validated_pad_model_not_configured'],'biometric_verified'=>false,'automatic_activation'=>false,'registration_status'=>'pending','synthetic_only'=>true];
};
$guard=new LocalAiJobGuard($root,fn()=>4096,fn()=>true);
$assessment=new LocalKycAssessment($b,$s,Closure::fromCallable($inputs),$worker,$guard);
$ops=new LocalKycCaptureOperations($service,$assessment,$codec,fn($hash)=>$hash===hash('sha256',$photo),
    Closure::fromCallable([$storage,'persist']),fn()=>['bytes'=>$photo,'mime'=>'image/jpeg','hash'=>hash('sha256',$photo)]);
$fields=['attempt_id'=>$start['attempt_id'],'request_id'=>str_repeat('e',32),'challenge_nonce'=>$start['challenge_nonce'],'expected_version'=>'1'];
$files=['selfie'=>['name'=>'fixture.jpg','type'=>'image/jpeg','error'=>0,'size'=>strlen($photo),'tmp_name'=>'TEST_DOUBLE_NOT_AN_UPLOAD']];
try{
    $result=$ops->upload(4,$fields,$files,['CONTENT_LENGTH'=>'2000']);
    ok($result['comparison_recorded']===true&&$calls===1);
    ok($result['registration_status']==='pending'&&$result['automatic_activation']===false&&$result['biometric_verified']===false);
    $paths=glob($root.DIRECTORY_SEPARATOR.'evidence'.DIRECTORY_SEPARATOR.'*.gcm');ok(count($paths)===1);
    $saved=file_get_contents($paths[0]);ok(!str_contains($saved,$photo));
    denied(fn()=>$ops->upload(4,$fields,$files,['CONTENT_LENGTH'=>'2000']));ok($calls===1&&file_get_contents($paths[0])===$saved);
    $capture=$s->rows[$start['attempt_id']]['capture'];
    denied(fn()=>$storage->read(4,$start['attempt_id'],$capture['evidence_id']));
    ok($s->rows[$start['attempt_id']]['state']==='manual_review_required');
    echo json_encode(['status'=>'PASS','checks'=>$checks,'encrypted_files'=>'actual AES-GCM exclusive write/read on fictional bytes','workflow_store'=>'memory only; PDO NOT TESTED','inference'=>'explicit synthetic worker double; no model benchmark','live_network_calls'=>0]),PHP_EOL;
}finally{
    foreach(glob($root.DIRECTORY_SEPARATOR.'evidence'.DIRECTORY_SEPARATOR.'*.gcm')as $path)if(is_file($path)&&!is_link($path))unlink($path);
    rmdir($root.DIRECTORY_SEPARATOR.'evidence');$lock=$root.DIRECTORY_SEPARATOR.'local-ai.job.lock';if(is_file($lock)&&!is_link($lock))unlink($lock);rmdir($root);
}

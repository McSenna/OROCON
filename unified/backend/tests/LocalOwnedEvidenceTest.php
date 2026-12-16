<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/support/KycSyntheticFixture.php';
require_once __DIR__.'/../services/local/LocalOwnedEvidence.php';
$checks=0;
function ok(bool $v):void{global $checks;$checks++;if(!$v)throw new RuntimeException('LOCAL_EVIDENCE_TEST_FAILED');}
function denied(callable $f):void{try{$f();}catch(Throwable){ok(true);return;}ok(false);}
$b=new KycSyntheticBoundary();$context=$b->context;$id=str_repeat('d',32);$capture=$b->ownedCapture(4,$id,str_repeat('c',32));
$attempt=['user_id'=>4,'attempt_id'=>$id,'context'=>$context,'capture'=>$capture];
$doc=new class($context) implements RegistrationKycDocumentSource{
    public array $patch=[];
    public function __construct(private array $c){}
    public function ownedDocument(int $u,string $i,int $r):array{return array_replace(['user_id'=>4,'intake_id'=>$this->c['intake_id'],'revision'=>1,'id_type'=>'national_id','profile_id'=>'synthetic-national-front','evidence_id'=>$this->c['id_evidence_id'],'sha256'=>$this->c['id_evidence_sha256'],'synthetic_only'=>true,'normalization'=>'server_upright_v1','bytes'=>'FICTIONAL ID PLACEHOLDER, NO FACE','side'=>'front'],$this->patch);}
};
$codec=new RegistrationKycEvidenceEnvelope(random_bytes(32),'SYNTHETIC-EPHEMERAL');
$binding=['user_id'=>4,'intake_id'=>$context['intake_id'],'revision'=>1,'attempt_id'=>$id,'evidence_id'=>$capture['evidence_id'],'purpose'=>'liveness_reference'];
$envelope=$codec->seal('SYNTHETIC NON-BIOMETRIC CAPTURE PLACEHOLDER',$binding);
$profiles=['synthetic-national-front'=>['id_type'=>'national_id','side'=>'front','synthetic_only'=>true,'layout_approved'=>true,'validation_sha256'=>str_repeat('1',64),'portrait_box'=>[0,0,1,1]]];
$input=new LocalOwnedEvidence($doc,fn()=>$envelope,$codec,$profiles);
$out=$input(4,$attempt);ok($out['selfie_bytes']==='SYNTHETIC NON-BIOMETRIC CAPTURE PLACEHOLDER');ok($out['portrait_box']===[0,0,1,1]);
denied(fn()=>$input(5,$attempt));
foreach([['revision'=>2],['evidence_id'=>str_repeat('0',32)],['bytes'=>'CHANGED'],['synthetic_only'=>false],['normalization'=>'client_claim'],['side'=>'back']]as $patch){$doc->patch=$patch;denied(fn()=>$input(4,$attempt));}$doc->patch=[];
denied(fn()=>(new LocalOwnedEvidence($doc,fn()=>$envelope,$codec))(4,$attempt));
$changed=$attempt;$changed['capture']['sha256']=str_repeat('0',64);denied(fn()=>$input(4,$changed));
$wrong=$binding;$wrong['attempt_id']=str_repeat('0',32);$bad=$codec->seal('SYNTHETIC NON-BIOMETRIC CAPTURE PLACEHOLDER',$wrong);
denied(fn()=>(new LocalOwnedEvidence($doc,fn()=>$bad,$codec,$profiles))(4,$attempt));
// Genuine document normalization returns a PNG, whose digest differs from its
// sealed JPEG source. Both digests must survive without changing intake binding.
require_once __DIR__.'/../services/RegistrationDocumentImage.php';
$image=imagecreatetruecolor(24,16);imagefilledrectangle($image,0,0,23,15,imagecolorallocate($image,30,90,170));
ob_start();imagejpeg($image);$jpeg=ob_get_clean();imagedestroy($image);
$upright=RegistrationDocumentImage::upright($jpeg);ok(hash('sha256',$jpeg)!==hash('sha256',$upright));
$normalizedAttempt=$attempt;$normalizedAttempt['context']['id_evidence_sha256']=hash('sha256',$jpeg);
$doc->patch=['bytes'=>$upright,'sha256'=>hash('sha256',$upright),'original_sha256'=>hash('sha256',$jpeg)];
$out=$input(4,$normalizedAttempt);
ok($out['original_document_sha256']===hash('sha256',$jpeg)&&$out['normalized_document_sha256']===hash('sha256',$upright));
$doc->patch['original_sha256']=str_repeat('0',64);denied(fn()=>$input(4,$normalizedAttempt));
$doc->patch['original_sha256']=hash('sha256',$jpeg);$doc->patch['bytes'].='TAMPERED';denied(fn()=>$input(4,$normalizedAttempt));
$doc->patch['bytes']=$upright;$doc->patch['sha256']=hash('sha256',$jpeg);denied(fn()=>$input(4,$normalizedAttempt));
echo json_encode(['status'=>'PASS','checks'=>$checks,'encrypted_synthetic_bytes'=>true,'filesystem_storage'=>'NOT TESTED','network_calls'=>0,'database_connections'=>0]),PHP_EOL;

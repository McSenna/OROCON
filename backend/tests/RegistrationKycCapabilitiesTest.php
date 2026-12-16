<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/support/KycSyntheticFixture.php';
require_once __DIR__.'/../services/kyc/RegistrationKycPortrait.php';
require_once __DIR__.'/../services/kyc/RegistrationKycAssessment.php';
require_once __DIR__.'/../services/kyc/RegistrationKycEvidenceEnvelope.php';
$passed=0;$failed=[];
function verify(bool $ok,string $label):void{global $passed,$failed;if($ok)$passed++;else $failed[]=$label;}
function denied(string $reason,callable $work,string $label):void{
    try{$work();verify(false,$label);}catch(RegistrationKycException $e){verify($e->reason===$reason,$label);}
    catch(Throwable){verify(false,$label);}
}
// Generated in memory only. Deliberately cartoon shapes, NOT actual ID layouts.
function syntheticCard():string{
    $i=imagecreatetruecolor(800,500);$white=imagecolorallocate($i,255,255,255);$blue=imagecolorallocate($i,0,80,200);
    imagefill($i,0,0,$white);imagestring($i,5,220,25,'SYNTHETIC / NOT AN ID',$blue);
    foreach([40,600] as $x){imagefilledrectangle($i,$x,100,$x+159,299,$blue);imagefilledellipse($i,$x+80,160,60,60,$white);}
    ob_start();imagepng($i);$bytes=ob_get_clean();imagedestroy($i);return $bytes;
}
final class PortraitFixtureSource implements RegistrationKycPortraitSource{
    public array $data;public bool $allow=true;public bool $consented=true;
    public function __construct(){ $bytes=syntheticCard();$this->data=['user_id'=>4,'intake_id'=>str_repeat('a',32),
        'revision'=>1,'evidence_id'=>str_repeat('b',32),'synthetic_only'=>true,'bytes'=>$bytes,
        'sha256'=>hash('sha256',$bytes),'profile_id'=>'synthetic-national-front','id_type'=>'national_id']; }
    public function assertSyntheticDevelopment():void{if(!$this->allow)throw new RegistrationKycException('KYC_REAL_DATA_DISABLED',503);}
    public function authorizePortraitProcessing(int $userId,string $intakeId,int $revision):void{
        if(!$this->consented)throw new RegistrationKycException('KYC_PORTRAIT_CONSENT_REQUIRED',403);
    }
    public function ownedSyntheticId(int $userId,string $intakeId,int $revision):array{return $this->data;}
}
$source=new PortraitFixtureSource();$extract=new RegistrationKycPortrait($source);
$portrait=$extract->extract(4,str_repeat('a',32),1);
verify($portrait['width']===160&&$portrait['height']===200,'real GD crop dimensions');
verify(hash('sha256',$portrait['bytes'])===$portrait['sha256'],'derivative digest');
verify($portrait['source_sha256']===$source->data['sha256']&&$portrait['source_evidence_id']===$source->data['evidence_id'],'parent provenance');
verify($portrait['face_detected']===false&&$portrait['authentic_document_layout_validated']===false,'no detector/layout claim');
$decoded=imagecreatefromstring($portrait['bytes']);$pixel=imagecolorsforindex($decoded,imagecolorat($decoded,1,1));imagedestroy($decoded);
verify($pixel['blue']===200,'crop contains actual fixture portrait pixels');
$source->data['id_type']='drivers_license';$source->data['profile_id']='synthetic-driver-front';
verify($extract->extract(4,str_repeat('a',32),1)['crop_box']===[600,100,160,200],'distinct driver synthetic crop');
denied('KYC_PORTRAIT_DISABLED',fn()=>(new RegistrationKycPortrait())->extract(4,str_repeat('a',32),1),'default disabled');
foreach(['user_id'=>5,'intake_id'=>str_repeat('f',32),'revision'=>2,'synthetic_only'=>false] as $k=>$v){
    $s=new PortraitFixtureSource();$s->data[$k]=$v;
    denied('KYC_PORTRAIT_OWNERSHIP',fn()=>(new RegistrationKycPortrait($s))->extract(4,str_repeat('a',32),1),'owned portrait '.$k);
}
foreach(['postal_id','passport','physical-national-id'] as $type){$s=new PortraitFixtureSource();$s->data['id_type']=$type;
    denied('KYC_PORTRAIT_PROFILE_UNSUPPORTED',fn()=>(new RegistrationKycPortrait($s))->extract(4,str_repeat('a',32),1),'unapproved profile '.$type);}
$s=new PortraitFixtureSource();$s->data['bytes'].='tamper';
denied('KYC_PORTRAIT_DIGEST',fn()=>(new RegistrationKycPortrait($s))->extract(4,str_repeat('a',32),1),'evidence tamper');
$s=new PortraitFixtureSource();$s->data['bytes']='not an image';$s->data['sha256']=hash('sha256',$s->data['bytes']);
denied('KYC_PORTRAIT_IMAGE_INVALID',fn()=>(new RegistrationKycPortrait($s))->extract(4,str_repeat('a',32),1),'malformed image');
denied('KYC_PORTRAIT_CONTEXT',fn()=>$extract->extract(4,'../../id',1),'no client paths');
$s=new PortraitFixtureSource();$s->consented=false;
denied('KYC_PORTRAIT_CONSENT_REQUIRED',fn()=>(new RegistrationKycPortrait($s))->extract(4,str_repeat('a',32),1),'portrait processing requires server authorization');

final class AssessmentFixture implements RegistrationKycAssessmentBoundary{
    public KycSyntheticBoundary $base;public array $portrait;public bool $authorized=true;
    public function __construct(){ $this->base=new KycSyntheticBoundary();$s=new PortraitFixtureSource();
        $this->portrait=(new RegistrationKycPortrait($s))->extract(4,str_repeat('a',32),1);
        $this->base->context['id_evidence_sha256']=$this->portrait['source_sha256']; }
    public function assertSyntheticDevelopment():void{$this->base->assertSyntheticDevelopment();}
    public function ownedPendingIntake(int $u,string $i):array{return $this->base->ownedPendingIntake($u,$i);}
    public function notice(string $p):array{return $this->base->notice($p);}
    public function now():int{return $this->base->now();}
    public function ownedCapture(int $u,string $a,string $e):array{return $this->base->ownedCapture($u,$a,$e);}
    public function requireReviewer(int $u):void{$this->base->requireReviewer($u);}
    public function ownedPortrait(int $u,array $c):array{return $this->portrait;}
    public function authorizeProviderProcessing(int $u,array $c):void{if(!$this->authorized)throw new RegistrationKycException('KYC_PROVIDER_CONSENT_REQUIRED',403);}
}
/** Mocked transport values are fixtures, never a biometric accuracy result. */
final class ProviderFixture implements RegistrationKycProvider{
    public array $calls=[];public array $result;public array $detected=['FaceDetails'=>[['Confidence'=>99.0]]];
    public array $comparison=['FaceMatches'=>[['Similarity'=>98.0]],'UnmatchedFaces'=>[]];
    public bool $fail=false;public $during=null;
    public function __construct(string $bytes){$this->result=['SessionId'=>'12345678-1234-1234-1234-123456789abc',
        'Status'=>'SUCCEEDED','Confidence'=>99.0,'ReferenceImage'=>['Bytes'=>$bytes]];}
    public function create(string $token):array{$this->calls[]=['create',$token];if($this->fail)throw new RuntimeException('SECRET');return ['SessionId'=>$this->result['SessionId']];}
    public function results(string $s):array{$this->calls[]=['results',$s];if($this->during)($this->during)();if($this->fail)throw new RuntimeException('SECRET');return $this->result;}
    public function faces(string $bytes):array{$this->calls[]=['faces',hash('sha256',$bytes)];return $this->detected;}
    public function compare(string $a,string $b):array{$this->calls[]=['compare',hash('sha256',$a),hash('sha256',$b)];return $this->comparison;}
}
function setupAssessment():array{
    $b=new AssessmentFixture();$s=new KycMemoryStore();$f=new RegistrationKycService($b,$s);$acks=[];
    foreach(RegistrationKycService::PURPOSES as $purpose){$n=$b->notice($purpose);$acks[$purpose]=['notice_version'=>$n['version'],'notice_sha256'=>$n['sha256'],'accepted'=>true];}
    $start=$f->begin(4,['intake_id'=>str_repeat('a',32),'request_id'=>str_repeat('d',32),'consents'=>$acks]);
    $p=new ProviderFixture($b->portrait['bytes']);return [$b,$s,$p,new RegistrationKycAssessment($b,$s,$p),$start['attempt_id']];
}
denied('KYC_PROVIDER_INTEGRATION_DISABLED',fn()=>(new RegistrationKycAssessment())->start(4,str_repeat('a',32)),'no default provider calls');
denied('KYC_PROVIDER_SDK_UNAVAILABLE',fn()=>AwsRekognitionKycProvider::forApprovedServerDeployment('us-east-1'),'SDK unavailable offline; no credentials/network');
[$b,$s,$p,$a,$id]=setupAssessment();$start=$a->start(4,$id);
verify($start['state']==='provider_capture_pending'&&$start['provider_session_id']===$p->result['SessionId'],'server session bound to attempt');
verify($s->rows[$id]['nonce_sha256']===null,'foundation challenge cannot bypass provider session');
denied('KYC_PROVIDER_ATTEMPT_CONSUMED',fn()=>$a->start(4,$id),'no duplicate provider dispatch');
$view=$a->assess(4,$id);verify($view['state']==='manual_review_required'&&$view['reason']==='KYC_POLICY_UNVALIDATED_OR_COMPARISON_UNCERTAIN','valid mocked API response still manual');
verify($view['automatic_activation']===false&&$view['biometric_verified']===false&&$view['registration_status']==='pending','no synthetic activation');
verify(count($p->calls)===5,'one create, results, two detectors and comparison');
verify(array_intersect(['bytes','provider_session_id','assessment','liveness_confidence','face_similarity'],array_keys($view))===[],'no scores/private evidence disclosed');
verify($s->rows[$id]['assessment']['face_similarity']===98.0,'mock response recorded privately without invention');
denied('KYC_PROVIDER_ATTEMPT_CONSUMED',fn()=>$a->assess(4,$id),'result consumed once');
verify(count($p->calls)===5,'replay performs no provider calls');
foreach(['cross_owner','denied_consent','expired','real_data','stale_revision','notice_rotation'] as $case){
    [$b,$s,$p,$a,$id]=setupAssessment();$owner=4;$reason='';
    if($case==='cross_owner'){$owner=5;$reason='KYC_ATTEMPT_NOT_FOUND';}
    if($case==='denied_consent'){$b->authorized=false;$reason='KYC_PROVIDER_CONSENT_REQUIRED';}
    if($case==='expired'){$b->base->time+=180;$reason='KYC_CHALLENGE_EXPIRED';}
    if($case==='real_data'){$b->base->allow=false;$reason='KYC_REAL_DATA_DISABLED';}
    if($case==='stale_revision'){$b->base->context['revision']++;$reason='KYC_STALE_INTAKE';}
    if($case==='notice_rotation'){$b->base->noticeOverrides['facial_capture']=['version'=>'rotated','sha256'=>str_repeat('f',64)];$reason='KYC_NOTICE_CHANGED';}
    denied($reason,fn()=>$a->start($owner,$id),'pre-dispatch '.$case);verify($p->calls===[],'no disclosure on '.$case);
}
foreach(['wrong_session','not_completed','score_string','score_nan','score_high','no_image','bad_image','many_faces','no_face','no_match','many_matches','unmatched','similarity_string','transport_failure','late','changed_revision','changed_consent','portrait_wrong_owner','portrait_tampered'] as $case){
    [$b,$s,$p,$a,$id]=setupAssessment();$a->start(4,$id);
    switch($case){
        case 'wrong_session':$p->result['SessionId']='xxxxxxxx';break;
        case 'not_completed':$p->result['Status']='IN_PROGRESS';break;
        case 'score_string':$p->result['Confidence']='99';break;
        case 'score_nan':$p->result['Confidence']=NAN;break;
        case 'score_high':$p->result['Confidence']=101;break;
        case 'no_image':unset($p->result['ReferenceImage']);break;
        case 'bad_image':$p->result['ReferenceImage']['Bytes']='not image';break;
        case 'many_faces':$p->detected['FaceDetails'][]=['Confidence'=>99];break;
        case 'no_face':$p->detected['FaceDetails']=[];break;
        case 'no_match':$p->comparison['FaceMatches']=[];break;
        case 'many_matches':$p->comparison['FaceMatches'][]=['Similarity'=>98];break;
        case 'unmatched':$p->comparison['UnmatchedFaces']=[[]];break;
        case 'similarity_string':$p->comparison['FaceMatches'][0]['Similarity']='98';break;
        case 'transport_failure':$p->fail=true;break;
        case 'late':$p->during=function()use($b){$b->base->time+=180;};break;
        case 'changed_revision':$p->during=function()use($b){$b->base->context['revision']++;};break;
        case 'changed_consent':$p->during=function()use($b){$b->base->noticeOverrides['facial_capture']=['version'=>'rotated','sha256'=>str_repeat('f',64)];};break;
        case 'portrait_wrong_owner':$b->portrait['source_evidence_id']=str_repeat('e',32);break;
        case 'portrait_tampered':$b->portrait['bytes'].='tamper';break;
    }
    $v=$a->assess(4,$id);verify($v['state']==='manual_review_required'&&$v['reason']!=='KYC_POLICY_UNVALIDATED_OR_COMPARISON_UNCERTAIN','fail closed '.$case);
    verify($v['automatic_activation']===false&&!isset($s->rows[$id]['assessment']),'no assessment accepted '.$case);
    verify(!str_contains(json_encode($v),'SECRET'),'safe errors '.$case);
    if(in_array($case,['late','changed_revision','changed_consent'],true))
        verify(count(array_filter($p->calls,fn($call)=>in_array($call[0],['faces','compare'],true)))===0,'no further image disclosure after '.$case);
}
[$b,$s,$p,$a,$id]=setupAssessment();$p->fail=true;$v=$a->start(4,$id);
verify($v['state']==='manual_review_required','unknown create dispatch terminal');
denied('KYC_PROVIDER_ATTEMPT_CONSUMED',fn()=>$a->start(4,$id),'unknown create not retried');
[$b,$s,$p,$a,$id]=setupAssessment();$s->fault='commit';
denied('KYC_STORAGE_UNCONFIRMED',fn()=>$a->start(4,$id),'reserve commit fault');verify($p->calls===[],'reserve failure prevents network');
[$b,$s,$p,$a,$id]=setupAssessment();$s->fault='cas';
denied('KYC_STALE_ATTEMPT',fn()=>$a->start(4,$id),'CAS before dispatch');verify($p->calls===[],'CAS prevents dispatch');
$binding=['user_id'=>4,'intake_id'=>str_repeat('a',32),'revision'=>1,'attempt_id'=>str_repeat('b',32),
    'evidence_id'=>str_repeat('c',32),'purpose'=>'id_portrait'];
$key=random_bytes(32);$codec=new RegistrationKycEvidenceEnvelope($key,'synthetic-test-key');$plain=syntheticCard();
$sealed=$codec->seal($plain,$binding);verify($codec->open($sealed,$binding)===$plain,'actual authenticated encryption roundtrip');
verify($sealed!==$codec->seal($plain,$binding),'independent random nonces');
verify(!str_contains($sealed,'SYNTHETIC / NOT AN ID'),'no raw plaintext in envelope');
foreach(['user_id'=>5,'revision'=>2,'intake_id'=>str_repeat('e',32),'attempt_id'=>str_repeat('e',32),
    'evidence_id'=>str_repeat('e',32),'purpose'=>'liveness_reference'] as $k=>$value){$wrong=$binding;$wrong[$k]=$value;
    denied('KYC_EVIDENCE_AUTHENTICATION_FAILED',fn()=>$codec->open($sealed,$wrong),'ciphertext cross-binding '.$k);}
denied('KYC_EVIDENCE_AUTHENTICATION_FAILED',fn()=>(new RegistrationKycEvidenceEnvelope(random_bytes(32),'synthetic-test-key'))->open($sealed,$binding),'wrong encryption key');
foreach(['nonce','tag','ciphertext'] as $field){$bad=json_decode($sealed,true);$data=base64_decode($bad[$field]);$data[0]=chr(ord($data[0])^1);$bad[$field]=base64_encode($data);
    denied('KYC_EVIDENCE_AUTHENTICATION_FAILED',fn()=>$codec->open(json_encode($bad),$binding),'tampered '.$field);}
denied('KYC_EVIDENCE_SIZE',fn()=>$codec->seal(str_repeat('x',4000001),$binding),'envelope size bound');
denied('KYC_EVIDENCE_KEY_UNAVAILABLE',fn()=>new RegistrationKycEvidenceEnvelope('short','key'),'invalid key');
echo json_encode(['suite'=>'KYC_CAPABILITIES_SYNTHETIC_ONLY','passed'=>$passed,'failed'=>count($failed),'failures'=>$failed,
    'real_provider_calls'=>0,'real_biometric_accuracy'=>'NOT_TESTED','database_connections'=>0],JSON_PRETTY_PRINT).PHP_EOL;
exit($failed?1:0);

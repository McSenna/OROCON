<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../services/kyc/RegistrationGenuineRuntime.php';
require_once __DIR__.'/../services/kyc/RegistrationTrialParticipant.php';
require_once __DIR__.'/../services/RegistrationApprovedDocumentParser.php';
require_once __DIR__.'/../services/RegistrationEvidenceMerge.php';
require_once __DIR__.'/../services/RegistrationDocumentImage.php';
require_once __DIR__.'/../services/RegistrationSmtpTransport.php';
require_once __DIR__.'/../config/RegistrationHttpAdmission.php';
$checks=0;$check=function(bool $v,string $name='')use(&$checks):void{$checks++;if(!$v)throw new RuntimeException('Synthetic assertion: '.$name);};
$denied=function(callable $f,string $name='')use($check):void{$stop=false;try{$f();}catch(Throwable){$stop=true;}$check($stop,$name);};
$now=time();$base=['version'=>'fictional-policy-v1','approved_by'=>'FICTIONAL TEST ONLY','approval_reference'=>'SYNTHETIC NOT AUTHORIZATION'];
$a=[];foreach(RegistrationRuntimeConfiguration::ARTIFACTS as $k){$a[$k]=$base;$a['pins'][$k]=hash('sha256','FICTIONAL '.$k);}
$a['trial']+=['scope'=>'genuine-development','production_activation_enabled'=>false,'genuine_calls_authorized'=>true,
    'issued_at'=>$now-1,'expires_at'=>$now+600,'participant_email_sha256'=>[hash('sha256','fictional@fixture.invalid')],
    'max_provider_operations'=>2,'max_otp_deliveries'=>1,'reviewer_user_ids'=>[1],'operator_email_sha256'=>[hash('sha256','admin@fixture.invalid')],'aws_region'=>'ap-northeast-1','aws_account_id'=>'123456789012',
    'aws_native_role_arn'=>'arn:aws:iam::123456789012:role/FICTIONAL-NOT-DEPLOYED','api_origin'=>'https://registration-lab.school.edu.ph'];
foreach(['upload_ocr','registration_submission','facial_capture','facial_processing']as $k)$a['notices']['purposes'][$k]=['version'=>'fictional-notice-v1','body'=>'SYNTHETIC TEST NOTICE NOT LEGAL TEXT','sha256'=>hash('sha256','SYNTHETIC TEST NOTICE NOT LEGAL TEXT')];
$variant=['id_type'=>'national_id','sides'=>['front','back'],'side'=>'front','layout_approved'=>true,'quality_calibrated'=>true,'synthetic_only'=>false,'validation_sha256'=>hash('sha256','fictional-layout'),
    'ocr_sides'=>['front'=>['markers'=>['FICTIONAL NOT AN ISSUED ID'],'labels'=>['Given'=>'first_name','Surname'=>'last_name','Born'=>'birthdate','Identifier'=>'id_number'],'date_format'=>'d/m/Y'],
                 'back'=>['markers'=>['FICTIONAL REVERSE'],'labels'=>['Residence'=>'address'],'date_format'=>'d/m/Y']]];
require_once __DIR__.'/../services/DocumentImageQuality.php';
$variant['image_quality']=array_replace(DocumentImageQuality::developmentPolicy(),['calibrated'=>true,'calibration_sha256'=>hash('sha256','FICTIONAL NOT CALIBRATION')]);
$variant['image_quality']['frame_rules']=['require_boundary'=>true,'min_margin_fraction'=>.02,'min_area_fraction'=>.1,
    'max_clipped_component_fraction'=>.95,'min_edge_density'=>.001,'orientation'=>'landscape'];
$variant['image_quality']['perspective_rules']=['require_four_corners'=>true,'reject_clipped_edges'=>true,'max_perspective_ratio'=>2,
    'min_corner_angle'=>40,'max_skew_degrees'=>20]; // FICTIONAL TEST PARAMETERS, not approved card calibration.
$a['profiles']['variants']=['fictional-test-layout'=>$variant];
$a['sources']+=['transport'=>'private-inbox-v1','automated_processor_authorized'=>true,'request_ttl_seconds'=>120,'expires_at'=>$now+600,
    'issuers'=>['fictional-authority'=>['approved'=>true,'verification_key_file'=>'C:/unavailable-fictional.key','approval_sha256'=>str_repeat('e',64)]]];
$a['calibration']+=['approved'=>true,'aws_region'=>'ap-northeast-1','liveness_threshold'=>95,'face_threshold'=>95]; // TEST VALUES, NOT CALIBRATION.
foreach(['source_images','portrait','biometric_result','consent','audit','backup']as $k)$a['retention']['categories'][$k]=['trigger'=>'FICTIONAL TEST END','duration_seconds'=>60]; // NOT A RETENTION RECOMMENDATION.
$a['retention']['provider_storage']=['contract'=>'aws-inline-liveness.v1','approved'=>true,'mode'=>'inline-only','audit_images_limit'=>0,
    'output_bucket'=>null,'face_collection'=>null,'terms_sha256'=>hash('sha256','FICTIONAL TERMS NOT AUTHORIZATION'),
    'approval_reference'=>'SYNTHETIC CONFIGURATION TEST ONLY','expires_at'=>$now+600];
RegistrationRuntimeConfiguration::validate($a,$now);$check(true,'pure validation only');
foreach(['trial','notices','profiles','retention','calibration','sources']as $k){$v=$a;unset($v[$k]['approved_by']);$denied(fn()=>RegistrationRuntimeConfiguration::validate($v,$now),'named approval needed');}
foreach(['production_activation_enabled'=>true,'scope'=>'production','genuine_calls_authorized'=>false,'expires_at'=>$now,'issued_at'=>$now+1,
         'max_provider_operations'=>0,'max_otp_deliveries'=>0,'participant_email_sha256'=>[],'aws_region'=>'ap-southeast-1',
         'aws_account_id'=>'bad','aws_native_role_arn'=>'arn:aws:iam::999999999999:role/test']as $k=>$bad){$v=$a;$v['trial'][$k]=$bad;$denied(fn()=>RegistrationRuntimeConfiguration::validate($v,$now),$k);}
foreach(['http://registration-lab.school.edu.ph','https://oroconnect.tech','https://foo.oroconnect.tech','https://user:password@registration-lab.school.edu.ph','https://registration-lab.school.edu.ph/path','https://127.0.0.1','https://lab.invalid']as $bad){$v=$a;$v['trial']['api_origin']=$bad;$denied(fn()=>RegistrationRuntimeConfiguration::validate($v,$now),'origin');}
$v=$a;$v['notices']['purposes']['facial_processing']['body']='tampered';$denied(fn()=>RegistrationRuntimeConfiguration::validate($v,$now),'notice digest');
$v=$a;$v['profiles']['variants']['fictional-test-layout']['id_type']='passport';$denied(fn()=>RegistrationRuntimeConfiguration::validate($v,$now),'unsupported ID');
$v=$a;$v['calibration']['face_threshold']=NAN;$denied(fn()=>RegistrationRuntimeConfiguration::validate($v,$now),'nonfinite threshold');
$v=$a;unset($v['retention']['categories']['backup']);$denied(fn()=>RegistrationRuntimeConfiguration::validate($v,$now),'missing retention');
$v=$a;$v['trial']['reviewer_user_ids']=[];$denied(fn()=>RegistrationRuntimeConfiguration::validate($v,$now),'manual fallback authority required');
foreach(['transport'=>'unknown','automated_processor_authorized'=>false,'request_ttl_seconds'=>0,'expires_at'=>$now,'issuers'=>[]]as $k=>$bad){$v=$a;$v['sources'][$k]=$bad;$denied(fn()=>RegistrationRuntimeConfiguration::validate($v,$now),'source preflight '.$k);}
$v=$a;unset($v['profiles']['variants']['fictional-test-layout']['image_quality']);$denied(fn()=>RegistrationRuntimeConfiguration::validate($v,$now),'quality Boolean cannot replace calibrated detector profile');
$v=$a;$v['trial']['operator_email_sha256']=[];$denied(fn()=>RegistrationRuntimeConfiguration::validate($v,$now),'operator and participant are separate');
$old=getenv('OROCONNECT_GENUINE_TRIAL_ENABLED');putenv('OROCONNECT_GENUINE_TRIAL_ENABLED');
$denied(fn()=>RegistrationRuntimeConfiguration::load(['environment'=>'genuine-development','production_enabled'=>false,'provider_dispatch_enabled'=>true]),'default disabled before files/SDK');
$old===false?putenv('OROCONNECT_GENUINE_TRIAL_ENABLED'):putenv('OROCONNECT_GENUINE_TRIAL_ENABLED='.$old);
$policy=RegistrationRuntimeConfiguration::policy($a);$check((new IntakeAutomaticApprovalPolicy($policy))->mode()==='genuine','genuine code mode exists');
$check($policy['eligibility_sha256']===$a['pins']['sources']&&$policy['eligibility_version']===$a['sources']['version'],'same eligibility policy binding');
$httpConfig=['environment'=>'genuine-development','production_enabled'=>false,'backend_sapi'=>'apache2handler','backend_port'=>443,'db_name'=>'FICTIONAL'];
$http=['HTTP_HOST'=>'registration-lab.school.edu.ph','HTTPS'=>'on','SERVER_PORT'=>'443','REMOTE_ADDR'=>'192.0.2.1',
    'OROCONNECT_GENUINE_VHOST'=>hash('sha256','oroconnect-genuine-development:FICTIONAL:'.$a['trial']['api_origin'])];
$check(RegistrationHttpAdmission::admitted($httpConfig,$http,'apache2handler',$a),'reviewed isolated HTTPS vhost');
foreach(['HTTP_HOST'=>'oroconnect.tech','HTTPS'=>'off','SERVER_PORT'=>'80','OROCONNECT_GENUINE_VHOST'=>'bad','HTTP_X_FORWARDED_PROTO'=>'https']as $k=>$v)$check(!RegistrationHttpAdmission::admitted($httpConfig,array_replace($http,[$k=>$v]),'apache2handler',$a),'HTTP rejection '.$k);
$bad=$http;unset($bad['OROCONNECT_GENUINE_VHOST']);$bad['HTTP_OROCONNECT_GENUINE_VHOST']=$http['OROCONNECT_GENUINE_VHOST'];$check(!RegistrationHttpAdmission::admitted($httpConfig,$bad,'apache2handler',$a),'header cannot forge server marker');

$parser=new RegistrationApprovedDocumentParser($a['profiles']['variants']);$id=str_repeat('a',32);
$r=$parser->parse("FICTIONAL NOT AN ISSUED ID\nGiven: 李\nSurname: SAMPLE\nBorn: 03/04/1990\nIdentifier: 1234567890123456",'fictional-test-layout','national_id',$id,'front');
$check($r['fields']['first_name']['value']==='李','single Unicode name');$check($r['fields']['birthdate']['value']==='1990-04-03','explicit date order');
$check($r['fields']['middle_name']['quality']==='missing','no invented middle name');
$check($r['fields']['first_name']['source']['evidence_id']===$id&&$r['fields']['first_name']['source']['side']==='front','provenance');
$r2=$parser->parse("FICTIONAL NOT AN ISSUED ID\nGiven: A\nGiven: B\nBorn: 31/02/1990",'fictional-test-layout','national_id',$id,'front');
$check($r2['fields']['first_name']['quality']==='ambiguous'&&$r2['fields']['birthdate']['quality']==='ambiguous','conflict/invalid date');
foreach([['unapproved','national_id','front'],['fictional-test-layout','passport','front'],['fictional-test-layout','national_id','missing']]as [$p,$t,$s])$denied(fn()=>$parser->profile($p,$t,$s),'profile admission');
$denied(fn()=>$parser->parse('Wrong layout','fictional-test-layout','national_id',$id,'front'),'missing marker');
$denied(fn()=>$parser->parse("FICTIONAL NOT AN ISSUED ID\n\xff",'fictional-test-layout','national_id',$id,'front'),'invalid UTF8');
$denied(fn()=>$parser->parse(str_repeat('A',1048577),'fictional-test-layout','national_id',$id,'front'),'output bound');
$row=fn($fields,$side,$eid)=>['observed_fields_json'=>json_encode($fields),'issues_json'=>'[]','side'=>$side,'public_id'=>$eid,'extraction_id'=>$eid];
$back=$r['fields'];foreach($back as &$f){$f['value']=null;$f['quality']='missing';$f['source']['side']='back';$f['source']['evidence_id']=str_repeat('b',32);}unset($f);
$back['address']['value']='FICTIONAL STREET';$back['address']['quality']='observed';
$merged=RegistrationEvidenceMerge::combine([$row($r['fields'],'front',$id),$row($back,'back',str_repeat('b',32))],['front','back']);
$check($merged['merged_fields']['address']['value']==='FICTIONAL STREET'&&$merged['merged_fields']['address']['source']['side']==='back','back provenance');
$back['first_name']['value']='OTHER';$back['first_name']['quality']='observed';
$m=RegistrationEvidenceMerge::combine([$row($r['fields'],'front',$id),$row($back,'back',str_repeat('b',32))],['front','back']);
$check($m['merged_fields']['first_name']['quality']==='ambiguous'&&$m['merged_fields']['first_name']['value']===null,'cross-side conflict');
$denied(fn()=>RegistrationEvidenceMerge::combine([$row($back,'back',$id)],['front','back']),'required side missing');

$key=str_repeat('K',32);$grantData=['purpose'=>'registration-development','trial_sha256'=>$a['pins']['trial'],'expires_at'=>$now+100,'email_sha256'=>$a['trial']['participant_email_sha256'][0],'nonce'=>str_repeat('a',32)];
$grant=fn($v)=>rtrim(strtr(base64_encode(json_encode($v)),'+/','-_'),'=');$p=$grant($grantData);$token=$p.'.'.hash_hmac('sha256',$p,$key);
$check(RegistrationTrialParticipant::verify($token,$key,$a,$now)===$grantData['email_sha256'],'authorized participant');
$issued=RegistrationTrialParticipant::issue($grantData['email_sha256'],$key,$a,$now+100,$now);$check(RegistrationTrialParticipant::verify($issued,$key,$a,$now)===$grantData['email_sha256'],'server issuance');
$denied(fn()=>RegistrationTrialParticipant::issue(hash('sha256','other@fixture.invalid'),$key,$a,$now+100,$now),'no unapproved participant issuance');
$denied(fn()=>RegistrationTrialParticipant::verify($token,str_repeat('X',32),$a,$now),'wrong key');
$denied(fn()=>RegistrationTrialParticipant::verify($token,$key,$a,$now+101),'expired grant');
$v=$grantData;$v['email_sha256']=hash('sha256','other@fixture.invalid');$p=$grant($v);$denied(fn()=>RegistrationTrialParticipant::verify($p.'.'.hash_hmac('sha256',$p,$key),$key,$a,$now),'wrong participant');

$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-registration-unit-'.bin2hex(random_bytes(8));
if(!mkdir($dir,0700))throw new RuntimeException('Exclusive fixture required');$owned=[];
$write=function(string $name,string $value)use($dir,&$owned):string{$p=$dir.DIRECTORY_SEPARATOR.$name;$f=fopen($p,'xb');if(!$f)throw new RuntimeException('Exclusive test file required');fwrite($f,$value);fclose($f);chmod($p,0600);$owned[]=$p;return $p;};
try{
    $quota=new RegistrationTrialQuota($dir,$a);$quota->reserve('provider','createFaceLivenessSession');$quota->reserve('provider','getFaceLivenessSessionResults');$check(true,'two durable reservations');
    $owned[]=$dir.DIRECTORY_SEPARATOR.$a['pins']['trial'].'.json';$denied(fn()=>$quota->reserve('provider','compareFaces'),'quota cannot extend');
    $state=json_decode(file_get_contents(end($owned)),true);$check($state['provider']===2&&count($state['reservations'])===2,'counter persisted');
    $quota->reserve('otp','sendRegistrationOtp');$denied(fn()=>$quota->reserve('otp','sendRegistrationOtp'),'OTP separate bounded quota');
    file_put_contents(end($owned),'');$denied(fn()=>$quota->reserve('provider','detectFaces'),'empty uncertain counter not reset');
    $verification=$write('verification.key',$key);$context=['intake_id'=>$id,'user_id'=>4,'revision'=>1,'id_type'=>'national_id','profile_id'=>'fictional-test-layout','id_evidence_id'=>str_repeat('c',32),'id_evidence_sha256'=>str_repeat('d',64)];
    $facts=$context+['synthetic_only'=>false,'verified_at'=>$now-1,'expires_at'=>$now+100,'eligibility_version'=>$a['sources']['version'],'document_authenticity_passed'=>true,'eligibility_policy_passed'=>false,'fraud_review_clear'=>true];
    $facts+=['source_approval_sha256'=>str_repeat('e',64),'policy_sha256'=>$a['pins']['sources']];
    $payload=TrustedFactEnvelope::json($facts);$attestation=$write($id.'.json',TrustedFactEnvelope::json(['issuer'=>'fictional-authority','payload'=>$payload,'hmac_sha256'=>hash_hmac('sha256',$payload,$key)]));
    $sources=array_replace($a['sources'],['issuers'=>['fictional-authority'=>['approved'=>true,'verification_key_file'=>$verification,'approval_sha256'=>str_repeat('e',64)]]]);
    $resolver=new RegistrationTrustedIdentityFacts($dir,$sources,$a['pins']['sources']);$result=$resolver->resolve($context,$now);
    $check($result['eligibility_policy_passed']===false,'negative authority facts never converted to pass');
    $check($result['eligibility_sha256']===$a['pins']['sources'],'policy vs per-intake receipt distinct');
    $bad=$context;$bad['user_id']=5;$denied(fn()=>$resolver->resolve($bad,$now),'cross-account evidence');
    $denied(fn()=>$resolver->resolve($context,$now+101),'expired authority evidence');
    $e=json_decode(file_get_contents($attestation),true);$e['payload'].=' ';file_put_contents($attestation,json_encode($e));$denied(fn()=>$resolver->resolve($context,$now),'tamper');
    $image=imagecreatetruecolor(200,100);imagefilledrectangle($image,0,0,100,100,imagecolorallocate($image,255,0,0));ob_start();imagejpeg($image);$jpeg=ob_get_clean();imagedestroy($image);
    $check(RegistrationDocumentImage::orientation($jpeg)===1,'no EXIF orientation');
    for($o=1;$o<=8;$o++){$tiff='II'.pack('vVv',42,8,1).pack('vvVv',0x112,3,1,$o)."\0\0".pack('V',0);$exif="Exif\0\0".$tiff;$with=substr($jpeg,0,2)."\xff\xe1".pack('n',strlen($exif)+2).$exif.substr($jpeg,2);
        $check(RegistrationDocumentImage::orientation($with)===$o,'orientation tag');$normal=RegistrationDocumentImage::upright($with);$size=getimagesizefromstring($normal);$check($size[0]===($o>=5?100:200)&&$size[1]===($o>=5?200:100),'upright rotation dimensions');}
    $denied(fn()=>RegistrationDocumentImage::upright('NOT AN IMAGE'),'malformed image');
    $denied(fn()=>RegistrationDocumentImage::orientation("\xff\xd8\xff\xe1\xff\xffbad"),'truncated EXIF');
    $smtp=['enabled'=>true,'host'=>'smtp.mail.school.edu.ph','port'=>587,'encryption'=>'starttls','from'=>'fixture@school.edu.ph','username'=>'fictional','password_file'=>$verification,'authorization_sha256'=>str_repeat('f',64)];
    RegistrationSmtpTransport::validate($smtp);$check(true,'encrypted SMTP configuration');
    $fake=new class {public array $seen=[];public bool $called=false;
        public $Host,$Port,$SMTPAuth,$Username,$Password,$SMTPSecure,$SMTPAutoTLS,$SMTPOptions,$SMTPDebug,$Timeout,$Timelimit,$CharSet,$Subject,$Body;
        public function isSMTP():void{}public function setFrom($a,$b):void{}public function addAddress($to):void{}public function isHTML($v):void{}public function send():bool{$this->called=true;return true;}};
    $permitted=0;$mail=new RegistrationSmtpTransport($smtp,function()use(&$permitted){$permitted++;},fn()=>$fake);
    $check($mail->deliver('fictional@fixture.invalid','123456')&&$permitted===1&&$fake->called,'injected offline SMTP adapter');
    $check($fake->SMTPOptions['ssl']===['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false]&&$fake->SMTPDebug===0,'TLS and no SMTP debug');
    $check(!$mail->deliver("fictional@fixture.invalid\r\nBcc:bad",'123456'),'header injection refused');
    $blockedMail=new RegistrationSmtpTransport($smtp,static function(){throw new RuntimeException('PRIVATE SECRET');},fn()=>$fake);$check(!$blockedMail->deliver('fictional@fixture.invalid','123456'),'quota failure cannot dispatch');
    $smtp['port']=25;$denied(fn()=>RegistrationSmtpTransport::validate($smtp),'plaintext SMTP refused');
}finally{foreach(array_unique($owned)as $file)if(is_file($file)&&!is_link($file))unlink($file);rmdir($dir);}
echo json_encode(['status'=>'PASS','checks'=>$checks,'synthetic_only'=>true,'actual_provider_calls'=>0,'actual_mail_calls'=>0,'database_connections'=>0,'genuine_acceptance'=>'NOT TESTED']),PHP_EOL;

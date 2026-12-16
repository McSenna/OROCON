<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||extension_loaded('pdo_mysql'))exit(78);
require_once __DIR__.'/../services/RegistrationManualPhotoPolicy.php';
require_once __DIR__.'/../services/RegistrationManualPhoto.php';
$n=0;$now=time();
$check=function(bool $v)use(&$n){if(!$v)throw new RuntimeException('MANUAL_PHOTO_POLICY_TEST_FAILED');$n++;};
$deny=function(Closure $f)use($check){try{$f();}catch(Throwable){$check(true);return;}throw new RuntimeException('EXPECTED_MANUAL_PHOTO_DENIAL');};
$body='FICTIONAL manual photo notice';
$p=['schema'=>'oroconnect.manual-registration-photo.v1','enabled'=>true,'required'=>true,'automated_processing'=>false,'manual_review_only'=>true,'synthetic_only'=>true,'effective_at'=>$now-1,'expires_at'=>$now+300,'notice_version'=>'UNIT-NOT-APPROVED','notice_body'=>$body,'notice_sha256'=>hash('sha256',$body),'approval_reference'=>'INERT UNIT TEST ONLY'];
$c=['environment'=>'isolated-development','production_enabled'=>false,'provider_dispatch_enabled'=>false,'db_port'=>33975,'mail_transport'=>'fake','registration_manual_photo'=>$p];
$check(RegistrationManualPhotoPolicy::inspect($c,$now)===$p);
$check(RegistrationManualPhotoPolicy::inspect([],$now)===null);
foreach(['automated_processing'=>true,'manual_review_only'=>false,'synthetic_only'=>false,'effective_at'=>$now+1,'expires_at'=>$now,'notice_body'=>'changed','notice_sha256'=>str_repeat('a',64),'required'=>false]as $k=>$v){$bad=$c;$bad['registration_manual_photo'][$k]=$v;$deny(fn()=>RegistrationManualPhotoPolicy::inspect($bad,$now));}
foreach(['environment'=>'official-release','production_enabled'=>true,'provider_dispatch_enabled'=>true,'db_port'=>3306,'mail_transport'=>'smtp']as $k=>$v){$bad=$c;$bad[$k]=$v;$deny(fn()=>RegistrationManualPhotoPolicy::inspect($bad,$now));}
$production=['environment'=>'official-release','release_scope'=>'basic-ocr-manual-registration','manual_photo_processing_authorized'=>true,'registration_manual_photo'=>$p+['approved_by'=>'INERT UNIT ROLE','retention_reference'=>'INERT retention','access_reference'=>'INERT access']];$production['registration_manual_photo']['synthetic_only']=false;
$check(RegistrationManualPhotoPolicy::inspect($production,$now)['synthetic_only']===false);
foreach(['approved_by','retention_reference','access_reference']as $k){$bad=$production;unset($bad['registration_manual_photo'][$k]);$deny(fn()=>RegistrationManualPhotoPolicy::inspect($bad,$now));}
$bad=$production;$bad['manual_photo_processing_authorized']=false;$deny(fn()=>RegistrationManualPhotoPolicy::inspect($bad,$now));
$public=RegistrationManualPhotoPolicy::publicView($p);$check(!isset($public['approval_reference'])&&!isset($public['expires_at']));
$binding=RegistrationManualPhoto::binding(str_repeat('a',32),1);$check($binding['intake_id']!==str_repeat('a',32)&&$binding['side']==='front');
$cipher=new IdentityEvidenceCipher(random_bytes(32),'unit-key');$ref='uploads/id_verify/'.str_repeat('b',64).'.jpg';$sealed=$cipher->seal('FICTIONAL PHOTO BYTES',$ref,$binding);
$check($cipher->open($sealed,$ref,$binding)==='FICTIONAL PHOTO BYTES');
$deny(fn()=>$cipher->open($sealed,$ref,['intake_id'=>str_repeat('a',32),'revision'=>1,'side'=>'front']));
$deny(fn()=>$cipher->open($sealed,$ref,RegistrationManualPhoto::binding(str_repeat('c',32),1)));
$deny(fn()=>$cipher->open($sealed,$ref,RegistrationManualPhoto::binding(str_repeat('a',32),2)));
$check(RegistrationManualPhoto::applies($p,['created_at'=>gmdate('Y-m-d H:i:s',$now-10)])===false);
$check(RegistrationManualPhoto::applies($p,['created_at'=>gmdate('Y-m-d H:i:s',$now)])===true);
echo json_encode(['status'=>'MANUAL_PHOTO_POLICY_AND_ENCRYPTION_PASS','checks'=>$n,'database_accessed'=>false,'biometric_processing'=>false,'production_changed'=>false]),PHP_EOL;

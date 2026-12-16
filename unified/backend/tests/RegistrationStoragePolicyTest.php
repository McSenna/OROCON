<?php
declare(strict_types=1);
require_once __DIR__.'/../services/kyc/RegistrationProviderStorage.php';
require_once __DIR__.'/../services/IdentityUploadService.php';
$n=0;$check=function(bool $v)use(&$n){$n++;if(!$v)throw new RuntimeException('STORAGE_CHECK_'.$n);};
$deny=function(callable $f)use($check){try{$f();}catch(Throwable){$check(true);return;}$check(false);};
$p=['contract'=>'aws-inline-liveness.v1','approved'=>true,'mode'=>'inline-only','audit_images_limit'=>0,'output_bucket'=>null,
    'face_collection'=>null,'terms_sha256'=>hash('sha256','FICTIONAL TERMS NOT APPROVAL'),'approval_reference'=>'SYNTHETIC ONLY','expires_at'=>time()+60];
RegistrationProviderStorage::policy($p);$check(true);
foreach(['approved'=>false,'mode'=>'s3','audit_images_limit'=>1,'output_bucket'=>'fake','face_collection'=>'fake','terms_sha256'=>'bad','approval_reference'=>'','expires_at'=>time()]as $key=>$v)
    $deny(fn()=>RegistrationProviderStorage::policy(array_replace($p,[$key=>$v])));
$deny(fn()=>RegistrationProviderStorage::policy([]));
$result=['Status'=>'SUCCEEDED','ReferenceImage'=>['Bytes'=>'SYNTHETIC NOT A FACE'],'AuditImages'=>[]];
$check(RegistrationProviderStorage::result($result)===$result);
$deny(fn()=>RegistrationProviderStorage::result(array_replace($result,['AuditImages'=>[['Bytes'=>'NOT A FACE']]])));
$deny(fn()=>RegistrationProviderStorage::result(array_replace($result,['ReferenceImage'=>['S3Object'=>['Bucket'=>'NOT REAL']]])));
foreach(['purged','unknown',null]as $state){
    try{IdentityUploadService::verifiedEvidence(['retention_state'=>$state],[]);$check(false);}
    catch(RuntimeException $e){$check($e->getMessage()==='IDENTITY_EVIDENCE_NOT_RETAINED');}
}
echo json_encode(['status'=>'PASS','checks'=>$n,'provider_calls'=>0,'provider_erasure'=>'NOT ASSERTED']),PHP_EOL;

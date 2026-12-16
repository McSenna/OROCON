<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
$parent=realpath(__DIR__.'/../../.codex-tmp');if(!$parent)throw new RuntimeException('Synthetic scratch parent required.');
$root=$parent.DIRECTORY_SEPARATOR.'identity-codec-'.bin2hex(random_bytes(8));
if(!mkdir($root,0700))throw new RuntimeException('Exclusive synthetic fixture unavailable.');
require_once __DIR__.'/../services/IdentityUploadService.php';
$previousRoot=getenv('OROCONNECT_TEST_UPLOAD_ROOT');$previousEnvironment=getenv('OROCONNECT_ENV');
putenv('OROCONNECT_TEST_UPLOAD_ROOT='.$root);putenv('OROCONNECT_ENV=testing');
$checks=0;$check=function($v)use(&$checks){$checks++;if(!$v)throw new RuntimeException('Synthetic storage assertion failed.');};
$stored=null;
try{
    file_put_contents($root.'/.htaccess',"Require all denied\n");
    $image=imagecreatetruecolor(800,500);imagefill($image,0,0,imagecolorallocate($image,255,255,255));
    imagestring($image,5,50,200,'SYNTHETIC TEST IMAGE - NOT AN ID',imagecolorallocate($image,0,0,0));
    ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
    $cipher=new IdentityEvidenceCipher(str_repeat('F',32),'fictional-key');
    $binding=['intake_id'=>str_repeat('a',32),'revision'=>1,'side'=>'front'];
    $stored=IdentityUploadService::store(['extension'=>'png','bytes'=>$bytes],'id_verify',$cipher,$binding);
    $path=$root.'/id_verify/'.basename($stored->reference);$disk=file_get_contents($path);
    $snapshot=new ReflectionMethod(IdentityUploadService::class,'sameFileSnapshot');
    $before=stat($path);$after=$before;$after['atime']++;
    $check($snapshot->invoke(null,$before,$after));
    $after['size']++;$check(!$snapshot->invoke(null,$before,$after));
    $check(!str_starts_with($disk,"\x89PNG")&&!str_contains($disk,$bytes));
    $check(IdentityUploadService::readEncrypted($stored->reference,$cipher,$binding)===$bytes);
    $check(IdentityUploadService::resolve($stored->reference,'id_verify')===null);
    $row=['storage_reference'=>$stored->reference,'side'=>'front','mime'=>'image/png','byte_count'=>strlen($bytes),'content_sha256'=>hash('sha256',$bytes,true)];
    $check(IdentityUploadService::verifiedEvidence($row,$binding,$cipher)===$bytes);
    foreach([array_replace($row,['byte_count'=>strlen($bytes)+1]),array_replace($row,['mime'=>'image/jpeg']),array_replace($row,['content_sha256'=>str_repeat('X',32)])]as $bad){
        $blocked=false;try{IdentityUploadService::verifiedEvidence($bad,$binding,$cipher);}catch(RuntimeException){$blocked=true;}$check($blocked);
    }
    require_once __DIR__.'/../services/RegistrationIntakeOcr.php';
    $reflection=new ReflectionClass(RegistrationIntakeOcr::class);$ocr=$reflection->newInstanceWithoutConstructor();
    $reflection->getProperty('cipher')->setValue($ocr,$cipher);
    $reflection->getProperty('authorization')->setValue($ocr,new class implements RegistrationIntakeOcrAuthorization {
        public function assertBoundary(PDO $db):void{}public function authorize(PDO $db,array $scope,array $case,array $revision,string $operation):void{}
        public function authorizeContent(string $sha256):void{}public function scratchDirectory():string{return '';}
        public function preserveSyntheticText(string $operationId,string $evidenceHash,string $text):void{}
    });
    $reflection->getMethod('checkStoredImage')->invoke($ocr,$row,hash('sha256',$bytes),$binding['intake_id'],1);$check(true);
    foreach([array_replace($binding,['revision'=>2]),array_replace($binding,['intake_id'=>str_repeat('b',32)])]as $bad){
        $blocked=false;try{IdentityUploadService::readEncrypted($stored->reference,$cipher,$bad);}catch(RuntimeException){$blocked=true;}$check($blocked);
    }
    require_once __DIR__.'/../services/RegistrationRetention.php';
    $asset=new RegistrationPrivateEvidenceAsset($cipher);
    $reservation=$asset->inspect($row+['intake_public'=>$binding['intake_id'],'revision'=>1]);
    $check(!$asset->absent($reservation));
    $blocked=false;try{$asset->erase(array_replace($reservation,['ciphertext_sha256'=>str_repeat('0',64)]));}catch(RuntimeException){$blocked=true;}$check($blocked&&file_exists($path));
    $asset->erase($reservation);$check($asset->absent($reservation));
    $asset->erase($reservation);$check($asset->absent($reservation));
    $stored->discard();$check(!file_exists($path));$stored=null;
    echo json_encode(['status'=>'PASS','checks'=>$checks,'synthetic_image'=>true,'real_decoder'=>true,'database_connections'=>0,'network_calls'=>0,'production_storage_acceptance'=>false]),PHP_EOL;
}finally{
    $stored?->discard();
    if(is_dir($root.'/id_verify'))rmdir($root.'/id_verify');
    if(is_file($root.'/.htaccess'))unlink($root.'/.htaccess');rmdir($root);
    $previousRoot===false?putenv('OROCONNECT_TEST_UPLOAD_ROOT'):putenv('OROCONNECT_TEST_UPLOAD_ROOT='.$previousRoot);
    $previousEnvironment===false?putenv('OROCONNECT_ENV'):putenv('OROCONNECT_ENV='.$previousEnvironment);
}

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/local/LocalPrivateCaptureStorage.php';
$checks=0;
function ok(bool $value):void{global $checks;$checks++;if(!$value)throw new RuntimeException('LOCAL_PRIVATE_CAPTURE_TEST_FAILED');}
function denied(callable $work):void{try{$work();}catch(Throwable){ok(true);return;}ok(false);}
$directory=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oro-owned-capture-'.bin2hex(random_bytes(8));
if(!mkdir($directory,0700))throw new RuntimeException('TEST_DIRECTORY_UNAVAILABLE');
$directory=realpath($directory);
$bytes='FICTIONAL NON-BIOMETRIC STORAGE FIXTURE';
$binding=['user_id'=>4,'intake_id'=>str_repeat('a',32),'revision'=>1,'attempt_id'=>str_repeat('b',32),'evidence_id'=>str_repeat('c',32),'purpose'=>'liveness_reference'];
$capture=['evidence_id'=>$binding['evidence_id'],'attempt_id'=>$binding['attempt_id'],'user_id'=>4,'sha256'=>hash('sha256',$bytes),'mime'=>'image/png','byte_count'=>strlen($bytes),'synthetic_only'=>true];
$codec=new RegistrationKycEvidenceEnvelope(random_bytes(32),'FICTIONAL-EPHEMERAL');
$authorized=true;$override=[];$resolutions=0;
$resolver=function($user,$attempt,$evidence)use(&$authorized,&$override,&$resolutions,$binding,$capture){
    $resolutions++;
    if(!$authorized||$user!==4||$attempt!==$binding['attempt_id']||$evidence!==$binding['evidence_id'])throw new RuntimeException('TEST_OWNERSHIP_DENIED');
    return array_replace(['binding'=>$binding,'capture'=>$capture],$override);
};
$storage=new LocalPrivateCaptureStorage($directory,$codec,$resolver,fn()=>true,fileowner($directory));
$envelope=$codec->seal($bytes,$binding);
try{
    denied(fn()=>$storage->read(5,$binding['attempt_id'],$binding['evidence_id']));ok(count(scandir($directory))===2);
    $authorized=false;denied(fn()=>$storage->persist($envelope,$binding,$capture));ok(count(scandir($directory))===2);$authorized=true;
    $bad=$binding;$bad['revision']=2;denied(fn()=>$storage->persist($codec->seal($bytes,$bad),$bad,$capture));
    denied(fn()=>$storage->persist($codec->seal('WRONG BYTES',$binding),$binding,$capture));
    $other=$capture;$other['sha256']=str_repeat('0',64);denied(fn()=>$storage->persist($envelope,$binding,$other));
    ok(count(scandir($directory))===2);
    $storage->persist($envelope,$binding,$capture);$files=glob($directory.DIRECTORY_SEPARATOR.'*.gcm');ok(count($files)===1);
    $file=$files[0];ok(file_get_contents($file)===$envelope&&!str_contains($envelope,$bytes));
    ok($storage->read(4,$binding['attempt_id'],$binding['evidence_id'])===$envelope);
    $original=file_get_contents($file);denied(fn()=>$storage->persist($envelope,$binding,$capture));ok(file_get_contents($file)===$original);
    $authorized=false;denied(fn()=>$storage->read(4,$binding['attempt_id'],$binding['evidence_id']));$authorized=true;
    $override=['capture'=>array_replace($capture,['sha256'=>str_repeat('0',64)])];denied(fn()=>$storage->read(4,$binding['attempt_id'],$binding['evidence_id']));$override=[];
    file_put_contents($file,substr($envelope,0,-2).'xx');denied(fn()=>$storage->read(4,$binding['attempt_id'],$binding['evidence_id']));file_put_contents($file,$original);
    $bad=$binding;$bad['purpose']='id_portrait';file_put_contents($file,$codec->seal($bytes,$bad));denied(fn()=>$storage->read(4,$binding['attempt_id'],$binding['evidence_id']));file_put_contents($file,$original);
    $oldRoot=$_SERVER['DOCUMENT_ROOT']??null;$_SERVER['DOCUMENT_ROOT']=$directory;
    try{denied(fn()=>$storage->read(4,$binding['attempt_id'],$binding['evidence_id']));}finally{if($oldRoot===null)unset($_SERVER['DOCUMENT_ROOT']);else $_SERVER['DOCUMENT_ROOT']=$oldRoot;}
    if(PHP_OS_FAMILY==='Windows')denied(fn()=>(new LocalPrivateCaptureStorage($directory,$codec,$resolver))->read(4,$binding['attempt_id'],$binding['evidence_id']));
    ok($resolutions>=10);
    echo json_encode(['status'=>'PASS','checks'=>$checks,'crypto'=>'real AES-256-GCM on fictional bytes','posix_custody'=>PHP_OS_FAMILY==='Windows'?'NOT TESTED; explicit test-only Windows custody callback':'executed','database_connections'=>0,'network_requests'=>0,'resident_data'=>false]),PHP_EOL;
}finally{
    // Delete only this test's known regular fixture, never application evidence.
    foreach(glob($directory.DIRECTORY_SEPARATOR.'*.gcm')as $file)if(is_file($file)&&!is_link($file))unlink($file);
    rmdir($directory);
}

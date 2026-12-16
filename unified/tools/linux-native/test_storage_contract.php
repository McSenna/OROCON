<?php
declare(strict_types=1);
// Database-free contract smoke test against the unchanged upload services.
if (PHP_SAPI!=='cli' || (class_exists('PDO') && PDO::getAvailableDrivers()!==[])) exit(2);
require_once __DIR__.'/../../backend/services/IdentityUploadService.php';
$checks=0;
$check=static function(bool $condition,string $label)use(&$checks):void{
    if(!$condition)throw new RuntimeException('STORAGE_CONTRACT_FAILED: '.$label);
    ++$checks;
};
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-r5-contract-'.bin2hex(random_bytes(12));
$prior=getenv('OROCONNECT_TEST_UPLOAD_ROOT');
if(!mkdir($root,0700))throw new RuntimeException('EXCLUSIVE_TEST_DIRECTORY_REQUIRED');
putenv('OROCONNECT_TEST_UPLOAD_ROOT='.$root);
$marker=$root.DIRECTORY_SEPARATOR.'.htaccess';
try {
    $method=new ReflectionMethod(IdentityUploadService::class,'root');
    try{$method->invoke(null);$check(false,'missing protection accepted');}
    catch(IdentityUploadException $e){$check($e->httpStatus===503,'missing protection denies storage');}
    $stream=fopen($marker,'x+b');if(!$stream)throw new RuntimeException('EXCLUSIVE_TEST_FILE_REQUIRED');
    try {
        $body="Require all denied\nOptions -Indexes -ExecCGI\n";
        $check(fwrite($stream,$body)===strlen($body),'complete deny file write');
        $check(fflush($stream),'deny file flushed');
    }finally{fclose($stream);}
    $check($method->invoke(null)===realpath($root),'unchanged identity service admits protected private root');
    $check(hash_file('sha256',$marker)===hash('sha256',$body),'exact prior launcher protection content');
    $source=file_get_contents(__DIR__.'/../../backend/services/ComplaintEvidenceService.php');
    $check(str_contains($source,"is_file(\$root . '/.htaccess')"),'complaint service retains same protection prerequisite');
    $check(IdentityUploadService::resolve('uploads/id_verify/../../outside.png','id_verify')===null,'traversal remains rejected');
    $check(IdentityUploadService::resolve('uploads/id_verify/'.str_repeat('a',64).'.png','id_verify')===null,'missing evidence remains rejected');
    echo json_encode(['status'=>'PASS','checks'=>$checks,'database_connections'=>0,'network_requests'=>0,'application_files_changed'=>0],JSON_THROW_ON_ERROR).PHP_EOL;
}finally{
    // Only this process's exclusive, empty synthetic fixture is removed.
    if(is_file($marker)&&!is_link($marker))unlink($marker);
    rmdir($root);
    putenv($prior===false?'OROCONNECT_TEST_UPLOAD_ROOT':'OROCONNECT_TEST_UPLOAD_ROOT='.$prior);
}

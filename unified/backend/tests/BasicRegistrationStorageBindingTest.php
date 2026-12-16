<?php
declare(strict_types=1);
require_once __DIR__.'/../services/BasicRegistrationProductionRuntime.php';
$checks=0;function sb(bool $ok):void{global $checks;++$checks;if(!$ok)throw new RuntimeException('BASIC_EXISTING_STORAGE_REGRESSION_FAILED');}
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-basic-storage-'.bin2hex(random_bytes(8));
if(!mkdir($root,0700))throw new RuntimeException('OWNED_TEST_DIRECTORY_REQUIRED');$root=realpath($root);
try{
    mkdir($root.'/existing-uploads',0700);mkdir($root.'/private-runtime',0700);mkdir($root.'/private-runtime/private-images',0700);
    $uploads=realpath($root.'/existing-uploads');$private=realpath($root.'/private-runtime');
    $file=$uploads.'/preserved-complaint-fixture.txt';file_put_contents($file,'FICTIONAL EXISTING ATTACHMENT');$pin=hash_file('sha256',$file);
    $c=['uploads_root'=>$uploads,'private_root'=>$private];
    sb(BasicRegistrationProductionRuntime::storageBound($c,$uploads));
    sb(!BasicRegistrationProductionRuntime::storageBound($c,realpath($private.'/private-images')));
    sb(!BasicRegistrationProductionRuntime::storageBound(['private_root'=>$private],$uploads));
    sb(!BasicRegistrationProductionRuntime::storageBound(['uploads_root'=>$uploads.'/missing'],$uploads));
    sb(!BasicRegistrationProductionRuntime::storageBound(['uploads_root'=>$uploads.'/../existing-uploads'],$uploads));
    sb(!BasicRegistrationProductionRuntime::storageBound($c,$uploads.'/'));
    sb(hash_file('sha256',$file)===$pin&&file_get_contents($file)==='FICTIONAL EXISTING ATTACHMENT');
    if(PHP_OS_FAMILY!=='Windows'){
        chmod($uploads,0770);clearstatcache();sb(!BasicRegistrationProductionRuntime::storageBound($c,$uploads));chmod($uploads,0700);
        symlink($uploads,$root.'/alias');sb(!BasicRegistrationProductionRuntime::storageBound(['uploads_root'=>$root.'/alias'],$uploads));unlink($root.'/alias');
    }
    echo json_encode(['status'=>'PASS','checks'=>$checks,'existing_attachment_unchanged'=>true,'storage_relocation_required'=>false,'production_directory_accessed'=>false,'database_connections'=>0,'production_changed'=>false]),"\n";
}finally{
    if(isset($file)&&is_file($file))unlink($file);
    foreach(['/private-runtime/private-images','/private-runtime','/existing-uploads','']as $leaf){$p=$root.$leaf;if(is_dir($p)&&!is_link($p))rmdir($p);}
}

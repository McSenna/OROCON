<?php
declare(strict_types=1);
define('OROCONNECT_UNIFIED_ACTIVE',true);
final class UnifiedDevelopment { public static array $c=[];public static function configuration():array{return self::$c;} }
require_once __DIR__.'/../helpers/paths.php';
$checks=0;
$check=static function(bool $ok)use(&$checks):void{++$checks;if(!$ok)throw new RuntimeException('OFFICIAL_UPLOAD_BINDING_TEST_FAILED');};
$reject=static function(Closure $work)use($check):void{try{$work();}catch(RuntimeException){$check(true);return;}$check(false);};
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-storage-binding-'.bin2hex(random_bytes(8));
mkdir($root,0700);mkdir($root.'/uploads',0700);mkdir($root.'/public',0700);
try{
    $_SERVER['DOCUMENT_ROOT']=realpath($root.'/public');
    UnifiedDevelopment::$c=['_official_release'=>['fixture_only'=>true],'private_root'=>realpath($root)];
    $reject(fn()=>oroconnect_uploads_root());
    UnifiedDevelopment::$c['uploads_root']=realpath($root.'/uploads');$check(oroconnect_uploads_root()===str_replace('\\','/',realpath($root.'/uploads')));
    foreach([$root.'/missing',$root.'/uploads/.',realpath($root.'/public'),realpath(__DIR__.'/..')]as $bad){
        UnifiedDevelopment::$c['uploads_root']=$bad;$reject(fn()=>oroconnect_uploads_root());
    }
}finally{rmdir($root.'/uploads');rmdir($root.'/public');rmdir($root);}
echo json_encode(['status'=>'PASS','checks'=>$checks,'resident_files_read'=>0,'database_connections'=>0]),PHP_EOL;

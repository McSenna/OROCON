<?php
declare(strict_types=1);
// No-driver, database-free regression. Probe dependency is declaration-only.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])throw new RuntimeException('No-driver test required.');
require_once __DIR__.'/../../tools/synthetic-demo/native-r3-1/module-check.php';
$n=0;
$check=static function(bool $ok,string $label)use(&$n):void{$n++;if(!$ok)throw new RuntimeException($label);};
$d=['sapi'=>'cli','os'=>'Linux','version_id'=>80300,'mysqlnd'=>true,'pdo'=>true,'pdo_mysql'=>true,'posix'=>true,'ctype'=>true,'ctype_digit'=>true,'drivers'=>['mysql'],'ini_loaded'=>false,'ini_scanned'=>false,'prepend_empty'=>true,'append_empty'=>true,'url_fopen_disabled'=>true];
$check(demoNativeModulesValid($d),'explicit isolated modules');
foreach(['sapi'=>'apache2handler','os'=>'Windows','version_id'=>80299,'mysqlnd'=>false,'pdo'=>false,'pdo_mysql'=>false,'posix'=>false,'ctype'=>false,'ctype_digit'=>false,'drivers'=>[],'ini_loaded'=>true,'ini_scanned'=>true,'prepend_empty'=>false,'append_empty'=>false,'url_fopen_disabled'=>false] as $key=>$value){$bad=$d;$bad[$key]=$value;$check(!demoNativeModulesValid($bad),'refuse '.$key);}
foreach(array_keys($d) as $key){$bad=$d;unset($bad[$key]);$check(!demoNativeModulesValid($bad),'missing '.$key);}
foreach([80400,80399] as $version){$bad=$d;$bad['version_id']=$version;$check(demoNativeModulesValid($bad)===($version<80400),'version boundary');}
foreach([['mysql','sqlite'],['sqlite'],'mysql',null] as $drivers){$bad=$d;$bad['drivers']=$drivers;$check(!demoNativeModulesValid($bad),'unexpected PDO driver set');}
$actual=demoNativeModuleDescriptor();
$check($actual['drivers']===[],'local descriptor opens no connection');
$check(!demoNativeModulesValid($actual),'no-driver runtime cannot pass native module probe');
echo json_encode(['status'=>'PASS','checks'=>$n,'database_drivers'=>PDO::getAvailableDrivers(),'native_mariadb'=>false,'linux_shared_modules_loaded'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;

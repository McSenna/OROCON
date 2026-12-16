<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../../backend/integration/Authorization.php';
try {
 $db=Module01AProfile::db();$gate=new Module01AAuthorization();
 $enabled=$gate->basicManualReviewEnabled($db);
 echo json_encode(['status'=>'BASIC_MODE_BOUNDARY_PASS','enabled'=>$enabled,'production_changed'=>false]),PHP_EOL;
}catch(Throwable $e){
 echo json_encode(['status'=>'BASIC_MODE_BOUNDARY_STOP','class'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'production_changed'=>false]),PHP_EOL;exit(1);
}

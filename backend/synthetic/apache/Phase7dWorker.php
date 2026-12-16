<?php
declare(strict_types=1);
// No connection, private run or writer is created by the default invocation.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
if(($argv[1]??'')!=='--execute-authorized-phase7d'){echo '{"execution":"LOCKED","database_opened":false}',PHP_EOL;exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Worker boundary failed');});
$lease=null;$finished=false;
try{
    require_once __DIR__.'/LocalApacheEnvironment.php';
    $readOnlyPreflight=static function(bool $phase7dCleanupMetadataOnly=false):void{ob_start();try{require __DIR__.'/../../tests/support/Phase7dPreflight.php';$out=ob_get_contents();}finally{ob_end_clean();}if((json_decode($out,true)['preflight']??'')!=='PASS')throw new RuntimeException('Safety preflight refused');};
    $readOnlyPreflight();
    $base=LocalApacheEnvironment::PRIVATE_ROOT;LocalApacheEnvironment::assertPrivateDirectory($base);
    $lease=fopen($base.'/phase7d-active.lock','x+b');if(!$lease||!flock($lease,LOCK_EX|LOCK_NB))throw new RuntimeException('Exclusive run refused');
    $run=bin2hex(random_bytes(16));if(fwrite($lease,$run)!==strlen($run)||!fflush($lease))throw new RuntimeException('Lease unconfirmed');
    $root=$base.'/phase7d-'.$run;if(file_exists($root)||!mkdir($root,0700))throw new RuntimeException('Fresh private run refused');
    require_once __DIR__.'/../../tests/support/FunctionalDatabase.php';
    require_once __DIR__.'/../../tests/support/Phase7dRun.php';
    $execution=new Phase7dRun(oc05FunctionalDatabase(),$root,oroconnect_func_load_config()['upload_root'],$run);
    echo json_encode(['ready'=>true,'run'=>$run,'plan'=>$execution->plan(),'png'=>base64_encode(Phase7dRun::png())],JSON_THROW_ON_ERROR),PHP_EOL;fflush(STDOUT);
    while(($line=fgets(STDIN,65537))!==false){
        if(strlen($line)>65535)throw new RuntimeException('Bounded input required');$c=json_decode($line,true,16,JSON_THROW_ON_ERROR);
        $result=match($c['action']??''){
            'seed'=>(static function()use($execution){$execution->seed();return ['seeded_candidates'=>2];})(),
            'begin'=>(static function()use($execution,$c){$execution->begin($c['step']);return ['operation_started'=>true];})(),
            'finish'=>(static function()use($execution,$c){$execution->finish($c['step'],$c['facts']);return ['operation_receipted'=>true];})(),
            'cleanup'=>(static function()use($execution,$readOnlyPreflight){$readOnlyPreflight(true);return $execution->cleanup();})(),
            default=>throw new RuntimeException('Unknown worker command'),
        };
        if(($c['action']??'')==='cleanup'){$finished=true;break;}
        echo json_encode(['success'=>true,'result'=>$result],JSON_THROW_ON_ERROR),PHP_EOL;fflush(STDOUT);
    }
    if(!$finished)throw new RuntimeException('Interrupted workflow; evidence retained');
    flock($lease,LOCK_UN);fclose($lease);$lease=null;
    $leasePath=$base.'/phase7d-active.lock';if(file_get_contents($leasePath)!==$run||!unlink($leasePath))throw new RuntimeException('Lease removal uncertain');
    echo json_encode(['success'=>true,'result'=>$result,'worker_finalized'=>true],JSON_THROW_ON_ERROR),PHP_EOL;fflush(STDOUT);
}catch(Throwable $e){if(is_resource($lease)){flock($lease,LOCK_UN);fclose($lease);}echo '{"success":false,"code":"PHASE7D_STOP_PRESERVE_EVIDENCE"}',PHP_EOL;exit(1);}

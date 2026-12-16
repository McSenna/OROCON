<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
// Dormant until separate execution authorization. No connection or private file otherwise.
if(count($argv)!==2||!in_array($argv[1],['--execute-authorized-phase7f-a','--execute-authorized-phase7g-a'],true)){echo '{"execution":"LOCKED","database_opened":false}',PHP_EOL;exit;}
$profile=$argv[1]==='--execute-authorized-phase7g-a'?'phase7g':'phase7f';
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Worker boundary refused');});
$lease=null;$root=null;
try{
    $preflight=(static function()use($profile):array{
        $file=__DIR__.'/../../tests/support/'.($profile==='phase7g'?'Phase7gPreflight.php':'Phase7fPreflight.php');$argv=[$file];ob_start();
        try{require $file;$out=ob_get_contents();}finally{ob_end_clean();}
        $r=json_decode($out,true,512,JSON_THROW_ON_ERROR);if(($r['preflight']??'')!=='PASS')throw new RuntimeException('Preflight refused');return $r;
    })();
    require_once __DIR__.'/LocalApacheEnvironment.php';require_once __DIR__.'/../../tests/support/Phase7dRun.php';
    $base=LocalApacheEnvironment::PRIVATE_ROOT;LocalApacheEnvironment::assertPrivateDirectory($base);
    // Shared lease blocks the earlier Phase7D writer too. No Phase7C lease is touched.
    $leasePath=$base.'/phase7d-active.lock';$lease=fopen($leasePath,'x+b');
    if(!$lease||!flock($lease,LOCK_EX|LOCK_NB))throw new RuntimeException('Exclusive lease refused');
    $run=bin2hex(random_bytes(16));if(fwrite($lease,$run)!==strlen($run)||!fflush($lease)||!fsync($lease))throw new RuntimeException('Lease persistence refused');
    $root=$base.'/'.$profile.'-'.$run;if(file_exists($root)||!mkdir($root,0700))throw new RuntimeException('Fresh run refused');
    $pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $uploads=oroconnect_func_load_config()['upload_root'];
    if(hash('sha256',json_encode(FixtureDatabaseState::hashes(FixtureDatabaseState::read($pdo)),JSON_THROW_ON_ERROR))!==$preflight['row_baseline_sha256']
        ||hash('sha256',json_encode(Phase7dPlan::fileMap($uploads),JSON_THROW_ON_ERROR))!==$preflight['upload_manifest_sha256'])throw new RuntimeException('Intervening drift');
    $execution=new Phase7dRun($pdo,$root,$uploads,$run,false,$preflight,true);
    echo json_encode(['ready'=>true,'run'=>$run,'plan'=>$execution->plan(),'sentinels'=>Phase7fPlan::sentinels($run),'png'=>base64_encode(Phase7dRun::png())],JSON_THROW_ON_ERROR),PHP_EOL;fflush(STDOUT);
    $seeded=false;$finished=false;
    while(($line=fgets(STDIN,65537))!==false){
        if(strlen($line)>65535)throw new RuntimeException('Bounded command required');$c=json_decode($line,true,16,JSON_THROW_ON_ERROR);
        $result=match($c['action']??''){
            'seed'=>(static function()use($execution,&$seeded){if($seeded)throw new RuntimeException('No retry');$execution->seed();$seeded=true;return ['seeded_candidates'=>1];})(),
            'begin'=>(static function()use($execution,$c){$execution->begin($c['step']);return ['operation_started'=>true];})(),
            'finish'=>(static function()use($execution,$c){$execution->finish($c['step'],$c['facts']);return ['operation_receipted'=>true];})(),
            'cleanup'=>(static function()use($execution){
                // Recheck global metadata/privilege/activity guards without requiring the
                // pre-seed baseline to equal the in-progress fixture state.
                (static function():void{$phase7dCleanupMetadataOnly=true;$argv=[__DIR__.'/../../tests/support/Phase7dPreflight.php'];ob_start();try{require __DIR__.'/../../tests/support/Phase7dPreflight.php';}finally{ob_end_clean();}})();
                return $execution->cleanup();
            })(),
            default=>throw new RuntimeException('Unknown worker command'),
        };
        if(($c['action']??'')==='cleanup'){$finished=true;break;}
        echo json_encode(['success'=>true,'result'=>$result],JSON_THROW_ON_ERROR),PHP_EOL;fflush(STDOUT);
    }
    if(!$finished)throw new RuntimeException('Incomplete workflow; preserve evidence');
    // Separate SELECT-only connection verifies committed rows/files before archival.
    require_once __DIR__.'/../../tests/support/Phase7fCompletion.php';
    $cfg=oroconnect_func_load_config();
    $observer=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$cfg['db_user'],$cfg['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $result['independent_preservation']=Phase7fCompletion::verify($observer,$root,$run,$uploads,$profile);
    rewind($lease);if(stream_get_contents($lease)!==$run)throw new RuntimeException('Lease changed');
    $archive=$root.'/phase7d-active.lock.completed';$h=fopen($archive,'x+b');if(!$h)throw new RuntimeException('Archive exists');
    try{if(fwrite($h,$run)!==strlen($run)||!fflush($h)||!fsync($h))throw new RuntimeException('Archive persistence refused');rewind($h);if(stream_get_contents($h)!==$run)throw new RuntimeException('Archive mismatch');}finally{fclose($h);}
    flock($lease,LOCK_UN);fclose($lease);$lease=null;
    if(is_link($leasePath)||file_get_contents($leasePath)!==$run||!unlink($leasePath))throw new RuntimeException('Lease removal uncertain');
    echo json_encode(['success'=>true,'result'=>$result,'worker_finalized'=>true],JSON_THROW_ON_ERROR),PHP_EOL;fflush(STDOUT);
}catch(Throwable $e){if(is_resource($lease)){flock($lease,LOCK_UN);fclose($lease);}echo '{"success":false,"code":"PHASE7E_STOP_PRESERVE_EVIDENCE"}',PHP_EOL;exit(1);}

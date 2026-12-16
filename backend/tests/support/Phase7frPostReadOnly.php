<?php
declare(strict_types=1);
// Future independent post-cleanup observer only. No mutation/archive capability.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
if(count($argv)!==2||!in_array($argv[1],['--after-cleanup','--after-archive'],true)){echo '{"verification":"LOCKED","database_opened":false}',PHP_EOL;exit(1);}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Post-observer refused');});$stage='evidence';
try{
    require_once __DIR__.'/Phase7frRecoveryPlan.php';require_once __DIR__.'/FunctionalDatabase.php';require_once __DIR__.'/FixtureDatabaseState.php';
    $base='C:/xampp/apache/oroconnect-local-approval';$root=$base.'/phase7f-'.Phase7frRecoveryPlan::RUN;
    $journal=Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl');$failure=Phase7dRecoveryPlan::readEvidenceFile($root.'/http-failure.json');
    $stage='lease';$archive=$root.'/phase7d-active.lock.completed';$active=$base.'/phase7d-active.lock';
    if($argv[1]==='--after-cleanup'){if(file_exists($archive)||is_link($archive))throw new RuntimeException('Premature archive');$lease=Phase7dRecoveryPlan::readEvidenceFile($active);}
    else{if(file_exists($active)||is_link($active))throw new RuntimeException('Active lease remains');$lease=Phase7dRecoveryPlan::readEvidenceFile($archive);}
    $s=Phase7frRecoveryPlan::decode($journal,$failure,$lease);
    $stage='identity';$pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $stage='preservation';$rows=FixtureDatabaseState::read($pdo);$r=Phase7frRecoveryPlan::assessAfterHashes($s,FixtureDatabaseState::hashes($rows));
    $files=Phase7dPlan::fileMap(oroconnect_func_load_config()['upload_root']);if($files!==$s['files'])throw new RuntimeException('Files differ');
    Phase7dRecoveryPlan::assertSemanticReferences($rows,Phase7frRecoveryPlan::OWNED);$r['backlinks']=Phase7dRecoveryPlan::readBacklinks($pdo,Phase7frRecoveryPlan::OWNED);
    $r+=['verification'=>'PASS','queries'=>'SELECT_only','run'=>Phase7frRecoveryPlan::RUN,'phase'=>$argv[1],
        'all_original_file_hashes_unchanged'=>true,'original_file_count'=>count($files),'lease_sha256'=>hash('sha256',$lease),'lease_archived'=>$argv[1]==='--after-archive'];
    echo json_encode($r,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['verification'=>'BLOCKED','stage'=>$stage,'code'=>'RECOVERY_POSTCHECK_REFUSED']),PHP_EOL;exit(1);}

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Recovery preview refused');});$stage='arguments';
try{
    if(count($argv)!==1)throw new RuntimeException('No execution mode');
    require_once __DIR__.'/Phase7frRecoveryPlan.php';require_once __DIR__.'/FunctionalDatabase.php';require_once __DIR__.'/FixtureDatabaseState.php';
    $base='C:/xampp/apache/oroconnect-local-approval';$root=$base.'/phase7f-'.Phase7frRecoveryPlan::RUN;
    $stage='pinned_receipts';$journal=Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl');$failure=Phase7dRecoveryPlan::readEvidenceFile($root.'/http-failure.json');
    $lease=Phase7dRecoveryPlan::readEvidenceFile($base.'/phase7d-active.lock');$s=Phase7frRecoveryPlan::decode($journal,$failure,$lease);
    if(file_exists($root.'/phase7d-active.lock.completed')||file_exists($root.'/http-evidence.json'))throw new RuntimeException('Unexpected completion evidence');
    $stage='identity';$pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $stage='metadata';$meta=(static function():array{$phase7dCleanupMetadataOnly=true;$argv=[__DIR__.'/Phase7dPreflight.php'];ob_start();try{require __DIR__.'/Phase7dPreflight.php';$out=ob_get_contents();}finally{ob_end_clean();}$r=json_decode($out,true,512,JSON_THROW_ON_ERROR);if(($r['preflight']??'')!=='PASS')throw new RuntimeException('Metadata refused');return $r;})();
    $stage='ownership';$rows=FixtureDatabaseState::read($pdo);$r=Phase7frRecoveryPlan::assessRows($s,$rows);
    $stage='backlinks';$r['backlinks']=Phase7dRecoveryPlan::readBacklinks($pdo,Phase7frRecoveryPlan::OWNED);
    $stage='files';$r+=Phase7frRecoveryPlan::inspectFiles(oroconnect_func_load_config()['upload_root'],$s,$rows);
    $stage='stable_state';if(Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl')!==$journal||Phase7dRecoveryPlan::readEvidenceFile($root.'/http-failure.json')!==$failure
        ||Phase7dRecoveryPlan::readEvidenceFile($base.'/phase7d-active.lock')!==$lease||FixtureDatabaseState::hashes(FixtureDatabaseState::read($pdo))!==FixtureDatabaseState::hashes($rows)
        ||Phase7frRecoveryPlan::inspectFiles(oroconnect_func_load_config()['upload_root'],$s,$rows)['images']!==$r['images'])throw new RuntimeException('State changed');
    $r+=['recovery'=>'READY','queries'=>'SELECT_only','run'=>Phase7frRecoveryPlan::RUN,'database'=>'127.0.0.1:3307/oroconnect_func_test',
        'datadir'=>'C:/Users/USER/Documents/oroconnect_recovery_isolated_3307/data/','journal_sha256'=>hash('sha256',$journal),'failure_sha256'=>hash('sha256',$failure),
        'lease_sha256'=>hash('sha256',$lease),'lease_bytes'=>strlen($lease),'active_lease_retained'=>true,'lease_archived'=>false,
        'phase7c_revoked_cleaned_and_unchanged'=>$meta['phase7c_revoked_cleaned_and_unchanged'],'protected_write_grants'=>$meta['dedicated_account_protected_write_grants'],
        'active_transactions'=>$meta['active_transactions'],'other_busy_connections'=>$meta['other_busy_connections'],
        'before_row_manifest_sha256'=>Phase7frRecoveryPlan::BEFORE,'current_row_manifest_sha256'=>Phase7frRecoveryPlan::CURRENT,'original_upload_manifest_sha256'=>Phase7frRecoveryPlan::FILES,
        'deletion_performed'=>false,'normal_full_flow_gate_unchanged'=>true];
    echo json_encode($r,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['recovery'=>'BLOCKED','stage'=>$stage,'code'=>'PINNED_RECOVERY_REFUSED']),PHP_EOL;exit(1);}

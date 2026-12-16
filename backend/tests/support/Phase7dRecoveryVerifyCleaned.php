<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Post-cleanup observation unavailable');});
$stage='arguments';
try{
    if(count($argv)!==1)throw new RuntimeException('Read-only verifier accepts no arguments');
    require_once __DIR__.'/Phase7dRecoveryApply.php';require_once __DIR__.'/FunctionalDatabase.php';
    $stage='receipts';$base='C:/xampp/apache/oroconnect-local-approval';$root=$base.'/phase7d-'.Phase7dRecoveryPlan::RUN;
    $e=Phase7dRecoveryPlan::decodePinned(Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl'),Phase7dRecoveryPlan::readEvidenceFile($root.'/http-failure.json'));
    $resultBytes=Phase7dRecoveryPlan::readEvidenceFile($root.'/recovery-result.json');$r=json_decode($resultBytes,true,512,JSON_THROW_ON_ERROR);
    $journalBytes=Phase7dRecoveryPlan::readEvidenceFile($root.'/recovery-cleanup.jsonl');
    if($r['cleanup']!=='PASS'||$r['run']!==Phase7dRecoveryPlan::RUN||hash('sha256',$journalBytes)!==$r['recovery_receipt_sha256'])throw new RuntimeException('Recovery receipt mismatch');
    $expected=$e['last']['baseline'];foreach(['rate_receipts'=>'rate_limit_events','delivery_receipts'=>'notification_logs'] as $kind=>$table){$expected[$table]+=$e['last']['context'][$kind];ksort($expected[$table],SORT_NUMERIC);}ksort($expected);
    if(Phase7dRecoveryApply::digest($expected)!=='baa154249ad2233b03f24e93dd5a77cea72929da8fcabd5b6c0ff3d94a4a2beb')throw new RuntimeException('Reviewed post-state differs');
    $stage='identity';$pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $stage='rows';$rows=FixtureDatabaseState::read($pdo);if(FixtureDatabaseState::hashes($rows)!==$expected)throw new RuntimeException('Post-state mismatch');
    foreach(Phase7dRecoveryPlan::OWNED as $table=>$ids)foreach($ids as $id)if(isset($rows[$table][$id]))throw new RuntimeException('Owned row remains');
    $stage='files';$files=Phase7dPlan::fileMap(oroconnect_func_load_config()['upload_root']);if($files!==$e['last']['files']||count($files)!==376)throw new RuntimeException('Original file map mismatch');
    $stage='lease';if(file_exists($base.'/phase7d-active.lock')||is_link($base.'/phase7d-active.lock')||Phase7dRecoveryPlan::readEvidenceFile($root.'/phase7d-active.lock.recovered')!==Phase7dRecoveryPlan::RUN)throw new RuntimeException('Lease archive mismatch');
    echo json_encode(['verification'=>'PASS','queries'=>'SELECT_only','database'=>'127.0.0.1:3307/oroconnect_func_test','all_original_rows_preserved'=>true,
        'exact_retained_history_preserved'=>true,'all_16_owned_rows_absent'=>true,'original_files'=>376,'both_owned_images_absent'=>true,'lease_archived_verified'=>true,
        'row_manifest_sha256'=>Phase7dRecoveryApply::digest($expected),'upload_manifest_sha256'=>Phase7dRecoveryApply::digest($files),
        'recovery_result_sha256'=>hash('sha256',$resultBytes),'recovery_receipt_sha256'=>hash('sha256',$journalBytes)],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['verification'=>'BLOCKED','stage'=>$stage,'code'=>'POST_CLEANUP_VERIFICATION_REFUSED']),PHP_EOL;exit(1);}

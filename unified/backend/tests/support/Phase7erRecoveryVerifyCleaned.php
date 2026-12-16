<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Verification refused');});$stage='arguments';
try{
    if(count($argv)!==1)throw new RuntimeException('No apply arguments');
    require_once __DIR__.'/Phase7erRecoveryApply.php';require_once __DIR__.'/FunctionalDatabase.php';
    $base='C:/xampp/apache/oroconnect-local-approval';$root=$base.'/phase7e-'.Phase7erRecoveryApply::RUN;
    $stage='receipts';$e=Phase7erRecoveryApply::loadPinned($root);
    $resultBytes=Phase7dRecoveryPlan::readEvidenceFile($root.'/phase7er-recovery-result.json');$r=json_decode($resultBytes,true,512,JSON_THROW_ON_ERROR);
    $receiptBytes=Phase7dRecoveryPlan::readEvidenceFile($root.'/phase7er-recovery.jsonl');
    if($r['recovery']!=='PASS'||$r['run']!==Phase7erRecoveryApply::RUN||$r['deleted_rows']!==Phase7erRecoveryApply::DELETES
        ||hash('sha256',$receiptBytes)!==$r['recovery_receipt_sha256'])FixtureDatabaseState::refuse();
    $stage='identity_rows_files';$pdo=oc05FunctionalDatabase();$counts=Phase7erRecoveryApply::verifyAfter($pdo,$e,oroconnect_func_load_config()['upload_root']);
    $stage='lease_archive';if(file_exists($base.'/phase7d-active.lock')||is_link($base.'/phase7d-active.lock')
        ||Phase7dRecoveryPlan::readEvidenceFile($root.'/phase7d-active.lock.recovered')!==Phase7erRecoveryApply::RUN)FixtureDatabaseState::refuse();
    echo json_encode(['verification'=>'PASS','queries'=>'SELECT_only','database'=>'127.0.0.1:3307/oroconnect_func_test','owned_two_rows_absent'=>true,
        'all_original_rows_unchanged'=>true,'exact_retained_history_preserved'=>true,'original_file_count'=>376,'all_original_file_hashes_unchanged'=>true,
        'row_manifest_sha256'=>Phase7erRecoveryApply::AFTER,'upload_manifest_sha256'=>Phase7erRecoveryApply::FILES,
        'lease_archived_verified'=>true,'active_lease_absent'=>true,'recovery_receipt_sha256'=>hash('sha256',$receiptBytes),
        'recovery_result_sha256'=>hash('sha256',$resultBytes),'table_counts'=>$counts],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['verification'=>'BLOCKED','stage'=>$stage,'code'=>'POST_RECOVERY_VERIFICATION_REFUSED']),PHP_EOL;exit(1);}

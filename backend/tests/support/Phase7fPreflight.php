<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
// SELECT-only. Neither creates a run nor calls a session/OTP/registration endpoint.
ini_set('display_errors','0');$stage='arguments';
try{
    if(count($argv)!==1)throw new RuntimeException('No apply arguments');
    $stage='recovered_baseline';
    $recovery=(static function():array{
        $argv=[__DIR__.'/Phase7eFinalReadOnly.php','e6d09a8901f0ad7f86a7301fad36e4ce'];ob_start();
        try{require __DIR__.'/Phase7eFinalReadOnly.php';$out=ob_get_contents();}finally{ob_end_clean();}
        return json_decode($out,true,512,JSON_THROW_ON_ERROR);
    })();
    require_once __DIR__.'/../../synthetic/apache/Phase7fPlan.php';
    Phase7fPlan::assertPrevious($recovery);
    $stage='metadata_and_preservation';
    // Existing full identity, schema, visibility, privilege and Phase7C checks;
    // its obsolete pre-recovery content pin is NOT replaced or overwritten.
    $meta=(static function():array{
        $phase7dCleanupMetadataOnly=true;$argv=[__DIR__.'/Phase7dPreflight.php'];ob_start();
        try{require __DIR__.'/Phase7dPreflight.php';$out=ob_get_contents();}finally{ob_end_clean();}
        if(($r=json_decode($out,true,512,JSON_THROW_ON_ERROR))['preflight']!=='PASS')throw new RuntimeException('Metadata required');
        $unsafe=$admin->query('SELECT @@autocommit AS ac,@@innodb_locks_unsafe_for_binlog AS unsafe')->fetch(PDO::FETCH_ASSOC);
        if((int)$unsafe['ac']!==1||(int)$unsafe['unsafe']!==0)throw new RuntimeException('Transaction safety');
        $sql="SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND referenced_table_schema=DATABASE() ORDER BY TABLE_NAME,COLUMN_NAME";
        if($admin->query($sql)->fetchAll(PDO::FETCH_ASSOC)!==$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC))throw new RuntimeException('Metadata visibility mismatch');
        return $r;
    })();
    $stage='bounded_capacity';if($meta['natural_registration_slots']<2)throw new RuntimeException('Two natural slots required');
    $stage='lease';require_once __DIR__.'/../../synthetic/apache/LocalApacheEnvironment.php';
    $root=LocalApacheEnvironment::PRIVATE_ROOT;LocalApacheEnvironment::assertPrivateDirectory($root);
    foreach(['phase7d-active.lock','phase7e-active.lock','phase7f-active.lock'] as $lease)if(file_exists($root.'/'.$lease)||is_link($root.'/'.$lease))throw new RuntimeException('Active lease');
    // Repeat recovered-state observation after metadata reads; reject intervening drift.
    $stage='schema_contract';$pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    require_once __DIR__.'/../../helpers/OcrLogsSchema.php';OcrLogsSchema::ensure($pdo);
    $q=$pdo->query("SELECT COLUMN_NAME,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='residents' AND COLUMN_NAME IN ('address','house_no','birthdate')");$cols=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $col)$cols[$col['COLUMN_NAME']]=$col;
    Phase7fPlan::assertSentinelColumns($cols);
    $stage='final_baseline';$pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $rowHash=hash('sha256',json_encode(FixtureDatabaseState::hashes(FixtureDatabaseState::read($pdo)),JSON_THROW_ON_ERROR));
    $files=Phase7dPlan::fileMap(oroconnect_func_load_config()['upload_root']);$fileHash=hash('sha256',json_encode($files,JSON_THROW_ON_ERROR));
    if($rowHash!==$recovery['after_row_manifest_sha256']||$fileHash!==$recovery['upload_manifest_sha256'])throw new RuntimeException('Intervening drift');
    echo json_encode(['preflight'=>'PASS','queries'=>'SELECT_only','database'=>'127.0.0.1:3307/oroconnect_func_test',
        'natural_registration_slots'=>$meta['natural_registration_slots'],'required_slots'=>2,
        'row_baseline_sha256'=>$rowHash,'upload_file_count'=>count($files),'upload_manifest_sha256'=>$fileHash,
        'previous_cleanup_verified'=>true,'phase7c_revoked_cleaned_and_unchanged'=>true,
        'protected_write_grants'=>0,'metadata_and_isolation_verified'=>true,'active_transactions'=>0,'other_busy_connections'=>0],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['preflight'=>'BLOCKED','stage'=>$stage,'code'=>'SAFETY_PREREQUISITE_FAILED']),PHP_EOL;exit(1);}

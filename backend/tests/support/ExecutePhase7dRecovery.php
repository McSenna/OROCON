<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
if(count($argv)!==2||$argv[1]!=='--execute-authorized-cleanup'){echo '{"cleanup":"LOCKED","database_opened":false}',PHP_EOL;exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Recovery boundary refused');});
$stage='preflight';$lease=null;$receipt=null;
try{
    // Existing preview is unchanged and must succeed immediately before this one attempt.
    $preflight=(static function():array{$argv=[__DIR__.'/Phase7dRecoveryReadOnly.php'];ob_start();try{require __DIR__.'/Phase7dRecoveryReadOnly.php';$json=ob_get_contents();}finally{ob_end_clean();}return json_decode($json,true,512,JSON_THROW_ON_ERROR);})();
    if(($preflight['recovery']??'')!=='READY_FOR_SEPARATE_CLEANUP_AUTHORIZATION')throw new RuntimeException('Preflight refused');
    require_once __DIR__.'/Phase7dRecoveryApply.php';
    $stage='exclusive_receipt';$base=LocalApacheEnvironment::PRIVATE_ROOT;$root=$base.'/phase7d-'.Phase7dRecoveryPlan::RUN;
    LocalApacheEnvironment::assertPrivateDirectory($base);LocalApacheEnvironment::assertPrivateDirectory($root);
    $leasePath=$base.'/phase7d-active.lock';$archive=$root.'/phase7d-active.lock.recovered';
    if(file_exists($archive)||is_link($archive)||file_exists($root.'/recovery-result.json'))throw new RuntimeException('Recovery already attempted');
    $lease=fopen($leasePath,'rb');if(!$lease||!flock($lease,LOCK_EX|LOCK_NB))throw new RuntimeException('Lease unavailable');
    $checkLease=static function()use(&$lease,$leasePath):void{
        clearstatcache(true,$leasePath);$stat=lstat($leasePath);$real=realpath($leasePath);$open=fstat($lease);
        if(!$stat||!$real||!$open||$stat['size']!==32||$open['size']!==32)throw new RuntimeException('Lease identity differs');
        Phase7cReconciliation::assertPhysicalIdentity($leasePath,$real,is_link($leasePath),(int)$stat['mode']);
        rewind($lease);if(stream_get_contents($lease)!==Phase7dRecoveryPlan::RUN)throw new RuntimeException('Lease contents differ');
    };
    $checkLease();$evidence=Phase7dRecoveryPlan::decodePinned(Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl'),Phase7dRecoveryPlan::readEvidenceFile($root.'/http-failure.json'));
    $receipt=new Phase7dRecoveryReceipt($root.'/recovery-cleanup.jsonl');
    $record=static function(string $event,array $facts=[])use($receipt,&$stage):void{$stage=$event;$receipt->append($event,$facts);};
    $record('prepared',['run'=>Phase7dRecoveryPlan::RUN,'journal_sha256'=>Phase7dRecoveryPlan::JOURNAL,'failure_sha256'=>Phase7dRecoveryPlan::FAILURE,
        'before_rows'=>$evidence['last']['last'],'original_files'=>$evidence['last']['files'],'images'=>$evidence['last']['images'],'proposed_deletions'=>$preflight['proposed_deletions'],
        'expected_after_row_manifest_sha256'=>'baa154249ad2233b03f24e93dd5a77cea72929da8fcabd5b6c0ff3d94a4a2beb']);
    $pdo=oc05FunctionalDatabase();$cfg=oroconnect_func_boot();$uploads=$cfg['upload_root'];
    $metadata=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',getenv('OROCONNECT_SNAPSHOT_DB_USER')?:'root',(string)(getenv('OROCONNECT_SNAPSHOT_DB_PASS')?:''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $verify=static function(array $rows,array $plan)use($pdo,$metadata,$uploads,$evidence,$root,$checkLease):void{
        $checkLease();FixtureDatabaseState::identity($metadata);FixtureDatabaseState::identity($pdo);
        $who=explode('@',(string)$metadata->query('SELECT CURRENT_USER()')->fetchColumn(),2);if(count($who)!==2)throw new RuntimeException('Metadata principal changed');
        $q=$metadata->prepare('SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=?');$q->execute(["'".$who[0]."'@'".$who[1]."'"]);
        if(array_diff(['SELECT','PROCESS','TRIGGER'],$q->fetchAll(PDO::FETCH_COLUMN)))throw new RuntimeException('Metadata visibility changed');
        $settings=$pdo->query('SELECT @@autocommit AS auto_mode,@@innodb_locks_unsafe_for_binlog AS unsafe_locks')->fetch(PDO::FETCH_ASSOC);
        if((int)$settings['auto_mode']!==1||(int)$settings['unsafe_locks']!==0)throw new RuntimeException('Transaction settings differ');
        $sql='SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME';
        $keys=$metadata->query($sql)->fetchAll(PDO::FETCH_ASSOC);if(count($keys)!==33||$keys!==$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC))throw new RuntimeException('Metadata differs');
        if(hash_file('sha256',$root.'/journal.jsonl')!==Phase7dRecoveryPlan::JOURNAL||hash_file('sha256',$root.'/http-failure.json')!==Phase7dRecoveryPlan::FAILURE)throw new RuntimeException('Receipts differ');
        Phase7dRecoveryPlan::assertFileMap($evidence['last'],Phase7dPlan::fileMap($uploads));
        $images=Phase7dRecoveryPlan::inspectImages($uploads,$evidence['last'],$rows);
        if(count($images)!==2||array_column($images,'bytes')!==[73,73]||Phase7dRecoveryApply::digest($plan['expected_after'])!=='baa154249ad2233b03f24e93dd5a77cea72929da8fcabd5b6c0ff3d94a4a2beb')throw new RuntimeException('Reviewed plan differs');
    };
    $stage='database_cleanup';$result=Phase7dRecoveryApply::database($pdo,$evidence,$verify,$record);$expected=$result['plan']['expected_after'];
    // Distinct dedicated-account connection, not getDatabase()'s cached writer.
    $observer=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$cfg['db_user'],$cfg['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    FixtureDatabaseState::identity($observer);if(FixtureDatabaseState::hashes(FixtureDatabaseState::read($observer))!==$expected)throw new RuntimeException('Independent database comparison failed');
    $checkLease();$expectedFiles=Phase7dPlan::fileMap($uploads);Phase7dRecoveryPlan::assertFileMap($evidence['last'],$expectedFiles);$removed=[];
    foreach($evidence['last']['images'] as $ref=>$image){
        $checkLease();if(hash_file('sha256',$root.'/journal.jsonl')!==Phase7dRecoveryPlan::JOURNAL||hash_file('sha256',$root.'/http-failure.json')!==Phase7dRecoveryPlan::FAILURE||Phase7dPlan::fileMap($uploads)!==$expectedFiles)throw new RuntimeException('State differs before image removal');
        $path=Phase7dPlan::imagePath($uploads,$ref,$image['hash']);if(filesize($path)!==73||!unlink($path))throw new RuntimeException('Owned image removal failed');
        unset($expectedFiles[$image['key']]);
        $removed[]=['path_key'=>$image['key'],'sha256'=>$image['hash'],'bytes'=>73];$record('image_removed',end($removed));
    }
    if(Phase7dPlan::fileMap($uploads)!==$evidence['last']['files']||FixtureDatabaseState::hashes(FixtureDatabaseState::read($observer))!==$expected)throw new RuntimeException('Final preservation comparison failed');
    if(hash_file('sha256',$root.'/journal.jsonl')!==Phase7dRecoveryPlan::JOURNAL||hash_file('sha256',$root.'/http-failure.json')!==Phase7dRecoveryPlan::FAILURE)throw new RuntimeException('Historical evidence differs');
    $record('files_cleanup_verified',['removed_images'=>$removed,'original_file_count'=>376,'upload_manifest_sha256'=>Phase7dRecoveryApply::digest($evidence['last']['files'])]);
    $checkLease();flock($lease,LOCK_UN);fclose($lease);$lease=null;
    $leaseHash=Phase7dRecoveryApply::archiveLease($leasePath,$archive);$record('lease_archived',['sha256'=>$leaseHash,'basename'=>'phase7d-active.lock.recovered']);
    $summary=['cleanup'=>'PASS','run'=>Phase7dRecoveryPlan::RUN,'database'=>'127.0.0.1:3307/oroconnect_func_test','removed_database_rows'=>$result['plan']['deletes'],
        'removed_images'=>$removed,'retained_history'=>$result['plan']['retained'],'all_original_rows_unchanged'=>true,'original_376_files_preserved'=>true,
        'before_row_manifest_sha256'=>Phase7dRecoveryApply::digest($evidence['last']['last']),'after_row_manifest_sha256'=>Phase7dRecoveryApply::digest($expected),
        'before_upload_manifest_sha256'=>$preflight['current_upload_manifest_sha256'],'after_upload_manifest_sha256'=>Phase7dRecoveryApply::digest($evidence['last']['files']),
        'after_table_counts'=>array_map('count',$expected),'lease_archive_sha256'=>$leaseHash,'active_lease_absent'=>!file_exists($leasePath),'owned_roots_absent'=>true];
    $record('complete',['row_manifest_sha256'=>$summary['after_row_manifest_sha256'],'upload_manifest_sha256'=>$summary['after_upload_manifest_sha256']]);
    $receiptHash=$receipt->hash();$receipt->close();$receipt=null;
    if(hash_file('sha256',$root.'/recovery-cleanup.jsonl')!==$receiptHash)throw new RuntimeException('Recovery receipt acknowledgement failed');
    $summary['recovery_receipt_sha256']=$receiptHash;
    $bytes=json_encode($summary,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);$h=fopen($root.'/recovery-result.json','x+b');if(!$h)throw new RuntimeException('Exclusive result refused');
    try{if(fwrite($h,$bytes)!==strlen($bytes))throw new RuntimeException('Result write unconfirmed');Phase7dRecoveryApply::sync($h);}finally{fclose($h);}
    if(Phase7dRecoveryPlan::readEvidenceFile($root.'/recovery-result.json')!==$bytes)throw new RuntimeException('Result acknowledgement failed');
    $summary['recovery_result_sha256']=hash('sha256',$bytes);echo json_encode($summary,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['cleanup'=>'STOPPED','stage'=>$stage,'code'=>'RECOVERY_STOP_PRESERVE_EVIDENCE','no_retry'=>true]),PHP_EOL;exit(1);}
finally{if($receipt instanceof Phase7dRecoveryReceipt)$receipt->close();if(is_resource($lease)){flock($lease,LOCK_UN);fclose($lease);}}

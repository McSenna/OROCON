<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
if(count($argv)!==2||$argv[1]!=='--execute-authorized-two-row-recovery'){echo '{"recovery":"LOCKED","database_opened":false}',PHP_EOL;exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Recovery boundary refused');});
$stage='preflight';$lease=null;$receipt=null;
try{
    $preflight=(static function():array{$argv=[__DIR__.'/Phase7erRecoveryReadOnly.php'];ob_start();try{require __DIR__.'/Phase7erRecoveryReadOnly.php';$out=ob_get_contents();}finally{ob_end_clean();}return json_decode($out,true,512,JSON_THROW_ON_ERROR);})();
    if(($preflight['recovery_preview']??'')!=='READY')throw new RuntimeException('Preflight refused');
    require_once __DIR__.'/Phase7erRecoveryApply.php';require_once __DIR__.'/../../synthetic/apache/LocalApacheEnvironment.php';
    $stage='lease_and_receipt';$base=LocalApacheEnvironment::PRIVATE_ROOT;$root=$base.'/phase7e-'.Phase7erRecoveryApply::RUN;
    LocalApacheEnvironment::assertPrivateDirectory($base);LocalApacheEnvironment::assertPrivateDirectory($root);
    $source=$base.'/phase7d-active.lock';$archive=$root.'/phase7d-active.lock.recovered';
    foreach([$archive,$root.'/phase7er-recovery.jsonl',$root.'/phase7er-recovery-result.json'] as $p)if(file_exists($p)||is_link($p))throw new RuntimeException('Recovery already attempted');
    $lease=fopen($source,'rb');if(!$lease||!flock($lease,LOCK_EX|LOCK_NB))throw new RuntimeException('Lease unavailable');
    $checkLease=static function()use(&$lease,$source):void{
        clearstatcache(true,$source);$stat=lstat($source);$real=realpath($source);$open=fstat($lease);
        if(!$stat||!$real||!$open||$stat['size']!==32||$open['size']!==32)FixtureDatabaseState::refuse();
        Phase7cReconciliation::assertPhysicalIdentity($source,$real,is_link($source),(int)$stat['mode']);
        rewind($lease);if(stream_get_contents($lease)!==Phase7erRecoveryApply::RUN)FixtureDatabaseState::refuse();
    };
    $checkLease();$e=Phase7erRecoveryApply::loadPinned($root);
    if(Phase7dRecoveryApply::digest(Phase7erRecoveryApply::expected($e))!==Phase7erRecoveryApply::AFTER)FixtureDatabaseState::refuse();
    $receipt=new Phase7dRecoveryReceipt($root.'/phase7er-recovery.jsonl');
    $record=static function(string $event,array $facts=[])use($receipt,&$stage):void{$stage=$event;$receipt->append($event,$facts);};
    $record('prepared',['run'=>Phase7erRecoveryApply::RUN,'journal_sha256'=>Phase7erRecoveryApply::JOURNAL,'failure_sha256'=>Phase7erRecoveryApply::FAILURE,
        'before_rows_sha256'=>Phase7erRecoveryApply::BEFORE,'expected_after_sha256'=>Phase7erRecoveryApply::AFTER,'file_manifest_sha256'=>Phase7erRecoveryApply::FILES,'proposed_deletes'=>Phase7erRecoveryApply::DELETES]);
    $pdo=oc05FunctionalDatabase();$cfg=oroconnect_func_boot();$uploads=$cfg['upload_root'];
    $admin=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',getenv('OROCONNECT_SNAPSHOT_DB_USER')?:'root',(string)(getenv('OROCONNECT_SNAPSHOT_DB_PASS')?:''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $verify=static function(array $rows,array $plan)use($admin,$pdo,$uploads,$root,$e,$checkLease):void{
        $checkLease();FixtureDatabaseState::identity($admin);FixtureDatabaseState::identity($pdo);
        $who=explode('@',(string)$admin->query('SELECT CURRENT_USER()')->fetchColumn(),2);if(count($who)!==2)FixtureDatabaseState::refuse();
        $q=$admin->prepare('SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=?');$q->execute(["'".$who[0]."'@'".$who[1]."'"]);
        if(array_diff(['SELECT','PROCESS','TRIGGER'],$q->fetchAll(PDO::FETCH_COLUMN)))FixtureDatabaseState::refuse();
        $settings=$pdo->query('SELECT @@autocommit AS ac,@@innodb_locks_unsafe_for_binlog AS unsafe')->fetch(PDO::FETCH_ASSOC);
        if((int)$settings['ac']!==1||(int)$settings['unsafe']!==0)FixtureDatabaseState::refuse();
        $sql="SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND referenced_table_schema=DATABASE() ORDER BY TABLE_NAME,COLUMN_NAME";
        $keys=$admin->query($sql)->fetchAll(PDO::FETCH_ASSOC);if(count($keys)!==33||$keys!==$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC))FixtureDatabaseState::refuse();
        if(Phase7erRecoveryApply::loadPinned($root)!==$e||Phase7dRecoveryApply::digest($plan['expected_after'])!==Phase7erRecoveryApply::AFTER)FixtureDatabaseState::refuse();
        Phase7erRecoveryApply::assertFiles($uploads,$e);
    };
    $stage='database_cleanup';$r=Phase7erRecoveryApply::database($pdo,$e,$verify,$record);
    // Fresh, uncached dedicated connection independently verifies committed data.
    $observer=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$cfg['db_user'],$cfg['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $stage='independent_verification';$counts=Phase7erRecoveryApply::verifyAfter($observer,$e,$uploads);
    if(Phase7erRecoveryApply::loadPinned($root)!==$e)FixtureDatabaseState::refuse();$checkLease();
    $record('files_cleanup_verified',['original_file_count'=>376,'images_removed'=>0,'independent_after_sha256'=>Phase7erRecoveryApply::AFTER]);
    $stage='lease_archive';$leaseHash=Phase7erRecoveryApply::archiveLease($source,$archive,$lease,$checkLease);
    $record('lease_archived',['sha256'=>$leaseHash,'basename'=>'phase7d-active.lock.recovered']);
    $counts=Phase7erRecoveryApply::verifyAfter($observer,$e,$uploads);
    $summary=['recovery'=>'PASS','run'=>Phase7erRecoveryApply::RUN,'database'=>'127.0.0.1:3307/oroconnect_func_test','deleted_rows'=>Phase7erRecoveryApply::DELETES,
        'removed_images'=>0,'retained_history'=>$r['plan']['retained'],'all_original_rows_unchanged'=>true,'original_file_count'=>376,'original_files_unchanged'=>true,
        'before_row_manifest_sha256'=>Phase7erRecoveryApply::BEFORE,'after_row_manifest_sha256'=>Phase7erRecoveryApply::AFTER,'upload_manifest_sha256'=>Phase7erRecoveryApply::FILES,
        'after_table_counts'=>$counts,'owned_roots_absent'=>true,'active_lease_absent'=>!file_exists($source),'lease_archive_sha256'=>$leaseHash];
    $record('complete',['row_manifest_sha256'=>Phase7erRecoveryApply::AFTER,'upload_manifest_sha256'=>Phase7erRecoveryApply::FILES]);
    $receiptHash=$receipt->hash();$receipt->close();$receipt=null;
    if(hash_file('sha256',$root.'/phase7er-recovery.jsonl')!==$receiptHash)FixtureDatabaseState::refuse();
    $summary['recovery_receipt_sha256']=$receiptHash;$bytes=json_encode($summary,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
    $h=fopen($root.'/phase7er-recovery-result.json','x+b');if(!$h)FixtureDatabaseState::refuse();
    try{if(fwrite($h,$bytes)!==strlen($bytes))FixtureDatabaseState::refuse();Phase7dRecoveryApply::sync($h);}finally{fclose($h);}
    if(Phase7dRecoveryPlan::readEvidenceFile($root.'/phase7er-recovery-result.json')!==$bytes)FixtureDatabaseState::refuse();
    $summary['recovery_result_sha256']=hash('sha256',$bytes);echo json_encode($summary,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['recovery'=>'STOPPED','stage'=>$stage,'code'=>'RECOVERY_STOP_PRESERVE_EVIDENCE','no_retry'=>true]),PHP_EOL;exit(1);}
finally{if($receipt instanceof Phase7dRecoveryReceipt)$receipt->close();if(is_resource($lease)){flock($lease,LOCK_UN);fclose($lease);}}

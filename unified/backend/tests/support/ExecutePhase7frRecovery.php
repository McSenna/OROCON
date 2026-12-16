<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
if(count($argv)!==2||$argv[1]!=='--execute-authorized-fifteen-row-cleanup'){echo '{"cleanup":"LOCKED","database_opened":false}',PHP_EOL;exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Recovery boundary refused');});
$stage='preflight';$lease=null;$receipt=null;$leaseLocked=false;
try{
    $preflight=(static function():array{$argv=[__DIR__.'/Phase7frRecoveryReadOnly.php'];ob_start();try{require __DIR__.'/Phase7frRecoveryReadOnly.php';$json=ob_get_contents();}finally{ob_end_clean();}return json_decode($json,true,512,JSON_THROW_ON_ERROR);})();
    if(($preflight['recovery']??'')!=='READY'||$preflight['proposed_deletion_count']!==15||$preflight['backlinks']['constraints_checked']!==31||$preflight['backlinks']['unknown_references']!==0)throw new RuntimeException('Preflight differs');
    require_once __DIR__.'/Phase7frRecoveryApply.php';require_once __DIR__.'/../../synthetic/apache/LocalApacheEnvironment.php';
    $base=LocalApacheEnvironment::PRIVATE_ROOT;$root=$base.'/phase7f-'.Phase7frRecoveryPlan::RUN;
    LocalApacheEnvironment::assertPrivateDirectory($base);LocalApacheEnvironment::assertPrivateDirectory($root);
    $source=$base.'/phase7d-active.lock';$archive=$root.'/phase7d-active.lock.completed';
    foreach([$archive,$root.'/phase7fr-recovery.jsonl',$root.'/phase7fr-recovery-result.json'] as $path)if(file_exists($path)||is_link($path))throw new RuntimeException('Recovery already attempted');
    $stage='lease_and_exclusive_receipt';$lease=fopen($source,'rb');if(!$lease)throw new RuntimeException('Lease absent');
    $checkLease=static function()use(&$lease,&$leaseLocked,$source):void{
        if(!is_resource($lease))FixtureDatabaseState::refuse();clearstatcache(true,$source);$stat=lstat($source);$real=realpath($source);$open=fstat($lease);
        if(!$stat||!$real||!$open||$stat['size']!==32||$open['size']!==32||$stat['ino']!==$open['ino']||$stat['dev']!==$open['dev'])FixtureDatabaseState::refuse();
        Phase7cReconciliation::assertPhysicalIdentity($source,$real,is_link($source),(int)$stat['mode']);
        rewind($lease);if(stream_get_contents($lease)!==Phase7frRecoveryPlan::RUN)FixtureDatabaseState::refuse();
        if(!$leaseLocked&&Phase7dRecoveryPlan::readEvidenceFile($source)!==Phase7frRecoveryPlan::RUN)FixtureDatabaseState::refuse();
    };
    $checkLease();
    $load=static function()use($root,$checkLease):array{$checkLease();return Phase7frRecoveryPlan::decode(Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl'),Phase7dRecoveryPlan::readEvidenceFile($root.'/http-failure.json'),Phase7frRecoveryPlan::RUN);};
    $s=$load();$receipt=new Phase7dRecoveryReceipt($root.'/phase7fr-recovery.jsonl');
    $record=static function(string $event,array $facts=[])use($receipt,&$stage):void{$stage=$event;$receipt->append($event,$facts);};
    $record('prepared',['run'=>Phase7frRecoveryPlan::RUN,'journal_sha256'=>Phase7frRecoveryPlan::JOURNAL,'failure_sha256'=>Phase7frRecoveryPlan::FAILURE,
        'before_row_manifest_sha256'=>Phase7frRecoveryPlan::CURRENT,'proposed_deletes'=>$preflight['deletes'],'images'=>$preflight['images'],
        'expected_after_row_manifest_sha256'=>$preflight['expected_after_row_manifest_sha256']]);
    $pdo=oc05FunctionalDatabase();$cfg=oroconnect_func_load_config();$uploads=$cfg['upload_root'];
    $metadata=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',getenv('OROCONNECT_SNAPSHOT_DB_USER')?:'root',(string)(getenv('OROCONNECT_SNAPSHOT_DB_PASS')?:''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $verify=static function(array $rows,array $plan)use($metadata,$pdo,$s,$load,$uploads):void{
        if($load()!==$s)FixtureDatabaseState::refuse();FixtureDatabaseState::identity($metadata);FixtureDatabaseState::identity($pdo);
        $who=explode('@',(string)$metadata->query('SELECT CURRENT_USER()')->fetchColumn(),2);if(count($who)!==2)FixtureDatabaseState::refuse();
        $q=$metadata->prepare('SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=?');$q->execute(["'".$who[0]."'@'".$who[1]."'"]);if(array_diff(['SELECT','PROCESS','TRIGGER'],$q->fetchAll(PDO::FETCH_COLUMN)))FixtureDatabaseState::refuse();
        $settings=$pdo->query('SELECT @@autocommit AS ac,@@innodb_locks_unsafe_for_binlog AS unsafe')->fetch(PDO::FETCH_ASSOC);if((int)$settings['ac']!==1||(int)$settings['unsafe']!==0)FixtureDatabaseState::refuse();
        $sql="SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND referenced_table_schema=DATABASE() ORDER BY TABLE_NAME,COLUMN_NAME";
        $keys=$metadata->query($sql)->fetchAll(PDO::FETCH_ASSOC);if(count($keys)!==33||$keys!==$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC))FixtureDatabaseState::refuse();
        $backlinks=Phase7dRecoveryPlan::readBacklinks($pdo,Phase7frRecoveryPlan::OWNED);if($backlinks['constraints_checked']!==31||$backlinks['unknown_references']!==0)FixtureDatabaseState::refuse();
        Phase7frRecoveryPlan::inspectFiles($uploads,$s,$rows);
        if($plan['expected_after_row_manifest_sha256']!=='d752b73a77d1322539dc03fc090bda3f4ec2fb5164e57b8c60b5ac37d2b3f8b3')FixtureDatabaseState::refuse();
    };
    $stage='database_cleanup';$result=Phase7frRecoveryApply::database($pdo,$s,$verify,$record);
    // New dedicated connection confirms committed DB state before any file removal.
    $observer=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$cfg['db_user'],$cfg['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);FixtureDatabaseState::identity($observer);
    $after=Phase7frRecoveryPlan::assessAfterHashes($s,FixtureDatabaseState::hashes(FixtureDatabaseState::read($observer)));
    $expectedFiles=Phase7dPlan::fileMap($uploads);$removed=[];
    foreach($preflight['images'] as $image){
        $stage='image_cleanup';if($load()!==$s||Phase7dPlan::fileMap($uploads)!==$expectedFiles)FixtureDatabaseState::refuse();
        $path=Phase7dPlan::imagePath($uploads,$image['reference'],$image['sha256']);$rootReal=realpath($uploads);
        if(filesize($path)!==73||hash('sha256',substr($path,strlen($rootReal)))!==$image['path_key']||!unlink($path))FixtureDatabaseState::refuse();
        unset($expectedFiles[$image['path_key']]);$removed[]=$image;$record('image_removed',$image);
    }
    if(Phase7dPlan::fileMap($uploads)!==$s['files'])FixtureDatabaseState::refuse();
    $observe=static function(string $mode):array{
        $command=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','display_errors=0','-d','zend.exception_ignore_args=1',__DIR__.'/Phase7frPostReadOnly.php',$mode];
        $pipes=[];$child=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);if(!is_resource($child))FixtureDatabaseState::refuse();
        fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($child);
        if($exit!==0||$stderr!==''||strlen($stdout)>65536)FixtureDatabaseState::refuse();$r=json_decode($stdout,true,512,JSON_THROW_ON_ERROR);
        if(($r['verification']??'')!=='PASS'||$r['phase']!==$mode||$r['run']!==Phase7frRecoveryPlan::RUN)FixtureDatabaseState::refuse();return $r;
    };
    $stage='independent_preservation';$independent=$observe('--after-cleanup');$checkLease();
    $record('files_cleanup_verified',['removed_images'=>$removed,'independent_preservation'=>$independent]);
    // The exact lease marker and exclusive recovery receipt block another run.
    // Take the source byte lock only for archival, after the independent process
    // has read and verified the still-active marker on Windows.
    $stage='lease_archive';if(!flock($lease,LOCK_EX|LOCK_NB))FixtureDatabaseState::refuse();$leaseLocked=true;$checkLease();
    $leaseHash=Phase7frRecoveryApply::archiveLease($source,$archive,$lease,$checkLease);$leaseLocked=false;
    $record('lease_archived',['sha256'=>$leaseHash,'bytes'=>32,'basename'=>'phase7d-active.lock.completed']);
    $stage='post_archive_verification';$final=$observe('--after-archive');
    $summary=['cleanup'=>'PASS','run'=>Phase7frRecoveryPlan::RUN,'database'=>'127.0.0.1:3307/oroconnect_func_test','deleted_rows'=>$preflight['deletes'],'deleted_row_count'=>15,
        'removed_images'=>$removed,'retained_history'=>$preflight['retained_history'],'all_original_rows_unchanged'=>true,'original_file_count'=>376,'original_files_unchanged'=>true,
        'before_row_manifest_sha256'=>Phase7frRecoveryPlan::CURRENT,'after_row_manifest_sha256'=>$after['after_row_manifest_sha256'],'upload_manifest_sha256'=>Phase7frRecoveryPlan::FILES,
        'independent_preservation'=>$independent,'final_verification'=>$final,'lease_archive_sha256'=>$leaseHash,'active_lease_absent'=>!file_exists($source),'owned_roots_absent'=>true];
    $record('complete',['after_row_manifest_sha256'=>$after['after_row_manifest_sha256'],'upload_manifest_sha256'=>Phase7frRecoveryPlan::FILES]);
    $receiptHash=$receipt->hash();$receipt->close();$receipt=null;if(hash_file('sha256',$root.'/phase7fr-recovery.jsonl')!==$receiptHash)FixtureDatabaseState::refuse();
    $summary['recovery_receipt_sha256']=$receiptHash;$bytes=json_encode($summary,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);$h=fopen($root.'/phase7fr-recovery-result.json','x+b');if(!$h)FixtureDatabaseState::refuse();
    try{if(fwrite($h,$bytes)!==strlen($bytes))FixtureDatabaseState::refuse();Phase7dRecoveryApply::sync($h);}finally{fclose($h);}
    if(Phase7dRecoveryPlan::readEvidenceFile($root.'/phase7fr-recovery-result.json')!==$bytes)FixtureDatabaseState::refuse();$summary['recovery_result_sha256']=hash('sha256',$bytes);
    echo json_encode($summary,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['cleanup'=>'STOPPED','stage'=>$stage,'code'=>'RECOVERY_STOP_PRESERVE_EVIDENCE','no_retry'=>true]),PHP_EOL;exit(1);}
finally{if($receipt instanceof Phase7dRecoveryReceipt)$receipt->close();if(is_resource($lease)){if($leaseLocked)flock($lease,LOCK_UN);fclose($lease);}}

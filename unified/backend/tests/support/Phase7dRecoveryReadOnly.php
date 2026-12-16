<?php
declare(strict_types=1);
// Read-only preview only. No apply flag, transaction, SQL write, HTTP, session or file write.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Recovery preview unavailable');});
$stage='arguments';
try{
    if(count($argv)!==1)throw new RuntimeException('Preview accepts no arguments');
    require_once __DIR__.'/Phase7dRecoveryPlan.php';
    require_once __DIR__.'/FunctionalDatabase.php';require_once __DIR__.'/FixtureDatabaseState.php';
    $stage='pinned_evidence';$root='C:/xampp/apache/oroconnect-local-approval';
    require_once __DIR__.'/../../synthetic/apache/LocalApacheEnvironment.php';
    LocalApacheEnvironment::assertPrivateDirectory($root);$runRoot=$root.'/phase7d-'.Phase7dRecoveryPlan::RUN;LocalApacheEnvironment::assertPrivateDirectory($runRoot);
    $read=static fn(string $path):string=>Phase7dRecoveryPlan::readEvidenceFile($path);
    if($read($root.'/phase7d-active.lock')!==Phase7dRecoveryPlan::RUN)throw new RuntimeException('Lease mismatch');
    $evidence=Phase7dRecoveryPlan::decodePinned($read($runRoot.'/journal.jsonl'),$read($runRoot.'/http-failure.json'));
    $stage='identity';$pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $admin=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',getenv('OROCONNECT_SNAPSHOT_DB_USER')?:'root',(string)(getenv('OROCONNECT_SNAPSHOT_DB_PASS')?:''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    FixtureDatabaseState::identity($admin);
    $stage='transaction_settings';$settings=$pdo->query('SELECT @@session.tx_isolation AS isolation_level,@@autocommit AS autocommit_mode,@@innodb_locks_unsafe_for_binlog AS unsafe_gap_locks')->fetch(PDO::FETCH_ASSOC);
    if(!in_array($settings['isolation_level'],['REPEATABLE-READ','SERIALIZABLE'],true)||(int)$settings['autocommit_mode']!==1||(int)$settings['unsafe_gap_locks']!==0)throw new RuntimeException('Unsafe future locking prerequisite');
    $stage='metadata_visibility';$who=explode('@',(string)$admin->query('SELECT CURRENT_USER()')->fetchColumn(),2);
    if(count($who)!==2)throw new RuntimeException('Metadata principal unavailable');
    $q=$admin->prepare('SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=?');$q->execute(["'".$who[0]."'@'".$who[1]."'"]);
    if(array_diff(['SELECT','PROCESS','TRIGGER'],$q->fetchAll(PDO::FETCH_COLUMN)))throw new RuntimeException('Incomplete metadata visibility');
    $sql='SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME';
    $keys=$admin->query($sql)->fetchAll(PDO::FETCH_ASSOC);if($keys!==$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC))throw new RuntimeException('Metadata visibility mismatch');
    $stage='activity';$active=(int)$admin->query('SELECT COUNT(*) FROM information_schema.innodb_trx')->fetchColumn();
    $busy=(int)$admin->query("SELECT COUNT(*) FROM information_schema.processlist WHERE ID<>CONNECTION_ID() AND COMMAND NOT IN ('Sleep','Daemon')")->fetchColumn();
    if($active!==0||$busy!==0)throw new RuntimeException('Competing database activity');
    $stage='receipt_ownership';$rows=FixtureDatabaseState::read($pdo);$plan=Phase7dRecoveryPlan::assess($evidence,$rows);
    $stage='backlinks';$links=Phase7dRecoveryPlan::readBacklinks($pdo,$plan['owned']);
    $stage='file_preservation';$uploads=oroconnect_func_load_config()['upload_root'];$files=Phase7dPlan::fileMap($uploads);
    Phase7dRecoveryPlan::assertFileMap($evidence['last'],$files);$images=Phase7dRecoveryPlan::inspectImages($uploads,$evidence['last'],$rows);
    $stage='phase7c';$pointer=dirname(__DIR__,2).'/uploads_func_test/phase6b-current.json';
    if(hash_file('sha256',$pointer)!=='40c0bf12b7f1bb62398bdf9048b20f511365a7a69213f16fa3e5bcbd1a1ac1f0')throw new RuntimeException('Phase7C changed');
    $p=json_decode($read($pointer),true,512,JSON_THROW_ON_ERROR);
    if(hash_file('sha256',$p['runtime_path'].'/phase7c-http-evidence.json')!=='2d8f7a17f48ff74ef7cd4b286a90ba318d86c11728e3bfaed4476867ff121664')throw new RuntimeException('Phase7C evidence changed');
    $stage='final_consistency';if(FixtureDatabaseState::hashes(FixtureDatabaseState::read($pdo))!==$evidence['last']['last']||Phase7dPlan::fileMap($uploads)!==$files)throw new RuntimeException('State changed during preview');
    if(hash_file('sha256',$runRoot.'/journal.jsonl')!==Phase7dRecoveryPlan::JOURNAL||hash_file('sha256',$runRoot.'/http-failure.json')!==Phase7dRecoveryPlan::FAILURE||$read($root.'/phase7d-active.lock')!==Phase7dRecoveryPlan::RUN)throw new RuntimeException('Evidence changed during preview');
    $digest=static fn(array $value):string=>hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));
    echo json_encode(['recovery'=>'READY_FOR_SEPARATE_CLEANUP_AUTHORIZATION','mode'=>'READ_ONLY_PLAN_ONLY','queries'=>'SELECT_only','database'=>'127.0.0.1:3307/oroconnect_func_test',
        'metadata_visibility_verified'=>true,'foreign_key_references_visible'=>count($keys),'active_transactions'=>$active,'other_busy_connections'=>$busy,
        'transaction_settings'=>$settings,
        'backlinks'=>$links,'all_original_rows_unchanged'=>true,'all_376_original_file_hashes_unchanged'=>true,
        'proposed_deletions'=>$plan['deletes'],'proposed_database_delete_count'=>count($plan['deletes']),'proposed_owned_images'=>$images,
        'preserved_rate_event_ids'=>array_keys($plan['retained']['rate_limit_events']),'preserved_null_user_otp_audit_ids'=>array_keys($plan['retained']['notification_logs']),
        'current_table_counts'=>array_map('count',$rows),'expected_after_cleanup_counts'=>array_map('count',$plan['expected_after']),
        'original_row_manifest_sha256'=>$digest($evidence['last']['baseline']),'current_row_manifest_sha256'=>$digest(Phase7dPlan::hashes($rows)),
        'expected_after_cleanup_row_manifest_sha256'=>$digest($plan['expected_after']),
        'current_upload_manifest_sha256'=>$digest($files),'expected_after_cleanup_upload_manifest_sha256'=>$digest($evidence['last']['files']),
        'journal_sha256'=>Phase7dRecoveryPlan::JOURNAL,'failure_metadata_sha256'=>Phase7dRecoveryPlan::FAILURE,'lease_retained'=>true,'cleanup_performed'=>false,'writes_executed'=>0],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['recovery'=>'BLOCKED','stage'=>$stage,'code'=>'RECOVERY_PREVIEW_REFUSED','cleanup_performed'=>false]),PHP_EOL;exit(1);}

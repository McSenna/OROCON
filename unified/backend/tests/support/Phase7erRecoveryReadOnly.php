<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Recovery preview refused');});
$stage='arguments';
try{
    if(count($argv)!==1)throw new RuntimeException('Preview has no apply action');
    $stage='pinned_observation';
    $state=(static function():array{
        $argv=[__DIR__.'/Phase7eAttemptReadOnly.php'];ob_start();
        try{require __DIR__.'/Phase7eAttemptReadOnly.php';$text=ob_get_contents();}finally{ob_end_clean();}
        $summary=json_decode($text,true,512,JSON_THROW_ON_ERROR);
        if(($summary['observation']??'')!=='PASS')throw new RuntimeException('Pinned observation required');
        return compact('summary','pdo','rows','baseline','last','baseFiles','files','root','base','run');
    })();
    $summary=$state['summary'];$pdo=$state['pdo'];$rows=$state['rows'];
    $stage='metadata_identity';
    $admin=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',getenv('OROCONNECT_SNAPSHOT_DB_USER')?:'root',
        (string)(getenv('OROCONNECT_SNAPSHOT_DB_PASS')?:''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    FixtureDatabaseState::identity($admin);
    $stage='metadata_visibility';$who=explode('@',(string)$admin->query('SELECT CURRENT_USER()')->fetchColumn(),2);
    if(count($who)!==2)throw new RuntimeException('Unknown visibility');
    $q=$admin->prepare('SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=?');$q->execute(["'".$who[0]."'@'".$who[1]."'"]);
    if(array_diff(['SELECT','PROCESS','TRIGGER'],$q->fetchAll(PDO::FETCH_COLUMN)))throw new RuntimeException('Metadata visibility incomplete');
    $sql="SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND referenced_table_schema=DATABASE() ORDER BY TABLE_NAME,COLUMN_NAME";
    $keys=$admin->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    if(count($keys)!==33||$keys!==$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC))throw new RuntimeException('Reviewed schema differs');
    $stage='transaction_and_activity';
    $settings=$admin->query('SELECT @@autocommit AS ac,@@innodb_locks_unsafe_for_binlog AS unsafe')->fetch(PDO::FETCH_ASSOC);
    if((int)$settings['ac']!==1||(int)$settings['unsafe']!==0)throw new RuntimeException('Transaction settings');
    $active=(int)$admin->query('SELECT COUNT(*) FROM information_schema.innodb_trx')->fetchColumn();
    $busy=(int)$admin->query("SELECT COUNT(*) FROM information_schema.processlist WHERE ID<>CONNECTION_ID() AND COMMAND NOT IN ('Sleep','Daemon')")->fetchColumn();
    if($active!==0||$busy!==0)throw new RuntimeException('Competing database activity');
    $stage='exact_scope';$owned=$summary['read_only_owned_inventory'];
    if($owned!==['registration_email_otps'=>[703],'residents'=>[1561]]||$summary['original_files_verified']!==376||$state['files']!==$state['baseFiles'])throw new RuntimeException('Scope differs');
    $expected=$state['baseline'];
    foreach($summary['retained_history'] as $table=>$items){
        if(array_intersect_key($expected[$table],$items)!==[])throw new RuntimeException('History overlaps baseline');
        $expected[$table]+=$items;ksort($expected[$table],SORT_NUMERIC);
    }ksort($expected);
    $stage='future_archive';$lease=$state['base'].'/phase7d-active.lock';
    foreach(['phase7d-active.lock.recovered','phase7er-recovery.jsonl','phase7er-recovery-result.json'] as $name)
        if(file_exists($state['root'].'/'.$name)||is_link($state['root'].'/'.$name))throw new RuntimeException('Recovery artifact already exists');
    $stage='final_consistency';
    if(FixtureDatabaseState::hashes(FixtureDatabaseState::read($pdo))!==$state['last']['last']
        ||Phase7dPlan::fileMap(oroconnect_func_load_config()['upload_root'])!==$state['baseFiles']
        ||Phase7dRecoveryPlan::readEvidenceFile($lease)!==$state['run']
        ||hash('sha256',Phase7dRecoveryPlan::readEvidenceFile($state['root'].'/journal.jsonl'))!==$summary['journal_sha256']
        ||hash('sha256',Phase7dRecoveryPlan::readEvidenceFile($state['root'].'/http-failure.json'))!==$summary['http_failure_sha256'])throw new RuntimeException('State changed during preview');
    $deletes=[];foreach(['residents'=>1561,'registration_email_otps'=>703] as $table=>$id)$deletes[]=['table'=>$table,'id'=>$id,'row_sha256'=>$summary['added_row_ids_and_hashes'][$table][$id],'expected_affected_rows'=>1];
    echo json_encode(['recovery_preview'=>'READY','execution_authorized'=>false,'cleanup_performed'=>false,'database_writes'=>0,
        'database'=>'127.0.0.1:3307/oroconnect_func_test','run'=>$state['run'],'proposed_deletes'=>$deletes,'proposed_image_deletions'=>0,
        'retained_history'=>$summary['retained_history'],'backlinks'=>$summary['backlinks'],'metadata_fk_count'=>count($keys),
        'active_transactions'=>$active,'other_busy_connections'=>$busy,'all_original_rows_unchanged'=>true,'all_376_original_file_hashes_unchanged'=>true,
        'current_row_manifest_sha256'=>$summary['row_manifest_sha256'],'expected_after_cleanup_row_manifest_sha256'=>hash('sha256',json_encode($expected,JSON_THROW_ON_ERROR)),
        'unchanged_upload_manifest_sha256'=>$summary['upload_manifest_sha256'],'lease_present'=>true,'archive_target_absent'=>true,
        'lease_bytes_sha256'=>hash('sha256',$state['run']),'journal_sha256'=>$summary['journal_sha256'],'http_failure_sha256'=>$summary['http_failure_sha256'],
        'phase7c_unchanged'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['recovery_preview'=>'BLOCKED','stage'=>$stage,'code'=>'READ_ONLY_RECOVERY_REFUSED','cleanup_performed'=>false]),PHP_EOL;exit(1);}

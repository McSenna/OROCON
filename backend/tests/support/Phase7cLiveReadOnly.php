<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
require_once __DIR__.'/Phase7cDiagnostic.php';
ini_set('display_errors','0');
set_error_handler(static function(): never { throw new RuntimeException('Verification operation failed.'); });
// Verification observer only: every SQL statement below is SELECT. Never launches a test or deletes anything.

function live7cFiles(string $root): array {
    return Phase7cReconciliation::scan($root)[0];
}
$stage='arguments';$safety=[];
try {
    Phase7cDiagnostic::at('bootstrap');
    require_once __DIR__.'/FunctionalDatabase.php';
    require_once __DIR__.'/FixtureDatabaseState.php';
    require_once __DIR__.'/Phase7cReconciliation.php';
    require_once __DIR__.'/../../services/RegistrationAutoApprovalPolicy.php';
    $mode=$argv[1]??'';
    if ($mode==='transport') {
        $ok=!extension_loaded('curl') && !extension_loaded('sockets');
        foreach (['mail','curl_exec','stream_socket_client','fsockopen','pfsockopen'] as $f) $ok=$ok && !function_exists($f);
        if (!$ok) throw new RuntimeException('Transport guard unavailable.');
        echo json_encode(['transport_probe'=>'PASS','provider_delivery_functions_disabled'=>true,'curl_and_sockets_extensions_absent'=>true]),PHP_EOL;exit;
    }
    Phase7cDiagnostic::at('observer_arguments');
    if (!in_array($mode,['capture','check','snapshot-check'],true)) throw new RuntimeException('Unsupported read-only mode.');
    if($mode==='check' && !Phase7cReconciliation::knownAnchor($argv[3]??'')) throw new RuntimeException('Pinned anchor required.');
    if($mode==='snapshot-check' && isset($argv[4]))throw new RuntimeException('Generic snapshots cannot reconcile retained history.');
    Phase7cDiagnostic::at('database_identity');
    $stage='functional_identity';$pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);$config=oroconnect_func_load_config();
    $stage='session_and_budget';
    $identity=$pdo->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir,@@version AS version,@@session.tx_isolation AS isolation_level,@@autocommit AS autocommit,@@innodb_locks_unsafe_for_binlog AS unsafe_gap_locks')->fetch(PDO::FETCH_ASSOC);
    if ((int)$identity['autocommit']!==1 || (int)$identity['unsafe_gap_locks']!==0) throw new RuntimeException('Transaction prerequisite refused.');
    $ipKey='ip:'.hash('sha256','127.0.0.1');
    $q=$pdo->prepare("SELECT COUNT(*) FROM rate_limit_events WHERE scope='registration_submit' AND subject_key=:ip AND created_at>=DATE_SUB(NOW(),INTERVAL 3600 SECOND)");$q->execute(['ip'=>$ipKey]);$budget=(int)$q->fetchColumn();
    $ordinaryDisabled=RegistrationAutoApprovalPolicy::AUTOMATIC_APPROVAL_ENABLED===false && !RegistrationAutoApprovalPolicy::isEnabled();
    if (!$ordinaryDisabled) throw new RuntimeException('Ordinary approval must remain disabled.');
    Phase7cDiagnostic::at('observer_rows');
    $stage='functional_row_baseline';$rows=FixtureDatabaseState::read($pdo);$hashes=FixtureDatabaseState::hashes($rows);
    $stage='upload_file_baseline';$files=live7cFiles($config['upload_root']);
    $base=['tables'=>$hashes,'files'=>$files];
    if ($mode==='capture') {
        Phase7cDiagnostic::at('database_identity');
        // Existing isolated administrative read path, independently fixed to the functional target.
        $stage='administrative_metadata_connection';$admin=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
            getenv('OROCONNECT_SNAPSHOT_DB_USER')?:'root',(string)(getenv('OROCONNECT_SNAPSHOT_DB_PASS')?:''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        FixtureDatabaseState::identity($admin);
        $stage='global_metadata_visibility';$account=explode('@',(string)$admin->query('SELECT CURRENT_USER()')->fetchColumn(),2);
        if (count($account)!==2) throw new RuntimeException('Administrative metadata visibility unknown.');
        $grantee="'".$account[0]."'@'".$account[1]."'";
        $q=$admin->prepare('SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=:grantee');$q->execute(['grantee'=>$grantee]);
        if (array_diff(['SELECT','PROCESS','TRIGGER'],$q->fetchAll(PDO::FETCH_COLUMN))!==[]) throw new RuntimeException('Insufficient global metadata visibility.');
        $stage='schema_and_activity';$cross=(int)$admin->query("SELECT COUNT(*) FROM information_schema.key_column_usage WHERE (table_schema=DATABASE() AND referenced_table_schema IS NOT NULL AND referenced_table_schema<>DATABASE()) OR (referenced_table_schema=DATABASE() AND table_schema<>DATABASE())")->fetchColumn();
        $triggers=(int)$admin->query('SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE()')->fetchColumn();
        $engines=(int)$admin->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' AND (engine IS NULL OR engine<>'InnoDB')")->fetchColumn();
        $foreign=$admin->query('SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,COLUMN_NAME')->fetchAll(PDO::FETCH_ASSOC);
        $visible=$pdo->query('SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,COLUMN_NAME')->fetchAll(PDO::FETCH_ASSOC);
        $active=(int)$admin->query('SELECT COUNT(*) FROM information_schema.innodb_trx')->fetchColumn();
        $busy=(int)$admin->query("SELECT COUNT(*) FROM information_schema.processlist WHERE ID<>CONNECTION_ID() AND COMMAND NOT IN ('Sleep','Daemon')")->fetchColumn();
        $official=(int)$pdo->query("SELECT COUNT(*) FROM residents WHERE record_source='existing_system'")->fetchColumn();
        $safety=['cross_schema_foreign_keys'=>$cross,'triggers'=>$triggers,'non_innodb_tables'=>$engines,'fk_metadata_matches'=>$foreign===$visible,
            'active_transactions'=>$active,'other_busy_connections'=>$busy,'official_source_functional_residents'=>$official,'loopback_ip_events_used'=>$budget];
        if ($cross!==0 || $triggers!==0 || $engines!==0 || $foreign!==$visible || $active!==0 || $busy!==0 || $official!==0 || $budget!==0) throw new RuntimeException('Read-only safety or ten-event natural budget prerequisite refused.');
        Phase7cDiagnostic::at('original_baseline');
        $stage='private_baseline_file';
        $dir=sys_get_temp_dir().'/oroconnect_phase7c_live_'.bin2hex(random_bytes(8));
        if (!mkdir($dir,0700)) throw new RuntimeException('Cannot store private baseline.');
        $path=$dir.'/baseline.json';$bytes=json_encode($base,JSON_THROW_ON_ERROR);$h=fopen($path,'x+b');
        if (!$h) throw new RuntimeException('Cannot persist private baseline.');
        try { if (fwrite($h,$bytes)!==strlen($bytes) || !fflush($h)) throw new RuntimeException('Baseline persistence unconfirmed.'); } finally { fclose($h); }
        echo json_encode(['preflight'=>'PASS','identity'=>$identity,'global_metadata_visibility'=>'confirmed','cross_schema_foreign_keys'=>$cross,'triggers'=>$triggers,'non_innodb_tables'=>$engines,'foreign_keys_visible'=>count($foreign),
            'active_transactions'=>$active,'other_busy_connections'=>$busy,'official_source_functional_residents'=>$official,'loopback_ip_events_used'=>$budget,'natural_ip_slots_available'=>10-$budget,
            'ordinary_automatic_approval'=>'disabled','table_counts'=>array_map('count',$rows),'baseline_path'=>$path,'baseline_sha256'=>hash('sha256',$bytes),'private_upload_files'=>count($files)],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),PHP_EOL;exit;
    }
    Phase7cDiagnostic::at('observer_anchor');
    $path=$argv[2]??'';$expected=$argv[3]??'';$allowRetained=($argv[4]??'')==='otp-retained';
    if(isset($argv[4]) && !$allowRetained)throw new RuntimeException('Unknown retained-history option.');
    $dir=realpath(dirname($path));$temp=realpath(sys_get_temp_dir());
    if (!$dir || !$temp || dirname($dir)!==$temp || !preg_match('/^oroconnect_phase7c_live_[a-f0-9]{16}$/D',basename($dir))
        || basename($path)!=='baseline.json' || is_link($path) || !is_file($path)) throw new RuntimeException('Unknown baseline ownership.');
    $bytes=file_get_contents($path);
    if ($bytes===false || !hash_equals($expected,hash('sha256',$bytes))) throw new RuntimeException('Baseline receipt mismatch.');
    $before=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
    $reconciliation=$mode==='check'?Phase7cReconciliation::load():null;
    if ($reconciliation!==null) $reconciliation->assertRows($rows);
    Phase7cDiagnostic::at('original_rows');
    if (array_keys($before['tables'])!==array_keys($hashes)) throw new RuntimeException('Schema changed.');
    $extras=[];
    foreach ($before['tables'] as $t=>$items) {
        foreach ($items as $id=>$hash) if (($hashes[$t][$id]??null)!==$hash) throw new RuntimeException('Original functional row changed.');
        $extras[$t]=array_keys(array_diff_key($hashes[$t],$items));
    }
    Phase7cDiagnostic::at('retained_history');
    $unexpected=[];$retained=[];
    foreach ($extras as $t=>$ids) {
        if ($ids===[]) continue;
        if (!$allowRetained || $t!=='rate_limit_events') { $unexpected[$t]=count($ids);continue; }
        $ipEvents=0;$emailEvents=0;
        foreach ($ids as $id) {
            $r=$rows[$t][$id];
            if ($reconciliation===null || !$reconciliation->permitsRate($r)) throw new RuntimeException('Unknown retained rate event.');
            if ($r['scope']==='registration_submit') $ipEvents++;else $emailEvents++;
        }
        if ($ipEvents!==10 || $emailEvents!==10) throw new RuntimeException('Unexpected retained event counts.');
        $retained=['rate_limit_events'=>count($ids),'registration_submit'=>10,'registration_email'=>10];
    }
    $filesUnchanged=$before['files']===$files;
    $filesReconciled=Phase7cReconciliation::observerFiles($mode,$expected,$before['files'],$files,static function()use($reconciliation,$config,$before):void{
        if($reconciliation===null)throw new RuntimeException('Pinned verifier unavailable.');
        $reconciliation->verifyFiles($config['upload_root'],$before['files']);
    });
    $ok=$unexpected===[] && ($filesUnchanged || $filesReconciled);
    $nextBudget=null;
    if ($budget>6) {
        $offset=$budget-7; // this many earliest rows precede the event whose expiry frees the fourth slot
        $q=$pdo->prepare("SELECT DATE_ADD(created_at,INTERVAL 3601 SECOND) FROM rate_limit_events WHERE scope='registration_submit' AND subject_key=:ip AND created_at>=DATE_SUB(NOW(),INTERVAL 3600 SECOND) ORDER BY created_at,id LIMIT ".$offset.',1');
        $q->execute(['ip'=>$ipKey]);$nextBudget=$q->fetchColumn();
    }
    $clock=$pdo->query('SELECT NOW() AS database_now,@@session.time_zone AS session_time_zone,@@system_time_zone AS system_time_zone')->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['verification'=>$ok?'PASS':'FAIL','verification_scope'=>$mode==='check'?'pinned_phase7c_reconciliation':'generic_snapshot_only','original_functional_records_unchanged'=>true,'unexpected_new_rows'=>$unexpected,'documented_retained_artifacts'=>$retained,
        'upload_files_unchanged'=>$filesUnchanged,'exact_reconciled_runtime_changes_verified'=>$filesReconciled,'table_counts'=>array_map('count',$rows),'owned_account_resident_challenge_tables_restored'=>$mode==='check'?array_intersect(['users','residents','registration_email_otps'],array_keys($unexpected))===[]:null,
        'loopback_ip_events_used'=>$budget,'earliest_four_slots_if_no_new_events'=>$nextBudget,'clock'=>$clock,'ordinary_automatic_approval'=>'disabled'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),PHP_EOL;
    exit($ok?0:1);
} catch (Throwable $e) {
    echo json_encode(Phase7cDiagnostic::failure()),PHP_EOL;exit(2);
}

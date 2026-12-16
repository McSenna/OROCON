<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') {http_response_code(403);exit;}
ini_set('display_errors','0');
set_error_handler(static function():never{throw new RuntimeException('Read-only operation unavailable');});
$stage='bootstrap';
try{
    require_once __DIR__.'/FunctionalDatabase.php';
    require_once __DIR__.'/FixtureDatabaseState.php';
    require_once __DIR__.'/Phase7cReconciliation.php';
    require_once __DIR__.'/../../synthetic/apache/Phase7dPlan.php';
    $pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $stage='metadata_identity';
    $admin=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',getenv('OROCONNECT_SNAPSHOT_DB_USER')?:'root',(string)(getenv('OROCONNECT_SNAPSHOT_DB_PASS')?:''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    FixtureDatabaseState::identity($admin);
    $who=explode('@',(string)$admin->query('SELECT CURRENT_USER()')->fetchColumn(),2);
    if(count($who)!==2)throw new RuntimeException('Unknown metadata visibility');
    $q=$admin->prepare('SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=?');$q->execute(["'".$who[0]."'@'".$who[1]."'"]);
    if(array_diff(['SELECT','PROCESS','TRIGGER'],$q->fetchAll(PDO::FETCH_COLUMN)))throw new RuntimeException('Metadata visibility incomplete');
    $stage='dedicated_privileges';
    $who=explode('@',(string)$pdo->query('SELECT CURRENT_USER()')->fetchColumn(),2);
    if(count($who)!==2||$who[0]!=='oroconnect_func')throw new RuntimeException('Dedicated account required');
    $grantee="'".$who[0]."'@'".$who[1]."'";
    $role=$pdo->query('SELECT CURRENT_ROLE()')->fetchColumn();
    if(!in_array($role,[null,false,'NULL','NONE'],true))throw new RuntimeException('Unreviewed role');
    foreach([
        "SELECT COUNT(*) FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=? AND PRIVILEGE_TYPE NOT IN ('USAGE','SELECT')",
        "SELECT COUNT(*) FROM information_schema.SCHEMA_PRIVILEGES WHERE GRANTEE=? AND TABLE_SCHEMA<>'oroconnect_func_test' AND PRIVILEGE_TYPE<>'SELECT'",
        "SELECT COUNT(*) FROM information_schema.TABLE_PRIVILEGES WHERE GRANTEE=? AND TABLE_SCHEMA<>'oroconnect_func_test' AND PRIVILEGE_TYPE<>'SELECT'",
        "SELECT COUNT(*) FROM information_schema.COLUMN_PRIVILEGES WHERE GRANTEE=? AND TABLE_SCHEMA<>'oroconnect_func_test' AND PRIVILEGE_TYPE<>'SELECT'",
    ] as $sql){$q=$admin->prepare($sql);$q->execute([$grantee]);if((int)$q->fetchColumn()!==0)throw new RuntimeException('Protected write grant refused');}
    $stage='activity_and_budget';
    $active=(int)$admin->query('SELECT COUNT(*) FROM information_schema.innodb_trx')->fetchColumn();
    $busy=(int)$admin->query("SELECT COUNT(*) FROM information_schema.processlist WHERE ID<>CONNECTION_ID() AND COMMAND NOT IN ('Sleep','Daemon')")->fetchColumn();
    if($active!==0||$busy!==0)throw new RuntimeException('Competing database activity');
    $ip='ip:'.hash('sha256','127.0.0.1');$q=$pdo->prepare("SELECT COUNT(*) FROM rate_limit_events WHERE scope='registration_submit' AND subject_key=? AND created_at>=DATE_SUB(NOW(),INTERVAL 3600 SECOND)");$q->execute([$ip]);$used=(int)$q->fetchColumn();
    // Cleanup rechecks identity/metadata, not capacity for registrations that have already completed.
    $beforeRegistration=!($phase7dCleanupMetadataOnly??false);
    if(!Phase7dPlan::budgetAllows($used,$beforeRegistration))throw new RuntimeException('Four natural slots required');
    if((int)$pdo->query("SELECT COUNT(*) FROM residents WHERE record_source='existing_system'")->fetchColumn()!==0)throw new RuntimeException('Official-source functional rows refused');
    $stage='phase7c_preservation';
    $pointer=dirname(__DIR__,2).'/uploads_func_test/phase6b-current.json';
    if(hash_file('sha256',$pointer)!=='40c0bf12b7f1bb62398bdf9048b20f511365a7a69213f16fa3e5bcbd1a1ac1f0')throw new RuntimeException('Phase7C pointer changed');
    $p=json_decode(file_get_contents($pointer),true,512,JSON_THROW_ON_ERROR);
    if($p['run_id']!=='2edc1477b01d4fb482d4f68ac00717e4')throw new RuntimeException('Unknown previous runtime');
    $grant=json_decode(file_get_contents($p['runtime_path'].'/phase7b-grant.json'),true,512,JSON_THROW_ON_ERROR);
    $fixtures=json_decode(file_get_contents($p['runtime_path'].'/phase7b-fixtures.json'),true,512,JSON_THROW_ON_ERROR);
    if(($grant['scope']??'')!=='revoked'||($fixtures['state']??'')!=='cleaned')throw new RuntimeException('Phase7C not inactive');
    if(hash_file('sha256',$p['runtime_path'].'/phase7c-http-evidence.json')!=='2d8f7a17f48ff74ef7cd4b286a90ba318d86c11728e3bfaed4476867ff121664')throw new RuntimeException('Phase7C evidence changed');
    $stage='baseline';
    $rows=FixtureDatabaseState::read($pdo);[$files]=Phase7cReconciliation::scan(oroconnect_func_load_config()['upload_root']);
    $rowDigest=hash('sha256',json_encode(FixtureDatabaseState::hashes($rows),JSON_THROW_ON_ERROR));
    $fileDigest=hash('sha256',json_encode($files,JSON_THROW_ON_ERROR));
    if($beforeRegistration&&($rowDigest!=='3079321dd73a0c1ee2cd7456afff6a008fdb8cddca7d1a87f63a8aefdbff5186'||$fileDigest!=='61299216d14f68d077ad4710c574d5461e416eadf421841ff1d85ae129c36d27'))throw new RuntimeException('Current preservation reference changed');
    echo json_encode(['preflight'=>'PASS','queries'=>'SELECT_only','database'=>'127.0.0.1:3307/oroconnect_func_test',
        'dedicated_account_protected_write_grants'=>0,'active_transactions'=>$active,'other_busy_connections'=>$busy,
        'natural_registration_slots'=>max(0,10-$used),'required_slots'=>$beforeRegistration?4:0,'phase7c_revoked_cleaned_and_unchanged'=>true,
        'table_counts'=>array_map('count',$rows),'row_baseline_sha256'=>$rowDigest,
        'upload_file_count'=>count($files),'upload_manifest_sha256'=>$fileDigest],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['preflight'=>'BLOCKED','stage'=>$stage,'code'=>'SAFETY_PREREQUISITE_FAILED']),PHP_EOL;exit(1);}

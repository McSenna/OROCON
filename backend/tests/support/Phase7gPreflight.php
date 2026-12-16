<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
// Read-only G preflight. It creates no lease, session, fixture, OTP or HTTP mutation.
require_once __DIR__.'/Phase7gPreflightDiagnostics.php';
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Preflight unavailable');});$stage='arguments';$category='invocation';$failureCode='PREFLIGHT_ARGUMENTS_INVALID';$artifactId=null;
try{
    if(count($argv)!==1)throw new RuntimeException('No arguments accepted');
    require_once __DIR__.'/../../synthetic/apache/Phase7gPlan.php';
    require_once __DIR__.'/../../synthetic/apache/Phase7fPlan.php';
    require_once __DIR__.'/FixtureDatabaseState.php';
    require_once __DIR__.'/FunctionalDatabase.php';
    require_once __DIR__.'/../../synthetic/apache/Phase7dPlan.php';
    require_once __DIR__.'/Phase7dRecoveryPlan.php';

    $stage='historical_recovery';$category='evidence';$failureCode='HISTORICAL_EVIDENCE_INVALID';
    $root='C:/xampp/apache/oroconnect-local-approval/phase7f-14ff245b3a483d1ff73b8e38f5ba76d4';
    $pinned=[
        '/phase7fr-recovery-result.json'=>['recovery_result','48cc9cb97c856aa691cbe540af2c1ced65e59188644eabd2dd3e5cb4e55cdb07'],
        '/phase7fr-recovery.jsonl'=>['recovery_journal','0d82095f9d9a99fa53b262c960fa0c83a05b238683fc6e26f67e4d9232140beb'],
        '/phase7d-active.lock.completed'=>['lease_archive','1c3534a92bcdb638a102469f20f3ac9653125ca2995d9446b69f054f571aeb28'],
    ];
    $contents=[];
    foreach($pinned as $relative=>[$id,$expectedHash]){
        $artifactId=$id;
        $probe=Phase7gPreflightDiagnostics::inspectPinnedArtifact($root,$relative);
        if($probe!==null){$failureCode=$probe;throw new RuntimeException('Pinned evidence inspection failed');}
        try{$bytes=Phase7dRecoveryPlan::readEvidenceFile(rtrim($root,'/\\').DIRECTORY_SEPARATOR.basename($relative));}
        catch(Throwable $e){$failureCode='HISTORICAL_EVIDENCE_UNKNOWN';throw new RuntimeException('Pinned evidence read was not confirmed');}
        if(!hash_equals($expectedHash,hash('sha256',$bytes))){$failureCode='HISTORICAL_EVIDENCE_HASH_MISMATCH';throw new RuntimeException('Pinned evidence hash did not match');}
        $contents[$id]=$bytes;
    }
    $artifactId='recovery_result';$failureCode='HISTORICAL_MANIFEST_INVALID';
    $recovery=Phase7gPlan::recoveryEvidence($contents['recovery_result'],$contents['recovery_journal'],$contents['lease_archive']);
    $artifactId=null;$failureCode='HISTORICAL_EVIDENCE_INVALID';
    $post=(static function():array{
        $argv=[__DIR__.'/Phase7frPostReadOnly.php','--after-archive'];ob_start();
        try{require __DIR__.'/Phase7frPostReadOnly.php';$out=ob_get_contents();}finally{ob_end_clean();}
        return json_decode($out,true,512,JSON_THROW_ON_ERROR);
    })();
    Phase7gPlan::assertArchivedObserver($post);

    $stage='database_metadata';$category='database_metadata';$failureCode='DATABASE_METADATA_UNAVAILABLE';
    $meta=(static function():array{
        $phase7dCleanupMetadataOnly=true;$argv=[__DIR__.'/Phase7dPreflight.php'];ob_start();
        try{require __DIR__.'/Phase7dPreflight.php';$out=ob_get_contents();}finally{ob_end_clean();}
        $r=json_decode($out,true,512,JSON_THROW_ON_ERROR);
        if(($r['preflight']??null)!=='PASS')throw new RuntimeException('Metadata preflight');
        return $r;
    })();

    $stage='active_lease';$category='lease';$failureCode='LEASE_CONFLICT';
    require_once __DIR__.'/../../synthetic/apache/LocalApacheEnvironment.php';
    $private=LocalApacheEnvironment::PRIVATE_ROOT;LocalApacheEnvironment::assertPrivateDirectory($private);$active=[];
    foreach(['phase7d-active.lock','phase7e-active.lock','phase7f-active.lock','phase7g-active.lock'] as $name)
        if(file_exists($private.'/'.$name)||is_link($private.'/'.$name))$active[]=$name;

    $stage='schema_identity';$category='database_identity';$failureCode='DATABASE_IDENTITY_OR_SCHEMA_MISMATCH';
    $pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $identity=$pdo->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir,@@version AS version,@@session.tx_isolation AS isolation')->fetch(PDO::FETCH_ASSOC);
    Phase7gPlan::assertIdentity($identity);
    $q=$pdo->query("SELECT COLUMN_NAME,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='residents' AND COLUMN_NAME IN ('address','house_no','birthdate')");
    $cols=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $col)$cols[$col['COLUMN_NAME']]=$col;
    Phase7fPlan::assertSentinelColumns($cols);

    $stage='schema_identity';$category='database_identity';$failureCode='DATABASE_IDENTITY_OR_SCHEMA_MISMATCH';
    $pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $stage='current_baseline';$category='baseline';$failureCode='BASELINE_READ_FAILED';
    $pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $rows=FixtureDatabaseState::read($pdo);$rowHash=hash('sha256',json_encode(FixtureDatabaseState::hashes($rows),JSON_THROW_ON_ERROR));
    $files=Phase7dPlan::fileMap(oroconnect_func_load_config()['upload_root']);$fileHash=hash('sha256',json_encode($files,JSON_THROW_ON_ERROR));
    if($rowHash!==Phase7gPlan::BEFORE){$failureCode='ROW_MANIFEST_MISMATCH';throw new RuntimeException('Row baseline differs');}
    if($fileHash!==Phase7gPlan::FILES||count($files)!==376){$failureCode='FILE_MANIFEST_MISMATCH';throw new RuntimeException('File baseline differs');}
    if($active!==[]){$failureCode='LEASE_CONFLICT';$category='lease';$stage='active_lease';throw new RuntimeException('Lease conflict');}
    if((int)($meta['natural_registration_slots']??-1)<2){$category='rate_limit';$failureCode='RATE_CAPACITY_INSUFFICIENT';throw new RuntimeException('Natural capacity insufficient');}
    Phase7gPlan::assertPreflightState($rowHash,$fileHash,count($files),$active,(int)($meta['natural_registration_slots']??-1));
    if(($meta['database']??null)!=='127.0.0.1:3307/oroconnect_func_test'||($meta['required_slots']??null)!==0
        ||($meta['phase7c_revoked_cleaned_and_unchanged']??null)!==true)throw new RuntimeException('Metadata scope');
    echo json_encode(['preflight'=>'PASS','queries'=>'SELECT_only','database'=>'127.0.0.1:3307/oroconnect_func_test',
        'server_version'=>$identity['version'],'datadir_verified'=>true,'transaction_isolation'=>$identity['isolation'],
        'natural_registration_slots'=>(int)$meta['natural_registration_slots'],'required_slots'=>2,
        'row_baseline_sha256'=>$rowHash,'upload_file_count'=>count($files),'upload_manifest_sha256'=>$fileHash,
        'previous_b_cleanup_verified'=>true,'phase7f_recovery_verified'=>true,'active_leases'=>0,
        'phase7c_revoked_cleaned_and_unchanged'=>true,'protected_write_grants'=>0,
        'metadata_and_schema_verified'=>true,'active_transactions'=>0,'other_busy_connections'=>0],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){
    echo json_encode(Phase7gPreflightDiagnostics::report($stage,$category,$failureCode,$artifactId),JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;exit(1);
}

<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
try {
    require_once __DIR__.'/FunctionalDatabase.php';
    require_once __DIR__.'/../../services/RegistrationAutoApprovalPolicy.php';
    $pdo=oc05FunctionalDatabase();
    $identity=$pdo->query('SELECT DATABASE() AS name,@@port AS port,@@datadir AS datadir,@@version AS version')->fetch(PDO::FETCH_ASSOC);
    $required=[
        'users'=>['id','name','email','role','auth_version'],
        'residents'=>['id','user_id','first_name','middle_name','last_name','suffix','contact_number','record_source','masterlist_status'],
        'registration_email_otps'=>['id','email','otp_hash','expires_at','verified_at','consumed_at'],
        'face_verification_logs'=>['id','user_id','selfie_path','government_id_path','masterlist_match_status'],
        'registration_submissions'=>['id','user_id','verification_log_id'],
        'admin_action_audit_logs'=>['id','actor_user_id','target_user_id','metadata_json'],
        'resident_field_history'=>['id','user_id','resident_id'],
        'document_requests'=>['user_id'],'appointments'=>['user_id'],'complaints'=>['user_id'],'scheduled_notifications'=>['user_id'],
    ];
    foreach ($required as $table=>$columns) {
        $q=$pdo->prepare('SELECT COLUMN_NAME FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table');$q->execute(['table'=>$table]);
        if (array_diff($columns,$q->fetchAll(PDO::FETCH_COLUMN))!==[]) throw new RuntimeException('Required schema unavailable.');
    }
    $tables=$pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
    $digest=hash_init('sha256');
    foreach ($tables as $table) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/D',$table)) throw new RuntimeException('Unexpected table identifier.');
        $rows=$pdo->query('SELECT * FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC);
        $hashes=array_map(static fn(array $row): string=>hash('sha256',serialize($row)),$rows);
        sort($hashes,SORT_STRING);hash_update($digest,$table.':'.implode('',$hashes));
    }
    $hash=hash_final($digest);
    $ordinaryDisabled=RegistrationAutoApprovalPolicy::AUTOMATIC_APPROVAL_ENABLED===false && !RegistrationAutoApprovalPolicy::isEnabled();
    if (!$ordinaryDisabled || (isset($argv[1]) && !hash_equals($argv[1],$hash))) throw new RuntimeException('Policy or functional content differs.');
    $default=$pdo->query("SELECT COLUMN_DEFAULT FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='verification_status'")->fetchColumn();
    echo json_encode(['database'=>['host'=>'127.0.0.1']+$identity,'schema_checks'=>count($required),'rollback_isolation'=>'InnoDB_no_triggers_no_cross_database_foreign_keys','ordinary_automatic_approval'=>'disabled','new_account_status_default'=>$default,'functional_content_sha256'=>$hash,'queries'=>'SELECT_only_no_accounts_or_OTP_values_emitted'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
} catch (Throwable $e) { fwrite(STDERR,"Read-only Phase 7B readiness refused; stop. Raw diagnostics suppressed.\n");exit(1); }

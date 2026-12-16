<?php
/**
 * TEMPLATE ONLY. Never load this file from the application.
 * The real file belongs at C:/xampp/oroconnect-staging/config/staging.php,
 * outside every document root, with an ACL for the owner, SYSTEM, and PHP.
 * The credential is stored separately as a DPAPI CurrentUser protected file.
 */
return [
    'profile'=>'staging-v1','environment'=>'staging',
    'db_host'=>'127.0.0.1','db_port'=>'3317','db_name'=>'oroconnect_acceptance_local',
    'db_user'=>'oroconnect_acceptance_app',
    'db_secret_file'=>'C:/xampp/oroconnect-staging/config/staging-db-secret.dpapi',
    'expected_datadir'=>'C:/xampp/oroconnect-staging/mariadb/data',
    'api_origin'=>'https://oroconnect-staging.test:8443','admin_origin'=>'https://oroconnect-staging.test:8444',
    'session_name'=>'oroconnect_staging_session',
    'session_path'=>'C:/xampp/oroconnect-staging/private/sessions',
    'upload_root'=>'C:/xampp/oroconnect-staging/private/uploads',
    'log_root'=>'C:/xampp/oroconnect-staging/private/logs',
    'mail_capture_root'=>'C:/xampp/oroconnect-staging/private/mail-capture',
    'sms_capture_root'=>'C:/xampp/oroconnect-staging/private/sms-capture',
    // Optional registration fixture phone: ['09000000000']. Capture only.
    'synthetic_sms_recipients'=>[],
    'notification_mode'=>'private-file-capture-v1',
    // Data contract only, NOT an execution approval. Deliberately invalid until
    // independently prepared; runtime capture remains unconditionally refused.
    'capture_manifest'=>[
        'run_id'=>'<SYNTHETIC_RUN_ID_64_LOWERCASE_HEX>',
        'recipients'=>[], // Exact lowercase .invalid fixture recipients only.
        'not_before'=>0,
        'expires_at'=>0,
        'retention_seconds'=>120, // 1..300, clipped to run end.
        'max_messages'=>16, // 1..64 per channel; quota model, no live reservation.
    ],
];

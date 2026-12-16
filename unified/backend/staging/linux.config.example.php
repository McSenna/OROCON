<?php
/** TEMPLATE ONLY. Not loaded or approved. All placeholders must remain invalid.
 * Future private path: /etc/oroconnect-acceptance/profile.php, never web-served.
 * Credential content is NEVER stored here. Runtime activation remains closed.
 */
return [
    'profile'=>'linux-acceptance-v1','environment'=>'staging','platform'=>'Linux','sapi'=>'apache2handler',
    'instance_id'=>'<OWNER_APPROVED_DISPOSABLE_INSTANCE_ID>',
    'source_sha256'=>'<REVIEWED_SOURCE_DIGEST>','app_uid'=>0,'app_gid'=>0,
    'db_host'=>'127.0.0.1','db_port'=>'33317','db_name'=>'oroconnect_acceptance_linux',
    'db_user'=>'oroconnect_acceptance_linux_app','db_account'=>'oroconnect_acceptance_linux_app@localhost',
    'expected_datadir'=>'/var/lib/oroconnect-acceptance/mariadb',
    'credential_file'=>'/run/credentials/oroconnect-acceptance.service/db-password',
    'upload_root'=>'/var/lib/oroconnect-acceptance/private/uploads',
    'session_path'=>'/var/lib/oroconnect-acceptance/private/sessions',
    'log_root'=>'/var/lib/oroconnect-acceptance/private/logs','capture_root'=>'/run/oroconnect-acceptance/capture',
    'site_domain'=>'<OWNER_DOMAIN>',
    'api_origin'=>'https://accept-api.<OWNER_DOMAIN>','admin_origin'=>'https://accept-admin.<OWNER_DOMAIN>',
    'session_name'=>'oroconnect_linux_acceptance_session',
    'capture_manifest'=>['run_id'=>'<SYNTHETIC_RUN_ID>','recipients'=>[],
        'not_before'=>0,'expires_at'=>0,'retention_seconds'=>120,'max_messages'=>16],
    'synthetic_sms_recipients'=>[],
];

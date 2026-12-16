<?php
declare(strict_types=1);

/** Synthetic strings/metadata only. No environment, filesystem or execution authority. */
function linuxAcceptanceFixture(): array
{
    return [
        'profile'=>'linux-acceptance-v1','environment'=>'staging','platform'=>'Linux','sapi'=>'apache2handler',
        'instance_id'=>'synthetic-instance-001','source_sha256'=>str_repeat('a',64),'app_uid'=>1501,'app_gid'=>1501,
        'db_host'=>'127.0.0.1','db_port'=>'33317','db_name'=>'oroconnect_acceptance_linux',
        'db_user'=>'oroconnect_acceptance_linux_app','db_account'=>'oroconnect_acceptance_linux_app@localhost',
        'expected_datadir'=>'/var/lib/oroconnect-acceptance/mariadb',
        'credential_file'=>'/run/credentials/oroconnect-acceptance.service/db-password',
        'upload_root'=>'/var/lib/oroconnect-acceptance/private/uploads',
        'session_path'=>'/var/lib/oroconnect-acceptance/private/sessions',
        'log_root'=>'/var/lib/oroconnect-acceptance/private/logs',
        'capture_root'=>'/run/oroconnect-acceptance/capture',
        'site_domain'=>'synthetic-oroconnect.org',
        'api_origin'=>'https://accept-api.synthetic-oroconnect.org',
        'admin_origin'=>'https://accept-admin.synthetic-oroconnect.org',
        'session_name'=>'oroconnect_linux_acceptance_session',
        'capture_manifest'=>['run_id'=>str_repeat('b',64),'recipients'=>['resident@synthetic.invalid'],
            'not_before'=>1000,'expires_at'=>1600,'retention_seconds'=>120,'max_messages'=>16],
        'synthetic_sms_recipients'=>['STAGING-SMS-RESIDENT-1'],
    ];
}

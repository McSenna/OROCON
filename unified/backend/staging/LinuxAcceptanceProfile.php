<?php
declare(strict_types=1);
require_once __DIR__.'/StagingCaptureRetention.php';

/** Linux profile data only. Validation never authenticates a machine or approval. */
final class LinuxAcceptanceProfile
{
    public const NAME='linux-acceptance-v1';
    public const CONFIG_FILE='/etc/oroconnect-acceptance/profile.php';
    public const CREDENTIAL_FILE='/run/credentials/oroconnect-acceptance.service/db-password';
    private const FIXED=[
        'profile'=>self::NAME,'environment'=>'staging','platform'=>'Linux','sapi'=>'apache2handler',
        'db_host'=>'127.0.0.1','db_port'=>'33317','db_name'=>'oroconnect_acceptance_linux',
        'db_user'=>'oroconnect_acceptance_linux_app','db_account'=>'oroconnect_acceptance_linux_app@localhost',
        'expected_datadir'=>'/var/lib/oroconnect-acceptance/mariadb','credential_file'=>self::CREDENTIAL_FILE,
        'upload_root'=>'/var/lib/oroconnect-acceptance/private/uploads',
        'session_path'=>'/var/lib/oroconnect-acceptance/private/sessions','log_root'=>'/var/lib/oroconnect-acceptance/private/logs',
        'capture_root'=>'/run/oroconnect-acceptance/capture','session_name'=>'oroconnect_linux_acceptance_session',
    ];

    public static function validate(array $config): array
    {
        $keys=array_merge(array_keys(self::FIXED),['instance_id','source_sha256','app_uid','app_gid','site_domain','api_origin','admin_origin','capture_manifest','synthetic_sms_recipients']);
        self::keys($config,$keys);
        foreach (self::FIXED as $key=>$value) { if ($config[$key]!==$value) self::refuse(); }
        if (!is_string($config['instance_id']) || preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.:-]{2,127}\z/D',$config['instance_id'])!==1
            || !is_string($config['source_sha256']) || preg_match('/\A[a-f0-9]{64}\z/D',$config['source_sha256'])!==1
            || !is_int($config['app_uid']) || $config['app_uid']<1 || $config['app_uid']>2147483647
            || !is_int($config['app_gid']) || $config['app_gid']<1 || $config['app_gid']>2147483647
            || !is_string($config['site_domain']) || strlen($config['site_domain'])>200
            || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D',$config['site_domain'])!==1
            || preg_match('/(?:\A|\.)(?:localhost|local|test|invalid|example)\z|(?:\A|\.)example\.(?:com|net|org)\z/D',$config['site_domain'])===1
            || $config['api_origin']!=='https://accept-api.'.$config['site_domain']
            || $config['admin_origin']!=='https://accept-admin.'.$config['site_domain']
            || !is_array($config['capture_manifest']) || !is_array($config['synthetic_sms_recipients'])
            || $config['synthetic_sms_recipients']===[]) self::refuse();
        // Reuse bounded exact manifest/SMS rules; this is not runtime installation.
        $manifest=StagingCaptureRetention::validateManifest($config['capture_manifest']);
        StagingCaptureRetention::reconcile($manifest,[],$manifest['not_before'],null,$config['synthetic_sms_recipients']);
        return $config;
    }

    public static function assertRuntimeIdentity(array $config,array $observed): void
    {
        self::validate($config);
        self::keys($observed,['instance_id','platform','sapi','uid','gid','source_sha256']);
        foreach (['instance_id'=>'instance_id','platform'=>'platform','sapi'=>'sapi','uid'=>'app_uid','gid'=>'app_gid','source_sha256'=>'source_sha256'] as $key=>$expected) {
            if ($observed[$key]!==$config[$expected]) self::refuse();
        }
    }

    /** Supplied metadata comparison only; no stat/ACL/mount/ancestor inspection. */
    public static function assertPrivateDirectory(array $config,string $expected,array $observed): void
    {
        self::validate($config);
        self::keys($observed,['path','realpath','uid','gid','mode','symlink']);
        if (!in_array($expected,[$config['upload_root'],$config['session_path'],$config['log_root'],$config['capture_root']],true)
            || $observed['path']!==$expected || $observed['realpath']!==$expected
            || $observed['uid']!==$config['app_uid'] || $observed['gid']!==$config['app_gid']
            || $observed['mode']!==0700 || $observed['symlink']!==false) self::refuse();
    }

    public static function keys(array $value,array $keys): void
    {
        if (array_diff($keys,array_keys($value))!==[] || array_diff(array_keys($value),$keys)!==[]) self::refuse();
    }

    private static function refuse(): never { throw new InvalidArgumentException('Linux acceptance identity data refused.'); }
}

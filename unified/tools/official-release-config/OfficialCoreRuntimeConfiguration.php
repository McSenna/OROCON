<?php
declare(strict_types=1);
require_once __DIR__.'/PreservedMailConfiguration.php';

/** Data-only renderer. Caller must pin/custody-check all input files FIRST.
 * It never reads credentials, writes files, connects to a DB or enables a release.
 * Output contains secrets: keep it private and never log/print the returned value.
 * Actual runtime admission still revalidates private receipt/pins and filesystem.
 */
final class OfficialCoreRuntimeConfiguration
{
    // Current accepted placement; a future reviewed target may be passed explicitly.
    // This renderer never writes or overwrites this directory.
    public const PRIVATE_ROOT='/etc/oroconnect/release-20261209-r2';
    // Shared, non-secret inference lock stays at the accepted cross-service path.
    public const LOCK_DIRECTORY='/var/lib/oroconnect/release-20261208-r1/ai-lock';
    public const SIGNER='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b';
    public const GUARD='40de63ca60c7548f62d67c04c814ed2a7b0a6dd2bc42e4584414c8399dd756c7';
    private const DISABLED=['public_registration_authorized','real_id_processing_authorized','biometric_processing_authorized','automatic_account_activation_authorized'];

    /** Same raw INI scanner as the preserved live loader; no include/eval/env writes. */
    public static function database(#[SensitiveParameter] string $raw):array
    {
        if(strlen($raw)>65536||str_contains($raw,"\0"))self::stop('PRESERVED_DATABASE_SOURCE_REQUIRED');
        preg_match_all('/^\s*(OROCONNECT_[A-Z0-9_]+)\s*=/m',$raw,$matches);
        if(count($matches[1])!==count(array_unique($matches[1])))self::stop('DUPLICATE_PRESERVED_ENVIRONMENT_KEY');
        set_error_handler(static function():never{throw new RuntimeException('PRESERVED_DATABASE_INI_REQUIRED');});
        try{$v=parse_ini_string($raw,false,INI_SCANNER_RAW);}finally{restore_error_handler();}
        if(!is_array($v))self::stop('PRESERVED_DATABASE_INI_REQUIRED');
        foreach(['OROCONNECT_ENV'=>'production','OROCONNECT_DB_HOST'=>'127.0.0.1','OROCONNECT_DB_PORT'=>'3306',
            'OROCONNECT_DB_NAME'=>'oro_live_v2','OROCONNECT_DB_USER'=>'oro_live_svc']as $key=>$expected)
            if(($v[$key]??null)!==$expected)self::stop('PRESERVED_DATABASE_TARGET_MISMATCH');
        foreach($v as $key=>$value)if(preg_match('/^OROCONNECT_(?:TEST_DB_|UNIFIED_CONFIG|RELEASE_EXECUTION_ENABLED)/',$key)
            &&$value!=='')self::stop('PRESERVED_DATABASE_PROFILE_CONFLICT');
        $password=$v['OROCONNECT_DB_PASSWORD']??null;
        if(!is_string($password)||strlen($password)<24||strlen($password)>4096||preg_match('/[\x00-\x1f\x7f]/',$password))self::stop('PRESERVED_DATABASE_PASSWORD_REQUIRED');
        return ['db_host'=>'127.0.0.1','db_port'=>3306,'db_name'=>'oro_live_v2','db_user'=>'oro_live_svc','db_password'=>$password];
    }

    /** No approval/gate/date is invented. Only an already reviewed receipt is accepted. */
    public static function render(#[SensitiveParameter] string $environment,#[SensitiveParameter] string $mailSource,
        string $approvalRaw,string $sourcePin,string $acceptancePin,int $now,?string $privateRoot=null):array
    {
        $privateRoot??=self::PRIVATE_ROOT;
        if(!preg_match('~^/etc/oroconnect/release-[0-9]{8}-r[1-9][0-9]*$~D',$privateRoot))self::stop('PROTECTED_PRIVATE_ROOT_REQUIRED');
        $db=self::database($environment);
        if(strlen($approvalRaw)>131072)self::stop('CORE_APPROVAL_RECEIPT_REQUIRED');
        $r=json_decode($approvalRaw,true,24,JSON_THROW_ON_ERROR);
        if(!is_array($r)||($r['release_scope']??null)!=='core-services-kyc-disabled'
            ||($r['application_id']??null)!=='com.oroconnect.mobile'||($r['api_origin']??null)!=='https://oroconnect.tech'
            ||($r['signer_sha256']??null)!==self::SIGNER||!is_int($r['issued_at']??null)||$r['issued_at']>$now
            ||!is_int($r['expires_at']??null)||$r['expires_at']<=$now)self::stop('CORE_APPROVAL_RECEIPT_REQUIRED');
        foreach(['version','approved_by','approval_reference']as $key)
            if(!is_string($r[$key]??null)||trim($r[$key])===''||strlen($r[$key])>160)self::stop('CORE_APPROVAL_IDENTITY_REQUIRED');
        // LocalApplicationComposition uses this reference in a closed identifier field.
        if(!preg_match('/^[A-Za-z0-9._:-]{1,120}$/D',$r['approval_reference']))self::stop('CORE_APPROVAL_REFERENCE_REQUIRED');
        foreach(['source_manifest_sha256'=>$sourcePin,'acceptance_sha256'=>$acceptancePin]as $key=>$pin)
            if(!preg_match('/^[a-f0-9]{64}$/D',$pin)||($r[$key]??null)!==$pin)self::stop('CORE_APPROVAL_SOURCE_BINDING_REQUIRED');
        foreach(['backup_restore','migration_rehearsal','core_workflows','security_review','rollback_prepared']as $gate)
            if(($r['accepted'][$gate]??null)!==true)self::stop('CORE_APPROVAL_ACCEPTANCE_REQUIRED');
        foreach(self::DISABLED as $key)if(($r[$key]??null)!==false)self::stop('CORE_IDENTITY_PROCESSING_MUST_REMAIN_DISABLED');
        if(($r['email_delivery_authorized']??null)!==true)self::stop('CORE_GMAIL_AUTHORIZATION_REQUIRED');
        $binding=['db_host'=>$db['db_host'],'db_port'=>$db['db_port'],'db_name'=>$db['db_name'],'db_user'=>$db['db_user'],
            'private_datadir'=>'/var/lib/mysql','private_root'=>$privateRoot];
        if(!hash_equals(hash('sha256',self::json($binding)),$r['database_binding_sha256']??''))self::stop('CORE_APPROVAL_DATABASE_BINDING_REQUIRED');
        $approvalPin=hash('sha256',$approvalRaw);
        $notifications=self::json(PreservedMailConfiguration::extract($mailSource));
        $orobot=self::json(['schema'=>'oroconnect.hosted-orobot-factory.v1','release_approval_sha256'=>$approvalPin,
            'guard_sha256'=>self::GUARD,'installed_manifest_sha256'=>'cb259c364687b24edf81f4d7ed15700ba402c80f17fba9be859a0e4fd2e795fe',
            'server_sha256'=>'1af2c02c89d4cc5357cc4a55f8c60458bbdc8efdc18efbb31e24652ff675d3d5','lock_directory'=>self::LOCK_DIRECTORY]);
        $ref=static fn(string $name,string $raw):array=>['path'=>$privateRoot.'/'.$name,'sha256'=>hash('sha256',$raw)];
        $config=$db+$binding+['environment'=>'official-release','release_scope'=>'core-services-kyc-disabled',
            'production_enabled'=>true,'provider_dispatch_enabled'=>true,'mail_transport'=>'smtp','backend_sapi'=>'apache2handler','backend_port'=>443,
            'uploads_root'=>'/var/lib/oroconnect/uploads','official_release'=>$ref('approval.json',$approvalRaw),
            'preserved_admin_statuses'=>[1=>'unverified'],'staff_capabilities'=>[],
            'notifications'=>['email_enabled'=>true,'sms_enabled'=>false,'configuration'=>$ref('notifications.json',$notifications)],
            'local_application'=>['enabled'=>true,'production_enabled'=>true,'expires_at'=>$r['expires_at'],
                'approval_reference'=>$r['approval_reference'],'approval_sha256'=>$sourcePin,'release_approval_sha256'=>$approvalPin,
                'orobot_factory'=>$ref('orobot-factory.json',$orobot)],
            'approved_service_content'=>[],'assistant_source_hosts'=>[]];
        $config+=array_fill_keys(self::DISABLED,false);
        $runtime=self::json($config);
        return ['private_files'=>['approval.json'=>$approvalRaw,'notifications.json'=>$notifications,'orobot-factory.json'=>$orobot,'runtime.json'=>$runtime],
            'server_environment'=>['OROCONNECT_UNIFIED_CONFIG'=>$privateRoot.'/runtime.json',
                'OROCONNECT_UNIFIED_CONFIG_SHA256'=>hash('sha256',$runtime),'OROCONNECT_RELEASE_APPROVAL_SHA256'=>$approvalPin,
                'OROCONNECT_RELEASE_EXECUTION_ENABLED'=>'1','OROCONNECT_LOCAL_APPLICATION_ENABLED'=>'1'],
            'filesystem_admission_validated'=>false,'configuration_installed'=>false];
    }
    private static function json(array $v):string{return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
    private static function stop(string $code):never{throw new RuntimeException($code);}
}

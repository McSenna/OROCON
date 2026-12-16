<?php
declare(strict_types=1);

/** Explicit limited official release. Never grants identity-processing authority. */
final class CoreReleasePolicy
{
    public const SCOPE = 'core-services-kyc-disabled';
    public const ORIGIN = 'https://oroconnect.tech';
    public const DISABLED = ['public_registration_authorized','real_id_processing_authorized',
        'biometric_processing_authorized','automatic_account_activation_authorized'];

    public static function active(array $c): bool
    {
        return ($c['release_scope']??null)===self::SCOPE
            && ($c['_official_release']['release_scope']??null)===self::SCOPE;
    }

    public static function emailAllowed(array $c): bool
    {
        require_once __DIR__.'/../services/BasicRegistrationProductionPolicy.php';
        return (self::active($c)||BasicRegistrationProductionPolicy::active($c))&&($c['notifications']['email_enabled']??null)===true
            &&($c['_official_release']['email_delivery_authorized']??null)===true;
    }

    public static function validate(array $c,array $r,int $now): void
    {
        if (($c['environment']??null)!=='official-release'||($c['production_enabled']??null)!==true
            ||($c['provider_dispatch_enabled']??null)!==true||($c['mail_transport']??null)!=='smtp'
            ||($c['release_scope']??null)!==self::SCOPE||($r['release_scope']??null)!==self::SCOPE
            ||($r['application_id']??null)!=='com.oroconnect.mobile'||($r['api_origin']??null)!==self::ORIGIN
            ||!in_array($c['backend_sapi']??null,['apache2handler','fpm-fcgi'],true)||($c['backend_port']??null)!==443
            ||!is_int($r['issued_at']??null)||$r['issued_at']>$now||!is_int($r['expires_at']??null)||$r['expires_at']<=$now)
            throw new RegistrationKycException('CORE_RELEASE_NOT_AUTHORIZED',503);
        foreach(self::DISABLED as $key) if(($c[$key]??null)!==false||($r[$key]??null)!==false)
            throw new RegistrationKycException('CORE_RELEASE_IDENTITY_PROCESSING_MUST_BE_DISABLED',503);
        if(isset($c['preserved_admin_statuses'])&&$c['preserved_admin_statuses']!==[]&&$c['preserved_admin_statuses']!==[1=>'unverified'])
            throw new RegistrationKycException('CORE_RELEASE_PRESERVED_STAFF_BINDING_REQUIRED',503);
        foreach(['version','approved_by','approval_reference'] as $key)
            if(!is_string($r[$key]??null)||trim($r[$key])===''||strlen($r[$key])>160)
                throw new RegistrationKycException('CORE_RELEASE_APPROVAL_REQUIRED',503);
        foreach(['acceptance_sha256','source_manifest_sha256','database_binding_sha256','signer_sha256'] as $key)
            if(!is_string($r[$key]??null)||!preg_match('/^[a-f0-9]{64}$/D',$r[$key]))
                throw new RegistrationKycException('CORE_RELEASE_BINDING_REQUIRED',503);
        if($r['signer_sha256']!=='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b')
            throw new RegistrationKycException('REGISTRATION_EXISTING_SIGNING_IDENTITY_REQUIRED',503);
        foreach(['backup_restore','migration_rehearsal','core_workflows','security_review','rollback_prepared'] as $gate)
            if(($r['accepted'][$gate]??null)!==true)throw new RegistrationKycException('CORE_RELEASE_ACCEPTANCE_REQUIRED',503);
        $binding=[];
        foreach(['db_host','db_port','db_name','db_user','private_datadir','private_root'] as $key){
            if(!array_key_exists($key,$c))throw new RegistrationKycException('CORE_RELEASE_DATABASE_REQUIRED',503);
            $binding[$key]=$c[$key];
        }
        if($c['db_host']!=='127.0.0.1'||$c['db_port']!==3306||$c['db_name']!=='oro_live_v2'||$c['db_user']!=='oro_live_svc'
            ||!is_string($c['db_password']??null)||strlen($c['db_password'])<24
            ||!hash_equals(hash('sha256',RegistrationIntakePersistenceData::json($binding)),$r['database_binding_sha256']))
            throw new RegistrationKycException('CORE_RELEASE_DATABASE_BINDING_REQUIRED',503);
        foreach(['private_root','private_datadir'] as $key){
            $p=$c[$key];
            if(!is_string($p)||is_link($p)||!is_dir($p)||realpath($p)!==$p
                ||str_contains(strtolower(str_replace('\\','/',$p)),'/htdocs/'))
                throw new RegistrationKycException('REGISTRATION_RELEASE_PRIVATE_STORAGE_REQUIRED',503);
        }
    }

    public static function blocked(string $route): bool
    {
        $route=trim(rawurldecode($route),'/');
        // Disabling identity approval must not disable the existing security
        // action that freezes a disputed account and invalidates its sessions.
        if($route==='admin/auto-approval/suspend')return false;
        foreach(['register','registration/kyc','admin/registration-intake','ocr','face','admin/auto-approval','admin/auto-approvals',
            'admin/enrichment','admin/enrichment-proposals'] as $prefix)
            if($route===$prefix||str_starts_with($route,$prefix.'/'))return true;
        return false;
    }

    public static function capabilities(): array
    {
        return ['release_scope'=>self::SCOPE,'registration_available'=>false,'id_ocr_available'=>false,
            'facial_kyc_available'=>false,'automatic_account_activation'=>false,'reason'=>'KYC_POLICY_APPROVAL_REQUIRED'];
    }
}

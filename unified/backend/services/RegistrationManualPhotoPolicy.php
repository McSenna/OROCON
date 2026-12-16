<?php
declare(strict_types=1);

/** Ordinary photograph for an assigned human reviewer. Never a biometric grant. */
final class RegistrationManualPhotoPolicy
{
    public static function inspect(array $configuration, ?int $now=null):?array
    {
        if(!array_key_exists('registration_manual_photo',$configuration))return null;
        $p=$configuration['registration_manual_photo'];$now??=time();
        if(!is_array($p)||($p['schema']??null)!=='oroconnect.manual-registration-photo.v1'
            ||($p['enabled']??null)!==true||($p['required']??null)!==true
            ||($p['automated_processing']??null)!==false||($p['manual_review_only']??null)!==true
            ||!is_int($p['expires_at']??null)||$p['expires_at']<=$now
            ||!is_int($p['effective_at']??null)||$p['effective_at']<1||$p['effective_at']>$now
            ||!is_string($p['notice_version']??null)||!preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$p['notice_version'])
            ||!is_string($p['notice_body']??null)||trim($p['notice_body'])===''||strlen($p['notice_body'])>10000
            ||!is_string($p['notice_sha256']??null)||!hash_equals(hash('sha256',$p['notice_body']),$p['notice_sha256'])
            ||!is_string($p['approval_reference']??null)||trim($p['approval_reference'])===''
            ||($p['synthetic_only']??null)!==(($configuration['environment']??null)==='isolated-development'))
            throw new RuntimeException('MANUAL_REGISTRATION_PHOTO_POLICY_REQUIRED');
        if($p['synthetic_only']!==true){
            if(($configuration['environment']??null)!=='official-release'||($configuration['release_scope']??null)!=='basic-ocr-manual-registration'
                ||($configuration['manual_photo_processing_authorized']??null)!==true
                ||!is_string($p['approved_by']??null)||trim($p['approved_by'])===''
                ||!is_string($p['retention_reference']??null)||trim($p['retention_reference'])===''
                ||!is_string($p['access_reference']??null)||trim($p['access_reference'])==='')
                throw new RuntimeException('MANUAL_PHOTO_PRODUCTION_AUTHORITY_REQUIRED');
            return $p;
        }
        if(($configuration['production_enabled']??null)!==false||($configuration['provider_dispatch_enabled']??null)!==false
            ||($configuration['db_port']??null)!==33975||($configuration['mail_transport']??null)!=='fake')
            throw new RuntimeException('MANUAL_PHOTO_FICTIONAL_BOUNDARY_REQUIRED');
        return $p;
    }
    public static function current():?array
    {
        if(!defined('OROCONNECT_UNIFIED_ACTIVE')||OROCONNECT_UNIFIED_ACTIVE!==true)return null;
        $c=UnifiedDevelopment::configuration();
        if(($c['environment']??null)==='isolated-development')return self::inspect($c);
        if(BasicRegistrationProductionPolicy::active($c)){
            $private=BasicRegistrationPrivatePolicy::fromServer();$raw=$private->configuration();$p=$private->artifacts()['basic']['manual_photo']??null;
            if($p===null)return null;
            $raw['registration_manual_photo']=$p;return self::inspect($raw);
        }
        return null;
    }
    public static function publicView(?array $p):?array
    {return $p===null?null:array_intersect_key($p,array_flip(['schema','required','manual_review_only','automated_processing','synthetic_only','notice_version','notice_body','notice_sha256']));}
}

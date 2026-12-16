<?php
declare(strict_types=1);
require_once __DIR__.'/../RegistrationIntakePersistenceData.php';
require_once __DIR__.'/../../config/CoreReleasePolicy.php';
/** Future official release admission. NO populated manifest/flag is supplied.
 * Private server configuration + separately pinned acceptance/release approval;
 * mobile metadata only selects UI, never supplies verification authority.
 * Normalizes into the existing genuine composition instead of duplicating it.
 */
final class RegistrationReleaseAdmission
{
    public static function validate(array $c,array $r,int $now):void
    {
        if(($c['release_scope']??null)===CoreReleasePolicy::SCOPE||($r['release_scope']??null)===CoreReleasePolicy::SCOPE){
            CoreReleasePolicy::validate($c,$r,$now);return;
        }
        if(($c['environment']??null)!=='official-release'||($c['production_enabled']??null)!==true
            ||($c['provider_dispatch_enabled']??null)!==true||($c['mail_transport']??null)!=='smtp'
            ||($r['application_id']??null)!=='com.oroconnect.mobile'||($r['public_registration_authorized']??null)!==true
            ||!is_int($r['expires_at']??null)||$r['expires_at']<=$now||!is_int($r['issued_at']??null)||$r['issued_at']>$now)
            throw new RegistrationKycException('REGISTRATION_OFFICIAL_RELEASE_NOT_AUTHORIZED',503);
        foreach(['version','approved_by','approval_reference','institution_reference','privacy_reference']as $key)
            if(!is_string($r[$key]??null)||trim($r[$key])===''||strlen($r[$key])>160)throw new RegistrationKycException('REGISTRATION_RELEASE_APPROVAL_REQUIRED',503);
        foreach(['acceptance_sha256','source_manifest_sha256','signer_sha256']as $key)
            if(!is_string($r[$key]??null)||!preg_match('/^[a-f0-9]{64}$/D',$r[$key]))throw new RegistrationKycException('REGISTRATION_RELEASE_BINDING_REQUIRED',503);
        if($r['signer_sha256']!=='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b')throw new RegistrationKycException('REGISTRATION_EXISTING_SIGNING_IDENTITY_REQUIRED',503);
        foreach(['genuine_document_acceptance','genuine_otp_acceptance','genuine_kyc_calibration','genuine_automatic_approval','physical_android_acceptance','native_database_acceptance','security_review','retention_acceptance']as $gate)
            if(($r['accepted'][$gate]??null)!==true)throw new RegistrationKycException('REGISTRATION_RELEASE_ACCEPTANCE_REQUIRED',503);
        $binding=[];foreach(['db_host','db_port','db_name','db_user','private_datadir','private_root']as $k){if(!array_key_exists($k,$c))throw new RegistrationKycException('REGISTRATION_RELEASE_DATABASE_REQUIRED',503);$binding[$k]=$c[$k];}
        if(!hash_equals(hash('sha256',RegistrationIntakePersistenceData::json($binding)),$r['database_binding_sha256']??''))throw new RegistrationKycException('REGISTRATION_RELEASE_DATABASE_MISMATCH',503);
        if($c['db_host']!=='127.0.0.1'||!is_int($c['db_port'])||$c['db_port']<1024||$c['db_port']>65535
            ||!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D',$c['db_name'])||!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D',$c['db_user'])
            ||!is_string($c['db_password']??null)||strlen($c['db_password'])<24)throw new RegistrationKycException('REGISTRATION_RELEASE_DATABASE_REQUIRED',503);
        foreach(['private_root','private_datadir']as $k){$p=$c[$k];if(!is_string($p)||is_link($p)||!is_dir($p)||realpath($p)!==$p
                ||str_contains(strtolower(str_replace('\\','/',$p)),'/htdocs/'))throw new RegistrationKycException('REGISTRATION_RELEASE_PRIVATE_STORAGE_REQUIRED',503);}
        foreach(RegistrationRuntimeConfiguration::ARTIFACTS as $name)
            if(($r['artifact_sha256'][$name]??null)!==($c['registration_artifacts'][$name]['sha256']??null))throw new RegistrationKycException('REGISTRATION_RELEASE_POLICY_BINDING_REQUIRED',503);
    }
    public static function normalize(array $c):array
    {
        require_once __DIR__.'/../BasicRegistrationPrivatePolicy.php';
        if(($c['release_scope']??null)===BasicRegistrationProductionPolicy::SCOPE)return BasicRegistrationPrivatePolicy::normalizeFromServer($c);
        $v=self::read($c);self::validate($c,$v,time());
        $c['_official_release']=$v;$c['environment']='genuine-development';$c['production_enabled']=false;
        return $c;
    }
    private static function read(array $c):array
    {
        if(getenv('OROCONNECT_RELEASE_EXECUTION_ENABLED')!=='1')throw new RegistrationKycException('REGISTRATION_OFFICIAL_RELEASE_DISABLED',503);
        $ref=$c['official_release']??[];$pin=getenv('OROCONNECT_RELEASE_APPROVAL_SHA256');
        if(!is_string($pin)||!preg_match('/^[a-f0-9]{64}$/D',$pin)||($ref['sha256']??null)!==$pin)throw new RegistrationKycException('REGISTRATION_RELEASE_PIN_REQUIRED',503);
        $body=RegistrationRuntimeConfiguration::privateBytes($ref['path']??'',131072);
        if(!hash_equals($pin,hash('sha256',$body)))throw new RegistrationKycException('REGISTRATION_RELEASE_PIN_REQUIRED',503);
        return json_decode($body,true,24,JSON_THROW_ON_ERROR);
    }
    public static function verify(array $normalized):void
    {
        require_once __DIR__.'/../BasicRegistrationPrivatePolicy.php';
        if(BasicRegistrationProductionPolicy::active($normalized)){BasicRegistrationPrivatePolicy::verifyNormalized($normalized);return;}
        $v=self::read($normalized);if(($normalized['_official_release']??null)!==$v)throw new RegistrationKycException('REGISTRATION_RELEASE_CHANGED',503);
        $c=$normalized;unset($c['_official_release']);$c['environment']='official-release';$c['production_enabled']=true;self::validate($c,$v,time());
    }
}

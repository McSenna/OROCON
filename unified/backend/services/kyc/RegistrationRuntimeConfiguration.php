<?php
declare(strict_types=1);
require_once __DIR__.'/DevelopmentBindings.php';
require_once __DIR__.'/RegistrationKycService.php';
require_once __DIR__.'/RegistrationReleaseAdmission.php';

/** Reviewed, private server artifacts. No defaults confer processing authority.
 * Reading a pin proves integrity, not institutional approval; the named controller
 * must supply and approve the referenced artifacts before any enabled trial.
 */
final class RegistrationRuntimeConfiguration
{
    public const ARTIFACTS=['trial','notices','profiles','retention','calibration','sources'];
    public static function privateBytes(string $path,int $limit):string
    {
        $real=realpath($path);$norm=static fn(string $v):string=>strtolower(str_replace('\\','/',$v));
        if(!$real||$norm($real)!==$norm($path)||is_link($path)||!is_file($real)
            ||str_contains($norm($real),'/htdocs/')||filesize($real)>$limit)
            throw new RegistrationKycException('KYC_PRIVATE_CONFIGURATION_REQUIRED',503);
        if(PHP_OS_FAMILY!=='Windows' && (fileperms($real)&0077)!==0)
            throw new RegistrationKycException('KYC_PRIVATE_CONFIGURATION_PERMISSIONS',503);
        clearstatcache(true,$real);$expected=lstat($real);
        if(!$expected||($expected['mode']&0170000)!==0100000||$expected['nlink']!==1
            ||(PHP_OS_FAMILY!=='Windows'&&($expected['mode']&0077)!==0))throw new RegistrationKycException('KYC_CONFIGURATION_CHANGED',503);
        $f=fopen($real,'rb');if(!$f)throw new RegistrationKycException('KYC_PRIVATE_CONFIGURATION_REQUIRED',503);
        try{$before=fstat($f);if(!self::samePrivateFile($expected,$before))throw new RegistrationKycException('KYC_CONFIGURATION_CHANGED',503);
            $raw=stream_get_contents($f,$limit+1);$after=fstat($f);clearstatcache(true,$real);$retained=lstat($real);
            if(!self::samePrivateFile($before,$after)||!self::samePrivateFile($expected,$retained)||!is_string($raw)||strlen($raw)>$limit||strlen($raw)!==$before['size'])
                throw new RegistrationKycException('KYC_CONFIGURATION_CHANGED',503);
        }finally{fclose($f);}
        return $raw;
    }
    private static function samePrivateFile(array|false $a,array|false $b):bool
    {
        if(!$a||!$b)return false;
        // A permitted read can update atime. Preserve content/custody/generation
        // checks without rejecting that side effect or weakening inode/link guards.
        foreach(['dev','ino','mode','nlink','uid','gid','size','mtime','ctime']as $key)
            if(!array_key_exists($key,$a)||!array_key_exists($key,$b)||$a[$key]!==$b[$key])return false;
        return true;
    }
    public static function load(array $c,?int $now=null):array
    {
        if(CoreReleasePolicy::active($c))throw new RegistrationKycException('KYC_POLICY_APPROVAL_REQUIRED',503);
        if(isset($c['_official_release'])){RegistrationReleaseAdmission::verify($c);return self::inspect($c,$now);}
        if(($c['environment']??null)!=='genuine-development'||($c['production_enabled']??null)!==false
            ||($c['provider_dispatch_enabled']??null)!==true||getenv('OROCONNECT_GENUINE_TRIAL_ENABLED')!=='1')
            throw new RegistrationKycException('KYC_GENUINE_TRIAL_DISABLED',503);
        return self::inspect($c,$now);
    }
    /** Read-only preflight, without enabling a provider or constructing clients. */
    public static function inspect(array $c,?int $now=null):array
    {
        if(($c['environment']??null)!=='genuine-development'||($c['production_enabled']??null)!==false)
            throw new RegistrationKycException('KYC_DEVELOPMENT_CONFIGURATION_REQUIRED',503);
        if(!in_array($c['backend_sapi']??null,['cli-server','apache2handler','fpm-fcgi'],true)
            ||($c['backend_port']??null)!==($c['backend_sapi']==='cli-server'?33939:443))throw new RegistrationKycException('KYC_REVIEWED_HTTP_RUNTIME_REQUIRED',503);
        $all=[];
        foreach(self::ARTIFACTS as $name){
            $ref=$c['registration_artifacts'][$name]??null;
            if(!is_array($ref)||!is_string($ref['path']??null)||!is_string($ref['sha256']??null)
                ||!preg_match('/^[a-f0-9]{64}$/D',$ref['sha256']))throw new RegistrationKycException('KYC_APPROVED_ARTIFACT_REQUIRED',503);
            $raw=self::privateBytes($ref['path'],131072);
            if(!hash_equals($ref['sha256'],hash('sha256',$raw)))throw new RegistrationKycException('KYC_ARTIFACT_INTEGRITY',503);
            $v=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
            if(!is_array($v)||array_is_list($v))throw new RegistrationKycException('KYC_ARTIFACT_INVALID',503);
            $all[$name]=$v;$all['pins'][$name]=$ref['sha256'];
        }
        if(isset($c['_official_release']))$all['_official_release']=$c['_official_release'];
        self::validate($all,$now??time());return $all;
    }
    /** Pure schema/consistency preflight; never creates clients or calls providers. */
    public static function validate(array $a,int $now):void
    {
        foreach(self::ARTIFACTS as $name){$v=$a[$name]??[];
            foreach(['version','approved_by','approval_reference']as $k)
                if(!is_string($v[$k]??null)||trim($v[$k])===''||strlen($v[$k])>160)
                    throw new RegistrationKycException('KYC_APPROVAL_RECORD_REQUIRED',503);
            if(!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$v['version']))throw new RegistrationKycException('KYC_APPROVAL_VERSION_INVALID',503);
        }
        $t=$a['trial'];
        $release=isset($a['_official_release']);
        if(($t['scope']??null)!==($release?'official-release':'genuine-development')||($t['production_activation_enabled']??null)!==$release
            ||($t['genuine_calls_authorized']??null)!==true||!is_int($t['issued_at']??null)
            ||!is_int($t['expires_at']??null)||$t['issued_at']>$now||$t['expires_at']<=$now
            ||!is_array($t['participant_email_sha256']??null)||!array_is_list($t['participant_email_sha256'])
            ||count($t['participant_email_sha256'])<($release?0:1)||count($t['participant_email_sha256'])>100
            ||!is_int($t['max_provider_operations']??null)||$t['max_provider_operations']<1||$t['max_provider_operations']>1000
            ||!is_int($t['max_otp_deliveries']??null)||$t['max_otp_deliveries']<1||$t['max_otp_deliveries']>1000)
            throw new RegistrationKycException('KYC_TRIAL_AUTHORIZATION_REQUIRED',503);
        foreach($t['participant_email_sha256']as $p)if(!is_string($p)||!preg_match('/^[a-f0-9]{64}$/D',$p))throw new RegistrationKycException('KYC_PARTICIPANT_SCOPE_INVALID',503);
        if(!is_array($t['reviewer_user_ids']??null)||!array_is_list($t['reviewer_user_ids'])||count($t['reviewer_user_ids'])<1||count($t['reviewer_user_ids'])>20)
            throw new RegistrationKycException('KYC_AUTHORIZED_REVIEWER_REQUIRED',503);
        foreach($t['reviewer_user_ids']as $id)if(!is_int($id)||$id<1)throw new RegistrationKycException('KYC_AUTHORIZED_REVIEWER_REQUIRED',503);
        if(!is_array($t['operator_email_sha256']??null)||count($t['operator_email_sha256'])<1||count($t['operator_email_sha256'])>20)throw new RegistrationKycException('KYC_AUTHORIZED_OPERATOR_REQUIRED',503);
        foreach($t['operator_email_sha256']as $p)if(!is_string($p)||!preg_match('/^[a-f0-9]{64}$/D',$p))throw new RegistrationKycException('KYC_AUTHORIZED_OPERATOR_REQUIRED',503);
        // Intersection with the reviewed native bridge; new regions need native review.
        if(!in_array($t['aws_region']??null,['us-east-1','us-west-2','eu-west-1','ap-northeast-1','ap-south-1'],true)
            ||!is_string($t['aws_account_id']??null)||!preg_match('/^[0-9]{12}$/D',$t['aws_account_id'])
            ||!is_string($t['aws_native_role_arn']??null)
            ||!preg_match('~^arn:aws:iam::'.preg_quote($t['aws_account_id'],'~').':role/[A-Za-z0-9_/+=,.@-]{1,128}$~D',$t['aws_native_role_arn']))
            throw new RegistrationKycException('KYC_PROVIDER_CONFIGURATION_REQUIRED',503);
        $origin=$t['api_origin']??null;$u=is_string($origin)?parse_url($origin):false;
        if(!$u||($u['scheme']??null)!=='https'||isset($u['user'])||isset($u['pass'])||isset($u['query'])||isset($u['fragment'])
            ||isset($u['path'])||isset($u['port'])||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/D',$u['host']??'')
            ||preg_match($release?'/(?:^|\.)(?:localhost|invalid|test|example|local)$/D':'/(?:^|\.)(?:oroconnect\.tech|localhost|invalid|test|example|local)$/D',$u['host'])
            ||preg_match('/(?:^|\.)example\.(?:com|org|net)$/D',$u['host']))
            throw new RegistrationKycException('KYC_APPROVED_DEVELOPMENT_ORIGIN_REQUIRED',503);
        foreach(['upload_ocr','registration_submission','facial_capture','facial_processing']as $purpose){
            $n=$a['notices']['purposes'][$purpose]??[];
            if(!is_string($n['body']??null)||trim($n['body'])===''||strlen($n['body'])>16000
                ||!is_string($n['version']??null)||!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$n['version'])
                ||!is_string($n['sha256']??null)||!hash_equals(hash('sha256',$n['body']),$n['sha256']))
                throw new RegistrationKycException('KYC_VERSIONED_NOTICE_REQUIRED',503);
        }
        $variants=$a['profiles']['variants']??null;
        if(!is_array($variants)||$variants===[]||count($variants)>30)throw new RegistrationKycException('KYC_APPROVED_PROFILES_REQUIRED',503);
        foreach($variants as $id=>$p){
            require_once __DIR__.'/../DocumentImageQuality.php';
            DocumentImageQuality::validatePolicy($p['image_quality']??[],true);
            if(($p['image_quality']['frame_rules']['require_boundary']??null)!==true
                ||($p['image_quality']['perspective_rules']['require_four_corners']??null)!==true
                ||($p['image_quality']['perspective_rules']['reject_clipped_edges']??null)!==true)
                throw new RegistrationKycException('KYC_CALIBRATED_COMPLETE_FRAME_POLICY_REQUIRED',503);
            if(!is_string($id)||!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$id)||str_starts_with($id,'synthetic-')
                ||!in_array($p['id_type']??null,['national_id','postal_id','drivers_license'],true)
                ||($p['layout_approved']??null)!==true||($p['quality_calibrated']??null)!==true
                ||($p['synthetic_only']??null)!==false||!is_string($p['validation_sha256']??null)
                ||!preg_match('/^[a-f0-9]{64}$/D',$p['validation_sha256'])||!in_array($p['side']??null,['front','back'],true)
                ||!in_array($p['sides']??null,[['front'],['front','back']],true)||!in_array($p['side'],$p['sides'],true))
                throw new RegistrationKycException('KYC_PROFILE_ARTIFACT_INVALID',503);
        }
        if(count(array_unique(array_column($variants,'id_type')))!==count($variants))throw new RegistrationKycException('KYC_PROFILE_SELECTION_CONFLICT',503);
        $source=$a['sources'];
        if(($source['transport']??null)!=='private-inbox-v1'||($source['automated_processor_authorized']??null)!==true
            ||!is_int($source['request_ttl_seconds']??null)||$source['request_ttl_seconds']<1||$source['request_ttl_seconds']>3600
            ||!is_int($source['expires_at']??null)||$source['expires_at']<=$now||!is_array($source['issuers']??null)
            ||count($source['issuers'])<1||count($source['issuers'])>10)throw new RegistrationKycException('KYC_AUTHORITY_PROCESSOR_NOT_CONFIGURED',503);
        foreach($source['issuers']as $id=>$issuer){
            if(!is_string($id)||!preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$id)||!is_array($issuer)
                ||($issuer['approved']??null)!==true||!is_string($issuer['verification_key_file']??null)
                ||!is_string($issuer['approval_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$issuer['approval_sha256']))
                throw new RegistrationKycException('KYC_AUTHORITY_SOURCE_NOT_APPROVED',503);
        }
        if(array_key_exists('local_registry',$source)){
            require_once __DIR__.'/RegistrationRegistryProducer.php';
            if(!is_array($source['local_registry']))throw new RegistrationKycException('KYC_REGISTRY_CONFIGURATION_REQUIRED',503);
            new RegistrationRegistryProducer($source['local_registry'],false);
            if(!isset($source['issuers'][$source['local_registry']['issuer']]))throw new RegistrationKycException('KYC_REGISTRY_ISSUER_NOT_APPROVED',503);
        }
        require_once __DIR__.'/RegistrationProviderStorage.php';
        RegistrationProviderStorage::policy($a['retention']['provider_storage']??[]);
        $cal=$a['calibration'];
        if(($cal['approved']??null)!==true||($cal['aws_region']??null)!==$t['aws_region'])throw new RegistrationKycException('KYC_CALIBRATION_REQUIRED',503);
        foreach(['liveness_threshold','face_threshold']as $k)if((!is_int($cal[$k]??null)&&!is_float($cal[$k]??null))||!is_finite((float)$cal[$k])||$cal[$k]<=0||$cal[$k]>100)throw new RegistrationKycException('KYC_CALIBRATION_REQUIRED',503);
        foreach(['source_images','portrait','biometric_result','consent','audit','backup']as $kind)
            if(!is_array($a['retention']['categories'][$kind]??null)||!is_string($a['retention']['categories'][$kind]['trigger']??null)
                ||!is_int($a['retention']['categories'][$kind]['duration_seconds']??null)||$a['retention']['categories'][$kind]['duration_seconds']<1)
                throw new RegistrationKycException('KYC_RETENTION_POLICY_REQUIRED',503);
    }
    public static function policy(array $a):array
    {
        $release=isset($a['_official_release']);
        return ['environment'=>$release?'production':'genuine-development','production_activation_enabled'=>$release,'synthetic_approval_enabled'=>false,
            'deployment_acceptance_sha256'=>$a['_official_release']['acceptance_sha256']??null,
            'genuine_approval_enabled'=>true,'provider_processing_approved'=>true,'privacy_policy_approved'=>true,
            'retention_policy_approved'=>true,'policy_version'=>$a['calibration']['version'],
            'privacy_version'=>$a['notices']['version'],'retention_version'=>$a['retention']['version'],
            'provider_region'=>$a['trial']['aws_region'],'calibration_approved'=>true,
            'calibration_sha256'=>$a['pins']['calibration'],'liveness_threshold'=>$a['calibration']['liveness_threshold'],
            'face_threshold'=>$a['calibration']['face_threshold'],'eligibility_version'=>$a['sources']['version'],
            'eligibility_sha256'=>$a['pins']['sources']];
    }
}

<?php
declare(strict_types=1);
require_once __DIR__.'/LocalLlamaOroBot.php';
require_once __DIR__.'/../kyc/RegistrationRuntimeConfiguration.php';
require_once __DIR__.'/../BasicRegistrationProductionPolicy.php';

/** Reviewed private SERVER factories only. No HTTP/configured remote URLs,
 * credentials, model startup or implicit production/real-biometric admission. */
final class LocalApplicationComposition
{
    private static function factory(array $c,string $capability):Closure
    {
        $p=$c['local_application']??[];
        $official=isset($c['_official_release']);
        if($official){
            // Recheck the SAME private release receipt and DB/policy binding.
            // A local flag/factory pin can never stand in for release acceptance.
            RegistrationReleaseAdmission::verify($c);
            if(CoreReleasePolicy::active($c)||BasicRegistrationProductionPolicy::active($c)){
                if($capability!=='orobot')throw new RuntimeException('KYC_POLICY_APPROVAL_REQUIRED');
            }else RegistrationRuntimeConfiguration::load($c);
            if(($p['release_approval_sha256']??null)!==($c['official_release']['sha256']??null)
                ||!preg_match('/^[a-f0-9]{64}$/D',$p['release_approval_sha256']??''))
                throw new RuntimeException('LOCAL_RELEASE_BINDING_REQUIRED');
        }
        if((!$official&&(($c['environment']??null)!=='isolated-development'||($c['production_enabled']??null)!==false))
            ||($p['enabled']??null)!==true||($p['production_enabled']??null)!==$official
            ||getenv('OROCONNECT_LOCAL_APPLICATION_ENABLED')!=='1'
            ||!is_int($p['expires_at']??null)||$p['expires_at']<=time()
            ||!is_string($p['approval_reference']??null)||!preg_match('/^[A-Za-z0-9._:-]{1,120}$/D',$p['approval_reference'])
            ||!is_string($p['approval_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['approval_sha256']))
            throw new RuntimeException('LOCAL_APPLICATION_NOT_ADMITTED');
        $ref=$p[$capability.'_factory']??[];
        if(!is_array($ref)||array_keys($ref)!==['path','sha256']||!is_string($ref['path'])
            ||!is_string($ref['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$ref['sha256']))throw new RuntimeException('LOCAL_FACTORY_REQUIRED');
        $raw=RegistrationRuntimeConfiguration::privateBytes($ref['path'],65536);
        if(!hash_equals($ref['sha256'],hash('sha256',$raw)))throw new RuntimeException('LOCAL_FACTORY_INTEGRITY_REQUIRED');
        if($official&&(CoreReleasePolicy::active($c)||BasicRegistrationProductionPolicy::active($c))&&$capability==='orobot'){
            // Official runtime configuration is DATA. Do not execute a PHP
            // file owned/readable by the web process after a separate hash read.
            require_once __DIR__.'/HostedOroBotComposition.php';
            return HostedOroBotComposition::factory($raw,$p['release_approval_sha256']);
        }
        $value=require $ref['path'];
        if(!$value instanceof Closure)throw new RuntimeException('LOCAL_FACTORY_CONTRACT_REQUIRED');
        return $value;
    }
    public static function conversation(array $c,int $actor):Closure
    {
        if($actor<1)throw new RuntimeException('LOCAL_ACTOR_REQUIRED');
        $ports=(self::factory($c,'orobot'))($actor);
        if(!is_array($ports)||array_keys($ports)!==['guard','admission']
            ||!$ports['guard'] instanceof LocalAiJobGuard||!$ports['admission'] instanceof Closure)
            throw new RuntimeException('LOCAL_OROBOT_PORTS_REQUIRED');
        // Actual fixed loopback transport, never a factory-supplied fake response.
        $provider=new LocalLlamaQwenProvider($ports['guard'],true,$ports['admission']);
        return Closure::fromCallable($provider);
    }
    public static function kyc(PDO $db,array $c):RegistrationKycHttp
    {
        $result=(self::factory($c,'kyc'))($db,$c);
        $synthetic=!isset($c['_official_release']);
        if(!is_array($result)||($result['synthetic_only']??null)!==$synthetic
            ||(!$synthetic&&($result['capture_mode']??null)!=='local_advisory')
            ||!(($result['dispatcher']??null)instanceof RegistrationKycHttp)
            ||!(($result['boundary']??null)instanceof RegistrationKycDatabaseBoundary))throw new RuntimeException('LOCAL_KYC_PORTS_REQUIRED');
        $result['boundary']->verify($db);
        return $result['dispatcher'];
    }
}

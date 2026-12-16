<?php
declare(strict_types=1);
require_once __DIR__.'/UnifiedDevelopment.php';
require_once __DIR__.'/../services/kyc/RegistrationKycHttp.php';

/** One composition hook for the accepted KYC dispatcher, not another KYC system.
 * No factory/policy approval is supplied. A digest alone is not institutional
 * permission: the private factory and its boundary need independent acceptance.
 */
final class UnifiedKycComposition
{
    public static function dispatcher(): RegistrationKycHttp
    {
        $c=UnifiedDevelopment::configuration();
        if(CoreReleasePolicy::active($c))throw new RuntimeException('KYC_POLICY_APPROVAL_REQUIRED');
        if(BasicRegistrationProductionPolicy::active($c))throw new RuntimeException('BASIC_ENHANCED_KYC_NOT_AUTHORIZED');
        if(($c['local_application']['enabled']??null)===true){
            require_once __DIR__.'/../services/local/LocalApplicationComposition.php';
            return LocalApplicationComposition::kyc(UnifiedDevelopment::database(),$c);
        }
        if(($c['environment']??null)==='genuine-development'){
            require_once __DIR__.'/../services/kyc/RegistrationGenuineRuntime.php';
            $a=RegistrationRuntimeConfiguration::load($c);
            return RegistrationGenuineRuntime::dispatcher(UnifiedDevelopment::database(),$c,$a);
        }
        if(($c['synthetic_approval']['enabled']??null)===true){
            require_once __DIR__.'/../services/kyc/RegistrationSyntheticRuntime.php';
            return RegistrationSyntheticRuntime::dispatcher(UnifiedDevelopment::database(),$c);
        }
        $v=$c['synthetic_kyc_factory']??null;
        if(!is_array($v)||($v['enabled']??null)!==true||($v['mode']??null)!=='disposable-synthetic'
            ||!is_string($v['path']??null)||!is_string($v['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$v['sha256'])) {
            throw new RuntimeException('KYC_HTTP_DISABLED');
        }
        $path=realpath($v['path']);
        if(!$path||is_link($v['path'])||!is_file($path)||filesize($path)>65536
            ||str_contains(strtolower(str_replace('\\','/',$path)),'/htdocs/')
            ||!hash_equals($v['sha256'],hash_file('sha256',$path)))throw new RuntimeException('KYC_FACTORY_INTEGRITY_REQUIRED');
        // Reviewed private server code, never a URL/header/uploaded file.
        $compose=require $path;
        if(!$compose instanceof Closure)throw new RuntimeException('KYC_FACTORY_CONTRACT_REQUIRED');
        $db=UnifiedDevelopment::database();$result=$compose($db,$c);
        if(!is_array($result)||($result['synthetic_only']??null)!==true
            ||!(($result['dispatcher']??null) instanceof RegistrationKycHttp)
            ||!(($result['boundary']??null) instanceof RegistrationKycDatabaseBoundary))throw new RuntimeException('KYC_FACTORY_CONTRACT_REQUIRED');
        $result['boundary']->verify($db);
        return $result['dispatcher'];
    }
}

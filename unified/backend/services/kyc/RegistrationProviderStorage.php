<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycService.php';
/** Current adapter uses transient inline bytes, no S3 OutputConfig/collections.
 * Service unavailability after session expiry is NOT proof of provider erasure.
 * D04 must approve actual processing/retention/opt-out terms before dispatch.
 */
final class RegistrationProviderStorage
{
    public static function policy(array $p):void
    {
        if(array_keys($p)!==['contract','approved','mode','audit_images_limit','output_bucket','face_collection',
            'terms_sha256','approval_reference','expires_at']||$p['contract']!=='aws-inline-liveness.v1'||$p['approved']!==true
            ||$p['mode']!=='inline-only'||$p['audit_images_limit']!==0||$p['output_bucket']!==null||$p['face_collection']!==null
            ||!is_string($p['terms_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$p['terms_sha256'])
            ||!is_string($p['approval_reference'])||trim($p['approval_reference'])===''||strlen($p['approval_reference'])>160
            ||!is_int($p['expires_at'])||$p['expires_at']<=time())throw new RegistrationKycException('KYC_PROVIDER_STORAGE_APPROVAL_REQUIRED',503);
    }
    public static function result(array $v):array
    {
        if((isset($v['AuditImages'])&&$v['AuditImages']!==[])
            ||array_key_exists('S3Object',$v['ReferenceImage']??[]))throw new RegistrationKycException('KYC_PROVIDER_STORAGE_CONTRACT_CHANGED',503);
        return $v;
    }
}

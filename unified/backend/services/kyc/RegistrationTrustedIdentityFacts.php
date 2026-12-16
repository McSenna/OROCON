<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationRuntimeConfiguration.php';
require_once __DIR__.'/../TrustedFactEnvelope.php';

/** Adapter for independently authorized identity/residency/fraud authorities.
 * This does NOT implement access to a government database. A trusted processor
 * must supply signed, fresh, owned attestations; absent/negative facts stay pending.
 * File names come only from a server-owned intake, never an uploaded path.
 */
final class RegistrationTrustedIdentityFacts
{
    public function __construct(private readonly string $directory,private readonly array $sources,private readonly string $policySha256){}
    public function resolve(array $context,int $now):array
    {
        RegistrationIntakePersistenceData::hex($context['intake_id']??null,32);
        if(!is_int($this->sources['expires_at']??null)||$this->sources['expires_at']<=$now)throw new RegistrationKycException('KYC_AUTHORITY_SOURCE_NOT_APPROVED',503);
        $path=TrustedFactEnvelope::directory($this->directory);
        // Request-scoped results preserve immutable prior revisions during D06
        // correction/resubmission. Existing external-source contract is retained.
        if(isset($this->sources['local_registry'])){
            require_once __DIR__.'/RegistrationRegistryProducer.php';
            $name=RegistrationRegistryProducer::requestDigest($context,$this->policySha256).'.result.json';
        }else $name=$context['intake_id'].'.json';
        $raw=RegistrationRuntimeConfiguration::privateBytes($path.DIRECTORY_SEPARATOR.$name,32768);
        $envelope=TrustedFactEnvelope::object($raw);$payload=$envelope['payload']??null;
        if(array_keys($envelope)!==['issuer','payload','hmac_sha256'])throw new RegistrationKycException('KYC_AUTHORITY_EVIDENCE_INVALID',503);
        if(!is_string($payload)||strlen($payload)>16384||!is_string($envelope['issuer']??null)||!is_string($envelope['hmac_sha256']??null))throw new RegistrationKycException('KYC_AUTHORITY_EVIDENCE_INVALID',503);
        $source=$this->sources['issuers'][$envelope['issuer']]??null;
        if(!is_array($source)||($source['approved']??null)!==true||!is_string($source['verification_key_file']??null)
            ||!is_string($source['approval_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$source['approval_sha256']))throw new RegistrationKycException('KYC_AUTHORITY_SOURCE_NOT_APPROVED',503);
        $key=RegistrationRuntimeConfiguration::privateBytes($source['verification_key_file'],32);
        if(strlen($key)!==32||!hash_equals(hash_hmac('sha256',$payload,$key),$envelope['hmac_sha256']))throw new RegistrationKycException('KYC_AUTHORITY_SIGNATURE_INVALID',503);
        $v=TrustedFactEnvelope::object($payload);
        $allowed=['intake_id','user_id','revision','id_type','profile_id','id_evidence_id','id_evidence_sha256','synthetic_only','verified_at','expires_at',
            'eligibility_version','document_authenticity_passed','eligibility_policy_passed','fraud_review_clear','request_sha256','request_nonce','duplicate_account_clear','resident_link_id',
            'source_approval_sha256','policy_sha256'];
        if(array_diff(array_keys($v),$allowed)!==[]||($v['source_approval_sha256']??null)!==$source['approval_sha256']
            ||($v['policy_sha256']??null)!==$this->policySha256)throw new RegistrationKycException('KYC_AUTHORITY_POLICY_MISMATCH',503);
        foreach(['intake_id','user_id','revision','id_type','profile_id','id_evidence_id','id_evidence_sha256']as $k)
            if(($v[$k]??null)!==($context[$k]??null))throw new RegistrationKycException('KYC_AUTHORITY_CONTEXT_MISMATCH',503);
        if(($v['synthetic_only']??null)!==false||!is_int($v['verified_at']??null)||$v['verified_at']>$now
            ||!is_int($v['expires_at']??null)||$v['expires_at']<=$now||$v['verified_at']<1||$v['expires_at']-$v['verified_at']>3600
            ||!is_string($v['eligibility_version']??null)||!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$v['eligibility_version']))
            throw new RegistrationKycException('KYC_AUTHORITY_EVIDENCE_EXPIRED',503);
        if($v['eligibility_version']!==$this->sources['version']||!preg_match('/^[a-f0-9]{64}$/D',$this->policySha256))throw new RegistrationKycException('KYC_AUTHORITY_POLICY_MISMATCH',503);
        $out=['eligibility_version'=>$v['eligibility_version'],'eligibility_sha256'=>$this->policySha256,'authority_receipt_sha256'=>hash('sha256',$raw)];
        $out['authority_verified_at']=$v['verified_at'];$out['authority_expires_at']=$v['expires_at'];
        if(isset($v['request_sha256'],$v['request_nonce'])){
            RegistrationIntakePersistenceData::hex($v['request_sha256'],64);RegistrationIntakePersistenceData::hex($v['request_nonce'],32);
            $out['request_sha256']=$v['request_sha256'];$out['request_nonce']=$v['request_nonce'];
        }
        foreach(['document_authenticity_passed','eligibility_policy_passed','fraud_review_clear']as $k){
            if(!is_bool($v[$k]??null))throw new RegistrationKycException('KYC_AUTHORITY_FACT_INVALID',503);$out[$k]=$v[$k];
        }
        if(isset($v['duplicate_account_clear'])){
            if(!is_bool($v['duplicate_account_clear']))throw new RegistrationKycException('KYC_AUTHORITY_FACT_INVALID',503);
            $out['duplicate_account_clear']=$v['duplicate_account_clear'];
        }
        if(array_key_exists('resident_link_id',$v)){
            if($v['resident_link_id']!==null&&(!is_int($v['resident_link_id'])||$v['resident_link_id']<1))throw new RegistrationKycException('KYC_AUTHORITY_FACT_INVALID',503);
            $out['resident_link_id']=$v['resident_link_id'];
        }
        return $out;
    }
}

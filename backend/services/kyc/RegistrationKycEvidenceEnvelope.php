<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycService.php';

/** Optional byte codec for future approved PRIVATE B2 storage, not another upload
 * service. No filesystem/DB/key loading or retention policy. Key custody/rotation,
 * access audit and deletion must be implemented before real biometric retention.
 * Authentication binds ciphertext to owner, intake, revision, attempt and purpose.
 */
final class RegistrationKycEvidenceEnvelope
{
    public function __construct(#[SensitiveParameter] private readonly string $key,private readonly string $keyId)
    {
        if(strlen($key)!==32||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$keyId)||!function_exists('openssl_encrypt'))
            throw new RegistrationKycException('KYC_EVIDENCE_KEY_UNAVAILABLE',503);
    }
    public function seal(#[SensitiveParameter] string $bytes,array $serverBinding):string
    {
        if(strlen($bytes)<1||strlen($bytes)>4000000)throw new RegistrationKycException('KYC_EVIDENCE_SIZE',422);
        $aad=$this->aad($serverBinding);$nonce=random_bytes(12);$tag='';
        $cipher=openssl_encrypt($bytes,'aes-256-gcm',$this->key,OPENSSL_RAW_DATA,$nonce,$tag,$aad,16);
        if($cipher===false)throw new RegistrationKycException('KYC_EVIDENCE_SEAL_FAILED',503);
        return json_encode(['version'=>1,'key_id'=>$this->keyId,'nonce'=>base64_encode($nonce),
            'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)],JSON_THROW_ON_ERROR);
    }
    public function open(#[SensitiveParameter] string $envelope,array $serverBinding):string
    {
        try{
            if(strlen($envelope)>5340000)throw new RuntimeException();
            $v=json_decode($envelope,true,8,JSON_THROW_ON_ERROR);
            if(!is_array($v)||array_keys($v)!==['version','key_id','nonce','tag','ciphertext']
                ||$v['version']!==1||$v['key_id']!==$this->keyId)throw new RuntimeException();
            foreach(['nonce','tag','ciphertext'] as $k){if(!is_string($v[$k]))throw new RuntimeException();
                $v[$k]=base64_decode($v[$k],true);if($v[$k]===false)throw new RuntimeException();}
            if(strlen($v['nonce'])!==12||strlen($v['tag'])!==16||strlen($v['ciphertext'])<1||strlen($v['ciphertext'])>4000000)throw new RuntimeException();
            $bytes=openssl_decrypt($v['ciphertext'],'aes-256-gcm',$this->key,OPENSSL_RAW_DATA,$v['nonce'],$v['tag'],$this->aad($serverBinding));
            if($bytes===false)throw new RuntimeException();return $bytes;
        }catch(Throwable){throw new RegistrationKycException('KYC_EVIDENCE_AUTHENTICATION_FAILED',403);}
    }
    private function aad(array $b):string
    {
        $allowed=['user_id','intake_id','revision','attempt_id','evidence_id','purpose'];
        if(count($b)!==count($allowed)||array_diff(array_keys($b),$allowed)!==[]
            ||!is_int($b['user_id']??null)||$b['user_id']<1||!is_int($b['revision']??null)||$b['revision']<1
            ||!in_array($b['purpose']??null,['id_portrait','liveness_reference','provider_assessment'],true))
            throw new RegistrationKycException('KYC_EVIDENCE_BINDING_INVALID',422);
        foreach(['intake_id','attempt_id','evidence_id'] as $k)
            if(!is_string($b[$k]??null)||!preg_match('/^[a-f0-9]{32}$/D',$b[$k]))throw new RegistrationKycException('KYC_EVIDENCE_BINDING_INVALID',422);
        $ordered=[];foreach($allowed as $k)$ordered[$k]=$b[$k];
        return 'oroconnect-kyc-private-v1:'.$this->keyId.':'.json_encode($ordered,JSON_THROW_ON_ERROR);
    }
}

<?php
declare(strict_types=1);

/** Byte codec within the existing IdentityUploadService. No second file service,
 * key loading, privacy decision or public endpoint. Use a managed external key.
 */
final class IdentityEvidenceCipher
{
    public function __construct(#[SensitiveParameter] private readonly string $key,private readonly string $keyId)
    {
        if(strlen($key)!==32||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$keyId)||!function_exists('openssl_encrypt'))throw new RuntimeException('IDENTITY_KEY_UNAVAILABLE');
    }
    private function aad(string $reference,array $binding): string
    {
        if(!preg_match('~^uploads/id_verify/[a-f0-9]{64}\.(?:jpg|png)$~D',$reference)
            ||count($binding)!==3||array_diff(array_keys($binding),['intake_id','revision','side'])
            ||!is_string($binding['intake_id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$binding['intake_id'])
            ||!is_int($binding['revision']??null)||$binding['revision']<1||$binding['revision']>10
            ||!in_array($binding['side']??null,['front','back'],true))throw new RuntimeException('IDENTITY_ENCRYPTION_BINDING_INVALID');
        return json_encode(['oroconnect-private-id-v1',$this->keyId,$reference,$binding['intake_id'],$binding['revision'],$binding['side']],JSON_THROW_ON_ERROR);
    }
    public function seal(#[SensitiveParameter] string $bytes,string $reference,array $binding): string
    {
        if(strlen($bytes)<1||strlen($bytes)>4000000)throw new RuntimeException('IDENTITY_ENCRYPTION_SIZE');
        $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($bytes,'aes-256-gcm',$this->key,OPENSSL_RAW_DATA,$iv,$tag,$this->aad($reference,$binding),16);
        if($cipher===false)throw new RuntimeException('IDENTITY_ENCRYPTION_FAILED');
        return json_encode(['version'=>1,'key_id'=>$this->keyId,'iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'body'=>base64_encode($cipher)],JSON_THROW_ON_ERROR);
    }
    public function open(#[SensitiveParameter] string $envelope,string $reference,array $binding): string
    {
        try{
            if(strlen($envelope)>5340000)throw new RuntimeException();$v=json_decode($envelope,true,8,JSON_THROW_ON_ERROR);
            if(!is_array($v)||array_keys($v)!==['version','key_id','iv','tag','body']||$v['version']!==1||$v['key_id']!==$this->keyId)throw new RuntimeException();
            foreach(['iv','tag','body']as $k){if(!is_string($v[$k]))throw new RuntimeException();$v[$k]=base64_decode($v[$k],true);if($v[$k]===false)throw new RuntimeException();}
            if(strlen($v['iv'])!==12||strlen($v['tag'])!==16||strlen($v['body'])<1||strlen($v['body'])>4000000)throw new RuntimeException();
            $plain=openssl_decrypt($v['body'],'aes-256-gcm',$this->key,OPENSSL_RAW_DATA,$v['iv'],$v['tag'],$this->aad($reference,$binding));
            if($plain===false)throw new RuntimeException();return $plain;
        }catch(Throwable){throw new RuntimeException('IDENTITY_EVIDENCE_AUTHENTICATION_FAILED');}
    }
}

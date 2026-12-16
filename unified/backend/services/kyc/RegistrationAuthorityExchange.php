<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationTrustedIdentityFacts.php';
/** Server-only dispatch contract for an APPROVED automated processor. A private
 * inbox is transport, not an invented registry or a successful verification.
 * The processor must bind signed results to request nonce/digest and original
 * owned evidence. A missing/expired/negative result cannot confer approval.
 */
final class RegistrationAuthorityExchange
{
    public function __construct(private readonly string $directory,private readonly array $sources,private readonly string $policyPin){}
    public function request(array $context,int $now):array
    {
        if($now<1||!preg_match('/^[a-f0-9]{64}$/D',$this->policyPin))throw new RegistrationKycException('KYC_AUTHORITY_CONTEXT_MISMATCH',503);
        if(($this->sources['transport']??null)!=='private-inbox-v1'||($this->sources['automated_processor_authorized']??null)!==true
            ||!is_int($this->sources['expires_at']??null)||$this->sources['expires_at']<=$now
            ||!is_string($this->sources['approval_reference']??null)||!is_int($this->sources['request_ttl_seconds']??null)
            ||$this->sources['request_ttl_seconds']<1||$this->sources['request_ttl_seconds']>3600)throw new RegistrationKycException('KYC_AUTHORITY_PROCESSOR_NOT_CONFIGURED',503);
        $safe=[];foreach(['intake_id','user_id','revision','id_type','profile_id','id_evidence_id','id_evidence_sha256']as $k){if(!array_key_exists($k,$context))throw new RegistrationKycException('KYC_AUTHORITY_CONTEXT_MISMATCH',503);$safe[$k]=$context[$k];}
        RegistrationIntakePersistenceData::hex($safe['intake_id'],32);RegistrationIntakePersistenceData::hex($safe['id_evidence_id'],32);RegistrationIntakePersistenceData::hex($safe['id_evidence_sha256'],64);
        if(!is_int($safe['user_id'])||$safe['user_id']<1||!is_int($safe['revision'])||$safe['revision']<1||$safe['revision']>10
            ||!in_array($safe['id_type'],['national_id','postal_id','drivers_license'],true)||!is_string($safe['profile_id'])
            ||!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$safe['profile_id']))throw new RegistrationKycException('KYC_AUTHORITY_CONTEXT_MISMATCH',503);
        $root=realpath($this->directory);if(!$root||is_link($this->directory)||str_contains(strtolower(str_replace('\\','/',$root)),'/htdocs/')
            ||(PHP_OS_FAMILY!=='Windows'&&(fileperms($root)&0077)!==0))throw new RegistrationKycException('KYC_AUTHORITY_EXCHANGE_UNAVAILABLE',503);
        $digest=hash('sha256',RegistrationIntakePersistenceData::json([$safe,$this->policyPin]));$path=$root.DIRECTORY_SEPARATOR.$digest.'.request.json';
        if(file_exists($path)||is_link($path)){
            $v=TrustedFactEnvelope::object(RegistrationRuntimeConfiguration::privateBytes($path,16384));
            if(array_keys($v)!==['contract','request_sha256','nonce','context','policy_sha256','issued_at','expires_at']
                ||$v['contract']!=='registration-authority.v1'||$v['context']!==$safe||$v['policy_sha256']!==$this->policyPin||$v['request_sha256']!==$digest
                ||!is_string($v['nonce'])||!preg_match('/^[a-f0-9]{32}$/D',$v['nonce'])||!is_int($v['issued_at'])||!is_int($v['expires_at'])
                ||$v['issued_at']>$now||$v['expires_at']<=$now||$v['expires_at']-$v['issued_at']>$this->sources['request_ttl_seconds'])throw new RegistrationKycException('KYC_AUTHORITY_REQUEST_EXPIRED_REVIEW_REQUIRED',503);
            return $v;
        }
        $v=['contract'=>'registration-authority.v1','request_sha256'=>$digest,'nonce'=>bin2hex(random_bytes(16)),
            'context'=>$safe,'policy_sha256'=>$this->policyPin,'issued_at'=>$now,'expires_at'=>min($this->sources['expires_at'],$now+$this->sources['request_ttl_seconds'])];
        $f=@fopen($path,'xb');if(!$f)throw new RegistrationKycException('KYC_AUTHORITY_DISPATCH_UNCERTAIN',503);
        try{if(PHP_OS_FAMILY!=='Windows'&&!chmod($path,0600))throw new RuntimeException();$body=RegistrationIntakePersistenceData::json($v);
            if(fwrite($f,$body)!==strlen($body)||!fflush($f)||(function_exists('fsync')&&!fsync($f)))throw new RuntimeException();
        }catch(Throwable){throw new RegistrationKycException('KYC_AUTHORITY_DISPATCH_UNCERTAIN',503);}finally{fclose($f);}
        return $v;
    }
    public function resolve(array $context,int $now):array
    {
        $request=$this->request($context,$now);
        if(array_key_exists('local_registry',$this->sources)){
            require_once __DIR__.'/RegistrationRegistryProducer.php';
            if(!is_array($this->sources['local_registry']))throw new RegistrationKycException('KYC_REGISTRY_APPROVED_SNAPSHOT_REQUIRED',503);
            (new RegistrationRegistryProducer($this->sources['local_registry'],false))->publish($this->directory,$request,$this->sources,$this->policyPin,$now);
        }
        $result=(new RegistrationTrustedIdentityFacts($this->directory,$this->sources,$this->policyPin))->resolve($context,$now);
        if(($result['request_sha256']??null)!==$request['request_sha256']||($result['request_nonce']??null)!==$request['nonce'])throw new RegistrationKycException('KYC_AUTHORITY_REQUEST_BINDING_REQUIRED',503);
        if($result['authority_verified_at']<$request['issued_at']||$result['authority_expires_at']>$request['expires_at'])throw new RegistrationKycException('KYC_AUTHORITY_REQUEST_BINDING_REQUIRED',503);
        if(!is_bool($result['duplicate_account_clear']??null))throw new RegistrationKycException('KYC_AUTHORITY_DUPLICATE_RESULT_REQUIRED',503);
        if(isset($this->sources['local_registry'])){require_once __DIR__.'/RegistrationRegistryImport.php';RegistrationRegistryImport::audit($this->directory,$context,$result);}
        return $result;
    }
}

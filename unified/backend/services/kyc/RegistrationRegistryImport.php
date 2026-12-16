<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationRegistryProducer.php';
/** Explicit import of a data-owner-approved private snapshot, never a guessed
 * masterlist/issuer decision. Validates full original schema through the SAME
 * evaluator and publishes immutable bytes + signed sanitized import receipt.
 */
final class RegistrationRegistryImport
{
    public static function import(array $policy,string $incoming,string $targetDirectory,string $receiptKeyFile,int $actor,string $operation,bool $synthetic):array
    {
        if($actor<1||!preg_match('/^[a-f0-9]{32}$/D',$operation))throw new RuntimeException('REGISTRY_IMPORT_OPERATOR_REQUIRED');
        $root=TrustedFactEnvelope::directory($targetDirectory);$raw=RegistrationRuntimeConfiguration::privateBytes($incoming,1048576);
        if(($policy['snapshot_sha256']??null)!==hash('sha256',$raw))throw new RuntimeException('REGISTRY_IMPORT_INTEGRITY');
        $v=TrustedFactEnvelope::object($raw,10);$candidate=$policy;$candidate['snapshot_file']=$incoming;
        // An absent match is a NEGATIVE result, used only to execute full schema,
        // scope, expiry and duplicate validation without asserting real identity.
        (new RegistrationRegistryProducer($candidate,$synthetic))->evaluate(['intake_id'=>str_repeat('0',32),'user_id'=>1,'revision'=>1,
            'id_type'=>'national_id','profile_id'=>'schema-validation-only','id_evidence_sha256'=>str_repeat('0',64)],time());
        $key=RegistrationRuntimeConfiguration::privateBytes($receiptKeyFile,32);if(strlen($key)!==32)throw new RuntimeException('REGISTRY_IMPORT_KEY_REQUIRED');
        $path=$root.DIRECTORY_SEPARATOR.$policy['snapshot_sha256'].'.snapshot.json';
        if(($policy['snapshot_file']??null)!==$path)throw new RuntimeException('REGISTRY_IMPORT_DESTINATION_NOT_REVIEWED');
        // Never overwrite/retry an uncertain import. Existing accepted imports
        // may be selected by their reviewed policy, not silently reimported.
        $f=@fopen($path,'xb');if(!$f)throw new RuntimeException('REGISTRY_IMPORT_ALREADY_EXISTS_OR_UNCERTAIN');
        try{if(PHP_OS_FAMILY!=='Windows'&&!chmod($path,0600))throw new RuntimeException('REGISTRY_IMPORT_PERMISSIONS');
            if(fwrite($f,$raw)!==strlen($raw)||!fflush($f)||(function_exists('fsync')&&!fsync($f)))throw new RuntimeException('REGISTRY_IMPORT_UNCERTAIN');
        }finally{fclose($f);}
        if(!hash_equals($policy['snapshot_sha256'],hash('sha256',RegistrationRuntimeConfiguration::privateBytes($path,1048576))))throw new RuntimeException('REGISTRY_IMPORT_UNCERTAIN');
        $receipt=['contract'=>'registration-registry-import.v1','operation_id'=>$operation,'actor_id'=>$actor,'snapshot_sha256'=>$policy['snapshot_sha256'],
            'policy_sha256'=>hash('sha256',TrustedFactEnvelope::json($policy)),'imported_at'=>time(),'expires_at'=>$v['expires_at'],
            'counts'=>['documents'=>count($v['documents']),'persons'=>count($v['persons']),'accounts'=>count($v['accounts'])],
            'synthetic_only'=>$synthetic];
        $payload=TrustedFactEnvelope::json($receipt);
        TrustedFactEnvelope::exclusiveRequest($root.DIRECTORY_SEPARATOR.$operation.'.import.json',['payload'=>$payload,'hmac_sha256'=>hash_hmac('sha256',$payload,$key)]);
        return ['status'=>'REGISTRY_IMPORT_VERIFIED','snapshot_sha256'=>$policy['snapshot_sha256'],'counts'=>$receipt['counts'],'operation_id'=>$operation];
    }
    public static function audit(string $directory,array $context,array $result):void
    {
        $root=TrustedFactEnvelope::directory($directory);$digest=$result['request_sha256']??'';
        if(!preg_match('/^[a-f0-9]{64}$/D',$digest))throw new RuntimeException('REGISTRY_AUDIT_BINDING_REQUIRED');
        $safe=[];foreach(['intake_id','user_id','revision','id_type','profile_id','id_evidence_id','id_evidence_sha256']as $k){
            if(!array_key_exists($k,$context))throw new RuntimeException('REGISTRY_AUDIT_BINDING_REQUIRED');$safe[$k]=$context[$k];
        }
        $body=['contract'=>'registration-registry-use.v1','request_sha256'=>$digest,'request_nonce'=>$result['request_nonce'],
            'context_sha256'=>hash('sha256',TrustedFactEnvelope::json($safe)),'result_receipt_sha256'=>$result['authority_receipt_sha256'],
            'expires_at'=>$result['authority_expires_at'],
            'outcome'=>array_intersect_key($result,array_flip(['document_authenticity_passed','eligibility_policy_passed','fraud_review_clear','duplicate_account_clear']))];
        $path=$root.DIRECTORY_SEPARATOR.$digest.'.use.json';
        if(file_exists($path)||is_link($path)){
            if(TrustedFactEnvelope::object(RegistrationRuntimeConfiguration::privateBytes($path,8192))!==$body)throw new RuntimeException('REGISTRY_AUDIT_CONFLICT');return;
        }
        TrustedFactEnvelope::exclusiveRequest($path,$body);
    }
}

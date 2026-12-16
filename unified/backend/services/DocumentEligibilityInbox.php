<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentEligibilityService.php';
require_once __DIR__.'/TrustedFactEnvelope.php';
require_once __DIR__.'/kyc/RegistrationRuntimeConfiguration.php';

/** Candidate server-only private exchange. The actual institutional producer is
 * external. A request never proves eligibility; absence/signature/freshness fails
 * closed before the existing transactional decision/status/audit commit.
 */
final class DocumentEligibilityInbox implements DocumentEligibilitySource
{
    private readonly string $root;private readonly string $key;
    public function __construct(private readonly array $policy,bool $synthetic)
    {
        if(($policy['contract']??null)!=='document-eligibility-inbox.v1'||($policy['approved']??null)!==true
            ||($policy['synthetic_only']??null)!==$synthetic||!is_string($policy['issuer']??null)
            ||!preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$policy['issuer'])
            ||!is_string($policy['approval_reference']??null)||!preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$policy['approval_reference'])
            ||!is_string($policy['approval_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$policy['approval_sha256'])
            ||!is_int($policy['expires_at']??null)||$policy['expires_at']<=time()
            ||!is_int($policy['request_ttl_seconds']??null)||$policy['request_ttl_seconds']<1||$policy['request_ttl_seconds']>3600
            ||!is_string($policy['directory']??null)||!is_string($policy['key_file']??null))throw new RuntimeException('DOCUMENT_ELIGIBILITY_APPROVED_POLICY_REQUIRED');
        $this->root=TrustedFactEnvelope::directory($policy['directory']);
        $this->key=RegistrationRuntimeConfiguration::privateBytes($policy['key_file'],32);
        if(strlen($this->key)!==32)throw new RuntimeException('DOCUMENT_ELIGIBILITY_KEY_REQUIRED');
    }
    public static function fromConfiguration(array $c):?self
    {
        if(!isset($c['document_eligibility']))return null;
        if(!in_array($c['environment']??null,['isolated-development','genuine-development','official-release'],true)&&!isset($c['_official_release']))throw new RuntimeException('DOCUMENT_ELIGIBILITY_RUNTIME_NOT_ADMITTED');
        return new self($c['document_eligibility'],($c['environment']??null)==='isolated-development');
    }
    public function evaluate(array $boundContext):array
    {
        try{
            $now=time();if($this->policy['expires_at']<=$now)throw new RuntimeException();
            if(array_keys($boundContext)!==['request_id','request_context_sha256','policy_sha256','operation_sha256']
                ||!is_int($boundContext['request_id'])||$boundContext['request_id']<1)throw new RuntimeException();
            foreach(['request_context_sha256','policy_sha256','operation_sha256']as $k)
                if(!is_string($boundContext[$k])||!preg_match('/^[a-f0-9]{64}$/D',$boundContext[$k]))throw new RuntimeException();
            $digest=hash('sha256',TrustedFactEnvelope::json([$boundContext,$this->policy['approval_sha256']]));
            $requestPath=$this->root.DIRECTORY_SEPARATOR.$digest.'.request.json';
            if(!file_exists($requestPath)&&!is_link($requestPath))TrustedFactEnvelope::exclusiveRequest($requestPath,
                ['contract'=>'document-eligibility-request.v1','context'=>$boundContext,'request_sha256'=>$digest,
                    'nonce'=>bin2hex(random_bytes(16)),'issued_at'=>$now,'expires_at'=>min($this->policy['expires_at'],$now+$this->policy['request_ttl_seconds'])]);
            $request=TrustedFactEnvelope::object(RegistrationRuntimeConfiguration::privateBytes($requestPath,8192));
            if(array_keys($request)!==['contract','context','request_sha256','nonce','issued_at','expires_at']
                ||$request['contract']!=='document-eligibility-request.v1'||$request['context']!==$boundContext
                ||$request['request_sha256']!==$digest||!is_string($request['nonce'])||!preg_match('/^[a-f0-9]{32}$/D',$request['nonce'])
                ||!is_int($request['issued_at'])||!is_int($request['expires_at'])||$request['issued_at']>$now
                ||$request['expires_at']<=$now||$request['expires_at']-$request['issued_at']>$this->policy['request_ttl_seconds'])throw new RuntimeException();
            $resultPath=$this->root.DIRECTORY_SEPARATOR.$digest.'.result.json';
            if(!file_exists($resultPath)&&!is_link($resultPath))throw new DocumentWorkflowException('Approved eligibility source result is pending. Keep this operation and check it after the source responds.',409);
            $raw=RegistrationRuntimeConfiguration::privateBytes($resultPath,16384);
            $e=TrustedFactEnvelope::object($raw);
            if(array_keys($e)!==['payload','hmac_sha256']||!is_string($e['payload'])||!is_string($e['hmac_sha256'])
                ||!preg_match('/^[a-f0-9]{64}$/D',$e['hmac_sha256'])||!hash_equals(hash_hmac('sha256',$e['payload'],$this->key),$e['hmac_sha256']))throw new RuntimeException();
            $p=TrustedFactEnvelope::object($e['payload']);
            if(array_keys($p)!==['contract','issuer','approval_sha256','synthetic_only','request_sha256','nonce','context','outcome','reason_code','source_evidence_sha256','issued_at','expires_at']
                ||$p['contract']!=='document-eligibility-result.v1'||$p['issuer']!==$this->policy['issuer']||$p['approval_sha256']!==$this->policy['approval_sha256']
                ||$p['synthetic_only']!==$this->policy['synthetic_only']||$p['request_sha256']!==$digest||$p['nonce']!==$request['nonce']||$p['context']!==$boundContext
                ||!in_array($p['outcome'],['eligible','ineligible','manual_review'],true)||!is_string($p['reason_code'])||!preg_match('/^[a-z][a-z0-9_]{0,59}$/D',$p['reason_code'])
                ||!is_string($p['source_evidence_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$p['source_evidence_sha256'])
                ||!is_int($p['issued_at'])||!is_int($p['expires_at'])||$p['issued_at']<$request['issued_at']||$p['issued_at']>$now
                ||$p['expires_at']<=$now||$p['expires_at']>$request['expires_at'])throw new RuntimeException();
            return ['context'=>$boundContext,'outcome'=>$p['outcome'],'reason_code'=>$p['reason_code'],
                'evidence_sha256'=>hash('sha256',$raw),'expires_at'=>$p['expires_at']];
        }catch(DocumentWorkflowException $e){throw $e;}
        catch(Throwable){throw new DocumentWorkflowException('Trusted eligibility evidence is missing, invalid or expired. Request remains pending.',503);}
    }
}

<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationRuntimeConfiguration.php';
require_once __DIR__.'/../TrustedFactEnvelope.php';

/** A real evaluator/publisher for authorized institutional exports, not an issuer
 * API or a fabricated masterlist. Stable identity-to-evidence bindings and explicit
 * issuer determinations must ALREADY exist in the approved snapshot. No names or
 * purok heuristics grant clearance. No public input, DB write or provider call.
 */
final class RegistrationRegistryProducer
{
    public function __construct(private readonly array $p,private readonly bool $synthetic)
    {
        if(array_keys($p)!==['contract','execution_authorized','synthetic_only','issuer','snapshot_file','snapshot_sha256',
            'jurisdiction','account_scope_sha256','eligibility_rule_sha256','max_age_seconds','expires_at']
            ||$p['contract']!=='registration-registry-snapshot.v1'||$p['execution_authorized']!==true||$p['synthetic_only']!==$synthetic
            ||!self::key($p['issuer'])||!self::key($p['jurisdiction'])||!self::hex($p['snapshot_sha256'])||!self::hex($p['account_scope_sha256'])||!self::hex($p['eligibility_rule_sha256'])
            ||!is_string($p['snapshot_file'])||!is_int($p['max_age_seconds'])||$p['max_age_seconds']<1||$p['max_age_seconds']>3600
            ||!is_int($p['expires_at'])||$p['expires_at']<=time())throw new RuntimeException('REGISTRY_APPROVED_SNAPSHOT_REQUIRED');
    }
    private static function key(mixed $v):bool{return is_string($v)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D',$v)===1;}
    private static function hex(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    private static function id(mixed $v):bool{return is_int($v)&&$v>0&&$v<=2147483647;}
    public static function requestDigest(array $context,string $pin):string
    {
        $safe=[];foreach(['intake_id','user_id','revision','id_type','profile_id','id_evidence_id','id_evidence_sha256']as $k){
            if(!array_key_exists($k,$context))throw new RegistrationKycException('KYC_REGISTRY_REQUEST_BINDING_REQUIRED',503);$safe[$k]=$context[$k];
        }
        foreach(['intake_id'=>32,'id_evidence_id'=>32,'id_evidence_sha256'=>64]as $key=>$length)
            if(!is_string($safe[$key])||!preg_match('/^[a-f0-9]{'.$length.'}$/D',$safe[$key]))throw new RegistrationKycException('KYC_REGISTRY_REQUEST_BINDING_REQUIRED',503);
        if(!self::id($safe['user_id'])||!is_int($safe['revision'])||$safe['revision']<1||$safe['revision']>10
            ||!in_array($safe['id_type'],['national_id','postal_id','drivers_license'],true)
            ||!is_string($safe['profile_id'])||!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$safe['profile_id'])||!self::hex($pin))
            throw new RegistrationKycException('KYC_REGISTRY_REQUEST_BINDING_REQUIRED',503);
        return hash('sha256',TrustedFactEnvelope::json([$safe,$pin]));
    }
    public function evaluate(array $context,int $now):array
    {
        try{
            if($now<1||$this->p['expires_at']<=$now||!self::hex($context['id_evidence_sha256']??null)
                ||!self::id($context['user_id']??null))throw new RuntimeException();
            $raw=RegistrationRuntimeConfiguration::privateBytes($this->p['snapshot_file'],1048576);
            if(!hash_equals($this->p['snapshot_sha256'],hash('sha256',$raw)))throw new RuntimeException();
            $s=TrustedFactEnvelope::object($raw,10);
            if(array_keys($s)!==['contract','synthetic_only','exported_at','expires_at','jurisdiction','account_scope_sha256',
                'complete_account_scope','documents','persons','accounts']||$s['contract']!=='registration-registry-records.v1'
                ||$s['synthetic_only']!==$this->synthetic||$s['jurisdiction']!==$this->p['jurisdiction']
                ||$s['account_scope_sha256']!==$this->p['account_scope_sha256']||$s['complete_account_scope']!==true
                ||!is_int($s['exported_at'])||!is_int($s['expires_at'])||$s['exported_at']<1||$s['exported_at']>$now
                ||$s['expires_at']<=$now||$s['expires_at']>$this->p['expires_at']
                ||$s['expires_at']-$s['exported_at']>$this->p['max_age_seconds'])throw new RuntimeException();
            foreach(['documents','persons','accounts']as $k)if(!is_array($s[$k])||!array_is_list($s[$k])||count($s[$k])>3000)throw new RuntimeException();
            $docs=[];$people=[];$residents=[];$accounts=[];
            foreach($s['documents']as $d){
                if(!is_array($d)||array_keys($d)!==['intake_id','user_id','revision','evidence_sha256','id_type','profile_id','identity_key',
                    'authenticity_state','eligibility_state','eligibility_rule_sha256','valid_until','source_reference']
                    ||!is_string($d['intake_id'])||!preg_match('/^[a-f0-9]{32}$/D',$d['intake_id'])||!self::id($d['user_id'])
                    ||!is_int($d['revision'])||$d['revision']<1||$d['revision']>10||!self::hex($d['evidence_sha256'])
                    ||!in_array($d['id_type'],['national_id','postal_id','drivers_license'],true)||!self::key($d['profile_id'])||!self::key($d['identity_key'])
                    ||!in_array($d['authenticity_state'],['authentic','invalid','uncertain'],true)
                    ||!in_array($d['eligibility_state'],['eligible','ineligible','uncertain'],true)
                    ||$d['eligibility_rule_sha256']!==$this->p['eligibility_rule_sha256']||!is_int($d['valid_until'])
                    ||!self::key($d['source_reference']))throw new RuntimeException();
                $binding=TrustedFactEnvelope::json([$d['intake_id'],$d['user_id'],$d['revision'],$d['evidence_sha256']]);
                if(isset($docs[$binding]))throw new RuntimeException();$docs[$binding]=$d;
            }
            foreach($s['persons']as $r){
                if(!is_array($r)||array_keys($r)!==['identity_key','resident_id','jurisdiction','residency_state','valid_from','valid_until','fraud_state']
                    ||!self::key($r['identity_key'])||isset($people[$r['identity_key']])||!self::id($r['resident_id'])||isset($residents[$r['resident_id']])
                    ||!self::key($r['jurisdiction'])||!in_array($r['residency_state'],['active','inactive','uncertain'],true)
                    ||!is_int($r['valid_from'])||!is_int($r['valid_until'])||$r['valid_from']<1||$r['valid_until']<=$r['valid_from']
                    ||!in_array($r['fraud_state'],['clear','flagged','unknown'],true))throw new RuntimeException();
                $people[$r['identity_key']]=$r;$residents[$r['resident_id']]=true;
            }
            foreach($s['accounts']as $r){
                if(!is_array($r)||array_keys($r)!==['identity_key','user_id','state']||!self::key($r['identity_key'])||!self::id($r['user_id'])
                    ||!in_array($r['state'],['pending','verified','suspended'],true)||isset($accounts[$r['identity_key']][$r['user_id']]))throw new RuntimeException();
                $accounts[$r['identity_key']][$r['user_id']]=$r['state'];
            }
            $binding=TrustedFactEnvelope::json([$context['intake_id']??null,$context['user_id'],$context['revision']??null,$context['id_evidence_sha256']]);
            $d=$docs[$binding]??null;$r=$d?($people[$d['identity_key']]??null):null;
            $auth=$d!==null&&$d['id_type']===($context['id_type']??null)&&$d['profile_id']===($context['profile_id']??null)
                &&$d['authenticity_state']==='authentic'&&$d['valid_until']>$now;
            $resident=$r!==null&&$r['jurisdiction']===$this->p['jurisdiction']&&$r['residency_state']==='active'
                &&$r['valid_from']<=$now&&$r['valid_until']>$now;
            $duplicate=$r!==null;
            foreach($r?($accounts[$r['identity_key']]??[]):[]as $user=>$state)
                if($user!==$context['user_id']||$state!=='pending')$duplicate=false;
            return ['document_authenticity_passed'=>$auth,'eligibility_policy_passed'=>$auth&&$resident&&$d['eligibility_state']==='eligible',
                'fraud_review_clear'=>$auth&&$resident&&$duplicate&&$r['fraud_state']==='clear',
                'duplicate_account_clear'=>$auth&&$resident&&$duplicate,
                'resident_link_id'=>$auth&&$resident?$r['resident_id']:null,
                'expires_at'=>min($s['expires_at'],$this->p['expires_at'],$d['valid_until']??$s['expires_at'],$r['valid_until']??$s['expires_at'])];
        }catch(Throwable){throw new RegistrationKycException('KYC_REGISTRY_SOURCE_UNAVAILABLE_OR_AMBIGUOUS',503);}
    }
    public function publish(string $directory,array $request,array $sources,string $policyPin,int $now):void
    {
        // Synthetic snapshots are testable as evaluators but MUST NOT publish
        // into the genuine consumer's namespace.
        if($this->synthetic)throw new RegistrationKycException('KYC_SYNTHETIC_REGISTRY_CANNOT_PUBLISH_GENUINE',503);
        $root=TrustedFactEnvelope::directory($directory);$c=$request['context']??[];
        $digest=self::requestDigest($c,$policyPin);
        if(array_keys($c)!==['intake_id','user_id','revision','id_type','profile_id','id_evidence_id','id_evidence_sha256'])
            throw new RegistrationKycException('KYC_REGISTRY_REQUEST_BINDING_REQUIRED',503);
        if(($request['contract']??null)!=='registration-authority.v1'||($request['request_sha256']??null)!==$digest
            ||($request['policy_sha256']??null)!==$policyPin||!is_string($request['nonce']??null)||!preg_match('/^[a-f0-9]{32}$/D',$request['nonce'])
            ||!is_int($request['issued_at']??null)||!is_int($request['expires_at']??null)||$request['issued_at']>$now||$request['expires_at']<=$now)
            throw new RegistrationKycException('KYC_REGISTRY_REQUEST_BINDING_REQUIRED',503);
        $path=$root.DIRECTORY_SEPARATOR.$digest.'.result.json';
        if(file_exists($path)||is_link($path))return; // consumer validates retained result; never overwrite/renew it
        $issuer=$sources['issuers'][$this->p['issuer']]??null;
        if(!is_array($issuer)||($issuer['approved']??null)!==true||!self::hex($issuer['approval_sha256']??null))throw new RegistrationKycException('KYC_AUTHORITY_SOURCE_NOT_APPROVED',503);
        $facts=$this->evaluate($c,$now);$expiry=min($request['expires_at'],$facts['expires_at'],$sources['expires_at']??0);
        if($expiry<=$now)throw new RegistrationKycException('KYC_REGISTRY_SOURCE_EXPIRED',503);
        $key=RegistrationRuntimeConfiguration::privateBytes($issuer['verification_key_file']??'',32);
        if(strlen($key)!==32)throw new RegistrationKycException('KYC_AUTHORITY_SIGNATURE_INVALID',503);
        unset($facts['expires_at']);
        $payload=TrustedFactEnvelope::json($c+['synthetic_only'=>false,'verified_at'=>$now,'expires_at'=>$expiry,
            'eligibility_version'=>$sources['version'],'request_sha256'=>$digest,'request_nonce'=>$request['nonce'],
            'source_approval_sha256'=>$issuer['approval_sha256'],'policy_sha256'=>$policyPin]+$facts);
        TrustedFactEnvelope::exclusiveRequest($path,['issuer'=>$this->p['issuer'],'payload'=>$payload,'hmac_sha256'=>hash_hmac('sha256',$payload,$key)]);
    }
}

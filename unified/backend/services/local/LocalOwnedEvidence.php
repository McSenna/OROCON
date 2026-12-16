<?php
declare(strict_types=1);
require_once __DIR__.'/../kyc/RegistrationKycProfilePortrait.php';
require_once __DIR__.'/../kyc/RegistrationKycEvidenceEnvelope.php';

/** Reuses the existing B2 document-source and authenticated evidence codec.
 * readEnvelope is a trusted private-storage port, not a URL/path from a request.
 * No new storage service, schema, upload route, key loader or retention policy.
 */
final class LocalOwnedEvidence
{
    public function __construct(private readonly RegistrationKycDocumentSource $documents,
        private readonly Closure $readEnvelope,private readonly RegistrationKycEvidenceEnvelope $codec,
        private readonly array $profiles=[],private readonly bool $syntheticOnly=true){}
    public function __invoke(int $user,array $attempt):array
    {
        $c=$attempt['context']??[];$capture=$attempt['capture']??[];
        if($user<1||($attempt['user_id']??null)!==$user||($c['user_id']??null)!==$user||($c['synthetic_only']??null)!==$this->syntheticOnly
            ||($capture['user_id']??null)!==$user||($capture['attempt_id']??null)!==($attempt['attempt_id']??null)
            ||($capture['synthetic_only']??null)!==$this->syntheticOnly)throw new RegistrationKycException('LOCAL_INPUT_OWNERSHIP');
        $e=$this->documents->ownedDocument($user,$c['intake_id'],$c['revision']);
        foreach(['user_id','intake_id','revision','id_type','profile_id']as $k)if(($e[$k]??null)!==$c[$k])throw new RegistrationKycException('LOCAL_DOCUMENT_CONTEXT');
        // Intake ownership binds the sealed ORIGINAL. Upright normalization may
        // rotate/re-encode it; bind those inference bytes independently below.
        $original=$e['original_sha256']??($e['sha256']??null);
        if(($e['evidence_id']??null)!==$c['id_evidence_id']||$original!==$c['id_evidence_sha256']
            ||($e['synthetic_only']??null)!==$this->syntheticOnly||($e['normalization']??null)!=='server_upright_v1'
            ||!is_string($e['bytes']??null)||strlen($e['bytes'])<1||strlen($e['bytes'])>4000000
            ||!is_string($e['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$e['sha256'])
            ||!hash_equals($e['sha256'],hash('sha256',$e['bytes'])))throw new RegistrationKycException('LOCAL_DOCUMENT_DIGEST');
        $p=$this->profiles[$c['profile_id']]??[];
        if(($p['id_type']??null)!==$c['id_type']||!in_array($c['id_type'],['national_id','postal_id','drivers_license'],true)
            ||($p['side']??null)!==($e['side']??null)||!in_array($p['side']??null,['front','back'],true)
            ||($p['synthetic_only']??null)!==$this->syntheticOnly||($p['layout_approved']??null)!==true
            ||!preg_match('/^[a-f0-9]{64}$/D',$p['validation_sha256']??''))throw new RegistrationKycException('LOCAL_PROFILE_UNAPPROVED');
        $box=$p['portrait_box']??null;
        if(!is_array($box)||!array_is_list($box)||count($box)!==4)throw new RegistrationKycException('LOCAL_PROFILE_BOX');
        foreach($box as $v)if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0||$v>1)throw new RegistrationKycException('LOCAL_PROFILE_BOX');
        if($box[2]<=0||$box[3]<=0||$box[0]+$box[2]>1||$box[1]+$box[3]>1)throw new RegistrationKycException('LOCAL_PROFILE_BOX');
        $binding=['user_id'=>$user,'intake_id'=>$c['intake_id'],'revision'=>$c['revision'],
            'attempt_id'=>$attempt['attempt_id'],'evidence_id'=>$capture['evidence_id'],'purpose'=>'liveness_reference'];
        $encrypted=($this->readEnvelope)($user,$attempt['attempt_id'],$capture['evidence_id']);
        if(!is_string($encrypted))throw new RegistrationKycException('LOCAL_CAPTURE_UNAVAILABLE');
        $bytes=$this->codec->open($encrypted,$binding);
        if(!hash_equals($capture['sha256'],hash('sha256',$bytes)))throw new RegistrationKycException('LOCAL_CAPTURE_DIGEST');
        return ['synthetic_only'=>$this->syntheticOnly,'original_document_sha256'=>$original,
            'normalized_document_sha256'=>$e['sha256'],'document_bytes'=>$e['bytes'],
            'selfie_bytes'=>$bytes,'portrait_box'=>$box];
    }
}

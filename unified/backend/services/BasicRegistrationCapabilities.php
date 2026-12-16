<?php
declare(strict_types=1);

/** Private server policy. OCR/email never confer identity approval. No provider defaults. */
final class BasicRegistrationCapabilities
{
    public const KEYS=['registration','email_otp','masterlist_matching','identity_document_capture','tesseract_ocr','manual_review','enhanced_facial_comparison'];
    public function __construct(private readonly array $policy,private readonly bool $synthetic,?int $now=null)
    {
        $now??=time();
        if(($policy['schema']??null)!=='oroconnect.basic-registration.v1'||($policy['mode']??null)!=='ocr-assisted-manual'
            ||($policy['synthetic_only']??null)!==$synthetic||($policy['approved']??null)!==true
            ||!is_int($policy['expires_at']??null)||$policy['expires_at']<=$now
            ||!is_string($policy['version']??null)||!preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$policy['version'])
            ||!is_string($policy['approval_reference']??null)||trim($policy['approval_reference'])===''||strlen($policy['approval_reference'])>160
            ||!is_string($policy['approval_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$policy['approval_sha256'])
            ||!is_array($policy['capabilities']??null)||array_diff(self::KEYS,array_keys($policy['capabilities']))!==[]
            ||array_diff(array_keys($policy['capabilities']),self::KEYS)!==[]
            ||!is_array($policy['reviewer_ids']??null)||!array_is_list($policy['reviewer_ids'])||$policy['reviewer_ids']===[]
            ||!is_array($policy['accepted_id_types']??null)||!array_is_list($policy['accepted_id_types'])||$policy['accepted_id_types']===[])
            throw new RuntimeException('BASIC_REGISTRATION_POLICY_REQUIRED');
        foreach(self::KEYS as $key)if(!is_bool($policy['capabilities'][$key]))throw new RuntimeException('BASIC_REGISTRATION_CAPABILITY_INVALID');
        foreach($policy['reviewer_ids']as $id)if(!is_int($id)||$id<1)throw new RuntimeException('BASIC_REGISTRATION_REVIEWER_INVALID');
        if(count(array_unique($policy['reviewer_ids']))!==count($policy['reviewer_ids'])||count(array_unique($policy['accepted_id_types']))!==count($policy['accepted_id_types']))throw new RuntimeException('BASIC_REGISTRATION_POLICY_INVALID');
        foreach($policy['accepted_id_types']as $id)if(!in_array($id,['national_id','postal_id','drivers_license'],true))throw new RuntimeException('BASIC_REGISTRATION_PROFILE_INVALID');
        // Scope cannot be enabled by a capability alone: review,OTP,evidence and
        // matching prerequisites remain mandatory for the basic path.
        if($this->enabled('registration'))foreach(['email_otp','masterlist_matching','identity_document_capture','tesseract_ocr','manual_review']as $key)
            if(!$this->enabled($key))throw new RuntimeException('BASIC_REGISTRATION_PREREQUISITES_REQUIRED');
    }
    public function enabled(string $capability):bool{return ($this->policy['capabilities'][$capability]??false)===true;}
    public function assertReviewer(int $actor):void
    {if(!$this->enabled('registration')||!$this->enabled('manual_review')||!in_array($actor,$this->policy['reviewer_ids'],true))throw new RuntimeException('BASIC_REGISTRATION_REVIEW_FORBIDDEN');}
    public function accepts(string $type):bool{return in_array($type,$this->policy['accepted_id_types'],true);}
    public function version():string{return $this->policy['version'];}
    public function synthetic():bool{return $this->synthetic;}
    public function assertCurrent():void{if($this->policy['expires_at']<=time())throw new RuntimeException('BASIC_REGISTRATION_POLICY_EXPIRED');}
    public function publicView():array{return ['schema'=>'oroconnect.basic-registration.v1','mode'=>'ocr-assisted-manual','synthetic_only'=>$this->synthetic,'version'=>$this->version(),
        'capabilities'=>$this->policy['capabilities'],'accepted_id_types'=>$this->policy['accepted_id_types'],'selfie_required'=>false,'facial_comparison_required'=>false,'automatic_identity_approval'=>false];}
}

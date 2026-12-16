<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentRequestCatalog.php';
require_once __DIR__.'/DocumentWorkflowException.php';

/** Pure interpretation of an institution-approved PRIVATE server artifact.
 * No amounts, legal proof, representative rights or signatories are defaulted.
 */
final class DocumentServicePolicy
{
    public const RESIDENT_FIELDS=['first_name','middle_name','last_name','suffix','birthdate','place_of_birth',
        'gender','civil_status','nationality','house_no','purok','address','contact_number','masterlist_status','verification_status'];
    public const TEMPLATES=['Barangay Business Clearance'=>'barangay-business-clearance.pdf',
        'Barangay Certification'=>'certification.pdf','Certificate of Indigency'=>'certificate-of-indigency.pdf'];
    public readonly string $sha256;
    public function __construct(private readonly array $policy,bool $synthetic,?int $now=null)
    {
        $now??=time();
        if(($policy['approved']??null)!==true||($policy['synthetic_only']??null)!==$synthetic
            ||!self::key($policy['version']??null,80)||!self::key($policy['approval_ref']??null,120)
            ||!self::hex($policy['approval_sha256']??null)||!is_int($policy['expires_at']??null)||$policy['expires_at']<=$now
            ||!is_array($policy['services']??null))throw new DocumentWorkflowException('Approved document-service policy is unavailable.',503);
        $types=array_keys($policy['services']);$expected=array_keys(DocumentRequestCatalog::services());sort($types);sort($expected);
        if($types!==$expected)throw new DocumentWorkflowException('Document policy must cover exactly the three approved services.',503);
        foreach($policy['services']as $type=>$s){
            if(!is_array($s)||!is_array($s['required_resident_fields']??null)||!array_is_list($s['required_resident_fields'])
                ||!array_reduce($s['required_resident_fields'],fn($ok,$field)=>$ok&&is_string($field)&&in_array($field,self::RESIDENT_FIELDS,true),true)
                ||!is_array($s['supporting_requirements']??null)||!array_is_list($s['supporting_requirements'])||count($s['supporting_requirements'])>12
                ||!is_array($s['proof_codes']??null)||!array_is_list($s['proof_codes'])||count($s['proof_codes'])<1||count($s['proof_codes'])>12
                ||!is_bool($s['processing_required']??null)||!is_bool($s['pickup_required']??null)
                ||!is_bool($s['representatives_allowed']??null)||!is_bool($s['automatic_approval_enabled']??null)
                ||!is_array($s['printable_statuses']??null)||!array_is_list($s['printable_statuses'])||count($s['printable_statuses'])<1
                ||!array_reduce($s['printable_statuses'],fn($ok,$status)=>$ok&&is_string($status)&&in_array($status,['approved','ready_for_pickup','released'],true),true)
                ||($s['template']??null)!==self::TEMPLATES[$type]||!self::hex($s['template_sha256']??null)
                ||!self::key($s['signatory_approval_ref']??null,120))throw new DocumentWorkflowException('Document-service policy is invalid.',503);
            foreach($s['proof_codes']as $code)if(!self::key($code,60))throw new DocumentWorkflowException('Document proof policy is invalid.',503);
            if(count(array_unique($s['proof_codes']))!==count($s['proof_codes'])||count(array_unique($s['required_resident_fields']))!==count($s['required_resident_fields']))throw new DocumentWorkflowException('Document policy must not repeat requirements.',503);
            $ids=[];foreach($s['supporting_requirements']as $r){
                if(!is_array($r)||!self::key($r['id']??null,60)||!is_string($r['label']??null)||preg_match('//u',$r['label'])!==1
                    ||trim($r['label'])===''||mb_strlen($r['label'])>200||in_array($r['id'],$ids,true))throw new DocumentWorkflowException('Supporting requirement policy is invalid.',503);
                $ids[]=$r['id'];
            }
            if(array_key_exists('automatic_rules',$s)){
                require_once __DIR__.'/DocumentPolicyEligibilitySource.php';
                DocumentPolicyEligibilitySource::validate($s['automatic_rules'],$ids);
            }
        }
        $this->sha256=hash('sha256',json_encode($policy,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }
    private static function key(mixed $v,int $length):bool{return is_string($v)&&strlen($v)<=$length&&preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]*$/D',$v)===1;}
    private static function hex(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    public static function fromConfiguration(array $c):self
    {if(!is_array($c['document_service_policy']??null))throw new DocumentWorkflowException('Approved document-service policy is required.',503);
        return new self($c['document_service_policy'],($c['environment']??null)==='isolated-development');}
    public function service(string $type):array
    {if($this->policy['expires_at']<=time())throw new DocumentWorkflowException('The document policy expired. Approved review is required.',503);
        if(!isset($this->policy['services'][$type]))throw new DocumentWorkflowException('This historical document requires an approved cutover/printing policy.',409);return $this->policy['services'][$type];}
    public function version():string{return $this->policy['version'];}
    public function publicView(string $type):array
    {$s=$this->service($type);return ['state'=>'configured','configured'=>true,'version'=>$this->version(),'sha256'=>$this->sha256,
        'required_resident_fields'=>$s['required_resident_fields'],'supporting_requirements'=>$s['supporting_requirements'],
        'proof_codes'=>$s['proof_codes'],'processing_required'=>$s['processing_required'],'pickup_required'=>$s['pickup_required'],
        'representatives_allowed'=>$s['representatives_allowed'],'automatic_approval_enabled'=>$s['automatic_approval_enabled']];}
}

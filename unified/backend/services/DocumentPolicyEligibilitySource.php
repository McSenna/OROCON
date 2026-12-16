<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentEligibilityService.php';

/** Bounded stored-fact rules supplied ONLY in the approved private service policy.
 * No defaults establish business eligibility, indigency or citizenship. */
final class DocumentPolicyEligibilitySource implements DocumentEligibilitySource
{
    public function __construct(private readonly DocumentComplianceService $compliance){}
    public static function validate(mixed $rules,array $requirements):void
    {
        if(!is_array($rules)||array_diff(array_keys($rules),['version','conditions','supporting_checks'])!==[]
            ||($rules['version']??null)!=='stored-facts.v1'||!is_array($rules['conditions']??null)
            ||!array_is_list($rules['conditions'])||count($rules['conditions'])<1||count($rules['conditions'])>32
            ||!is_array($rules['supporting_checks']??null))throw new DocumentWorkflowException('Approved automatic eligibility rules are invalid.',503);
        $keys=array_keys($rules['supporting_checks']);sort($keys);sort($requirements);
        if($keys!==$requirements)throw new DocumentWorkflowException('Every supporting requirement needs an approved verification rule.',503);
        foreach(array_merge($rules['conditions'],array_values($rules['supporting_checks'])) as $rule){
            if(!is_array($rule)||array_diff(array_keys($rule),['field','operator','value'])!==[]
                ||!is_string($rule['field']??null)||!in_array($rule['field'],array_merge(
                    array_map(fn($v)=>'resident.'.$v,DocumentServicePolicy::RESIDENT_FIELDS),
                    ['request.purpose','business.application_type','business.business_name','business.business_location','business.owner_manager','business.postal_address']),true)
                ||!in_array($rule['operator']??null,['present','equals','in'],true))throw new DocumentWorkflowException('Unsupported automatic eligibility predicate.',503);
            if($rule['operator']==='equals'&&(!is_string($rule['value']??null)||strlen($rule['value'])>500))throw new DocumentWorkflowException('Invalid eligibility comparison.',503);
            if($rule['operator']==='in'&&(!is_array($rule['value']??null)||!array_is_list($rule['value'])||count($rule['value'])<1||count($rule['value'])>32
                ||array_filter($rule['value'],fn($v)=>!is_string($v)||strlen($v)>500)!==[]))throw new DocumentWorkflowException('Invalid eligibility choices.',503);
        }
    }
    public function evaluate(array $boundContext):array
    {
        $r=$this->compliance->request((int)$boundContext['request_id']);$ctx=$this->compliance->context($r);
        if($ctx['sha256']!==$boundContext['request_context_sha256']||$this->compliance->policy->sha256!==$boundContext['policy_sha256'])throw new DocumentWorkflowException('Eligibility context changed.',409);
        $service=$this->compliance->policy->service($r['document_type']);$rules=$service['automatic_rules']??null;
        $outcome='manual_review';$reason='approved_service_rules_unavailable';
        if($rules!==null){
            self::validate($rules,array_column($service['supporting_requirements'],'id'));
            $outcome='eligible';$reason='approved_stored_fact_rules_satisfied';
            foreach(array_merge($rules['conditions'],array_values($rules['supporting_checks'])) as $rule){
                [$scope,$key]=explode('.',$rule['field'],2);$data=$ctx['data'];
                $value=match($scope){'resident'=>$data['resident_fields'][$key]??null,'business'=>$data['business'][$key]??null,default=>$data[$key]??null};
                if(!is_scalar($value)||trim((string)$value)===''){$outcome='manual_review';$reason='required_stored_evidence_missing';break;}
                $ok=match($rule['operator']){'present'=>true,'equals'=>(string)$value===$rule['value'],'in'=>in_array((string)$value,$rule['value'],true)};
                if(!$ok){$outcome='ineligible';$reason='approved_service_rule_not_satisfied';break;}
            }
        }
        return ['context'=>$boundContext,'outcome'=>$outcome,'reason_code'=>$reason,
            'evidence_sha256'=>hash('sha256',json_encode([$boundContext,$rules,$outcome,$reason],JSON_THROW_ON_ERROR)),
            'expires_at'=>time()+30];
    }
}

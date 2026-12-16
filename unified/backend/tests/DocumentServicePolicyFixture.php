<?php
declare(strict_types=1);
require_once __DIR__.'/../services/DocumentServicePolicy.php';
/** No institutional policy is supplied by this clearly fictional test fixture. */
final class DocumentServicePolicyFixture
{
    public static function configuration(?int $now=null):array
    {
        $services=[];foreach(DocumentServicePolicy::TEMPLATES as $type=>$template)$services[$type]=[
            'required_resident_fields'=>['first_name','last_name'],
            'supporting_requirements'=>[['id'=>'fictional_original','label'=>'FICTIONAL TEST REQUIREMENT - NOT BARANGAY POLICY']],
            'proof_codes'=>['fictional_original_seen'],'processing_required'=>true,'pickup_required'=>true,
            'representatives_allowed'=>false,'automatic_approval_enabled'=>false,
            'printable_statuses'=>['approved','ready_for_pickup','released'],'template'=>$template,
            'template_sha256'=>hash('sha256','SYNTHETIC TEMPLATE '.$template),'signatory_approval_ref'=>'FICTIONAL-NOT-AN-OFFICIAL-SIGNATORY'];
        return ['approved'=>true,'synthetic_only'=>true,'version'=>'FICTIONAL-TEST-ONLY-v1','approval_ref'=>'SYNTHETIC-POLICY',
            'approval_sha256'=>hash('sha256','FICTIONAL-TEST-POLICY'),'expires_at'=>($now??time())+3600,'services'=>$services];
    }
}

<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentServicePolicy.php';
final class DocumentTemplateAdmission
{
    /** Verify the SAME bytes the renderer consumes, avoiding a path-hash/read gap. */
    public static function verify(DocumentServicePolicy $policy,string $template,string $bytes):void
    {
        $type=array_search($template,DocumentServicePolicy::TEMPLATES,true);
        if($type===false)throw new DocumentWorkflowException('An approved historical-template cutover is required.',409);
        if(!hash_equals($policy->service($type)['template_sha256'],hash('sha256',$bytes)))throw new DocumentWorkflowException('The template differs from its approved signatory/layout artifact.',503);
    }
    public static function forRuntime(string $template,string $bytes):void
    {if(defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true)
        self::verify(DocumentServicePolicy::fromConfiguration(UnifiedDevelopment::configuration()),$template,$bytes);}
}

<?php
declare(strict_types=1);

/** Pure pre-admission validator. Configuration references do NOT establish approval.
 * A trusted factory must independently verify every referenced artifact and supplied
 * resolver, DB boundary, encrypted evidence store and trial quota before enabling routes.
 */
final class RegistrationDevelopmentBindings
{
    public static function blockers(array $c):array
    {
        $errors=[];
        if(($c['environment']??null)!=='isolated-development')$errors[]='DEVELOPMENT_ENVIRONMENT_REQUIRED';
        if(($c['production_activation_enabled']??null)!==false)$errors[]='PRODUCTION_MUST_REMAIN_DISABLED';
        $base=$c['api_base']??null;
        $url=is_string($base)?parse_url($base):false;
        $host=is_array($url)?($url['host']??''):'';
        if(!is_array($url)||($url['scheme']??null)!=='https'||isset($url['user'],$url['pass'])
            ||isset($url['user'])||isset($url['pass'])||isset($url['query'])||isset($url['fragment'])
            ||!preg_match('~^/[^?#]*index\.php/$~D',$url['path']??'')
            ||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/D',$host)
            ||filter_var($host,FILTER_VALIDATE_IP)
            ||preg_match('/(?:^|\.)(?:oroconnect\.tech|localhost|local|internal|test|invalid|example)$/D',$host)
            ||preg_match('/(?:^|\.)example\.(?:com|org|net)$/D',$host))$errors[]='APPROVED_HTTPS_DEVELOPMENT_API_REQUIRED';
        foreach(['d02_profiles','d04_notices','d04_retention','institutional_trial','database_isolation',
            'evidence_encryption','provider_iam','dispatch_quota','document_authenticity','eligibility_fraud',
            'otp_transport'] as $key) {
            $r=$c['references'][$key]??null;
            if(!is_array($r)||!is_string($r['version']??null)||!preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$r['version'])
                ||!is_string($r['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['sha256']))$errors[]='MISSING_TRUSTED_REFERENCE_'.strtoupper($key);
        }
        if(($c['automatic_approval_mode']??null)!=='disabled') {
            if(($c['automatic_approval_mode']??null)!=='genuine-development')$errors[]='APPROVAL_MODE_REFUSED';
            $r=$c['references']['calibration']??null;
            if(!is_array($r)||!preg_match('/^[a-f0-9]{64}$/D',is_string($r['sha256']??null)?$r['sha256']:''))$errors[]='CALIBRATION_REQUIRED_BEFORE_AUTOMATIC_APPROVAL';
        }
        return $errors;
    }
}

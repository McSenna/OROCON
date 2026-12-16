<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeOcrParser.php';

/** Server-side DTO preparation only. Not a client identity-proof acceptance path,
 * not resident confirmation, OTP, submission or an Android integration.
 */
final class RegistrationIntakeAutofill
{
    public static function prepare(#[SensitiveParameter] array $result): array
    {
        $suggestions=[];$review=[];
        foreach(['first_name','middle_name','last_name','suffix','birthdate','address','id_number','gender'] as $field) {
            $f=$result['fields'][$field];
            if($f['quality']==='observed' && $f['value']!==null)$suggestions[$field]=$f['value'];
            else $review[]=$field;
        }
        $view=['schema_version'=>'registration-intake.autofill.v1','intake_id'=>$result['intake_id'],'revision'=>$result['revision'],
            'extraction_id'=>$result['extraction_id'],'evidence_id'=>$result['evidence_id'],
            'suggested_values'=>(object)$suggestions,'observations'=>$result['fields'],'review_fields'=>$review,
            'resident_confirmation_required'=>true,'authenticity_verified'=>false,
            'contact_password_and_required_completion'=>'resident_input_required','automatic_activation'=>false,
            'parser_version'=>$result['parser_version'],
            'result_sha256'=>hash('sha256',RegistrationIntakePersistenceData::json($result))];
        if(isset($result['evidence_sources']))$view['evidence_sources']=$result['evidence_sources'];return $view;
    }
}

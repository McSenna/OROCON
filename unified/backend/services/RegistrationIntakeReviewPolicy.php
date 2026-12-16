<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeRepository.php';

/** Pure A1-backed details/correction preparation. No submission, consent acceptance,
 * password, OTP, logging, account mutation or client-owned OCR proof here.
 */
final class RegistrationIntakeReviewPolicy
{
    public const OCR_FIELDS=['first_name','middle_name','last_name','suffix','birthdate','address','id_number','gender'];
    public const REASONS=['ocr_reading_error','information_changed','not_on_id','other'];
    public static function validate(#[SensitiveParameter] mixed $details,#[SensitiveParameter] mixed $corrections,
        #[SensitiveParameter] array $observations,string $type,?DateTimeImmutable $now=null): array
    {
        $valid=RegistrationIntakeFieldPolicy::validateDetails($details,$now,$type);
        $shape=RegistrationIntakeJson::validateShape((object)['corrections'=>$corrections],'submit');
        $errors=$valid['errors']+$shape['errors'];$clean=[];$issues=[];
        if($corrections instanceof stdClass && $shape['valid']) {
            foreach(RegistrationIntakeJson::CORRECTION_FIELDS as $field)if(property_exists($corrections,$field)) {
                $c=$corrections->$field;
                if(!in_array($c->reason??null,self::REASONS,true))$errors['corrections.'.$field]='Select a supported correction reason.';
                if(property_exists($c,'note')) {
                    try{RegistrationIntakePersistenceData::text($c->note,300);}catch(Throwable){$errors['corrections.'.$field]='Use a nonblank correction note of no more than 300 characters without controls.';}
                }
                $clean[$field]=['reason'=>$c->reason??null]+(property_exists($c,'note')?['note'=>$c->note]:[]);
            }
        }
        if($valid['valid'])foreach(self::OCR_FIELDS as $field) {
            $value=$valid['data']['details'][$field]??null;$original=$observations[$field]??null;
            if(!is_array($original))throw new LogicException('TRUSTED_OCR_OBSERVATIONS_REQUIRED');
            $quality=$original['quality'];$observed=$original['value'];
            $same=$quality==='observed' && self::compare($value)===self::compare($observed);
            if(!$same && ($value!==null || $quality==='observed')) {
                if(!isset($clean[$field]))$errors['corrections.'.$field]='Explain this identity-field correction or manual entry.';
                $issues[]=$field==='address'?'address_differs_from_id':($quality==='observed'?'ocr_mismatch':'manual_identity_entry');
            }
            if($quality!=='observed' && in_array($field,['first_name','last_name','birthdate','id_number'],true))$issues[]='unreadable_id';
        }
        ksort($errors,SORT_STRING);$issues=array_values(array_unique($issues));sort($issues);
        return ['valid'=>$errors===[],'errors'=>$errors,'details'=>$errors===[]?$valid['data']['details']:null,
            'corrections'=>$errors===[]?(object)$clean:null,'review_reason_codes'=>$issues];
    }
    public static function compare(#[SensitiveParameter] mixed $v): ?string
    {return $v===null?null:mb_strtolower(trim(preg_replace('/[\p{Z}\s]+/u',' ',$v)??''),'UTF-8');}
    public static function changes(#[SensitiveParameter] array $before,#[SensitiveParameter] array $after,#[SensitiveParameter] array $observations):array
    {
        $changes=[];
        foreach(RegistrationIntakeJson::DETAIL_FIELDS as $field)if(($before[$field]??null)!==($after[$field]??null)) {
            $changes[]=['field'=>$field,'previous'=>$before[$field]??null,'value'=>$after[$field]??null,
                'source_quality'=>$observations[$field]['quality']??'manual'];
        }
        return $changes;
    }
}

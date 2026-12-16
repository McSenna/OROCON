<?php
declare(strict_types=1);

/** Field-specific validation for structured registration names before SQL writes. */
final class RegistrationNameInput
{
    private const LIMITS = ['first_name'=>100, 'middle_name'=>100, 'last_name'=>100, 'suffix'=>20];

    /** @return array{0:array<string,?string>,1:array<string,string>} */
    public static function validate(array $input): array
    {
        $values=[];$errors=[];
        foreach(self::LIMITS as $field=>$limit) {
            $required=in_array($field,['first_name','last_name'],true);
            $requiredMessage=$field==='first_name'?'First name is required.':'Last name is required.';
            if(!array_key_exists($field,$input)) {
                if($required) $errors[$field]=$requiredMessage;
                continue;
            }
            $raw=$input[$field];
            if($raw===null || $raw==='') {
                if($required) $errors[$field]=$requiredMessage;
                else $values[$field]=null;
                continue;
            }
            if(!is_string($raw) || preg_match('//u',$raw)!==1) {$errors[$field]='Enter a valid text value.';continue;}
            // Inspect whitespace without trimming or normalizing the matching value.
            if($required && preg_match('/^[\p{Z}\s]*$/uD',$raw)===1) {$errors[$field]=$requiredMessage;continue;}
            $value=$raw;
            if(preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$value)) {
                $errors[$field]='Enter a valid text value.';continue;
            }
            $length=preg_match_all('/./us',$value);
            if($length===false || $length>$limit) {$errors[$field]='Enter no more than '.$limit.' characters.';continue;}
            $values[$field]=$value===''?null:$value;
        }
        return [$values,$errors];
    }
}

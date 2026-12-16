<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeOcrParser.php';

/** No issued layouts or genuine accuracy claims are supplied. Private approved
 * per-variant/per-side literal label/marker maps are required. Same normalization,
 * uncertainty and provenance contract as A1/C; never guesses missing identity.
 */
final class RegistrationApprovedDocumentParser
{
    public const VERSION='approved-profile-labels-v1';
    public function __construct(private readonly array $profiles){}
    public function profile(string $profile,string $type,string $side):array
    {
        $p=$this->profiles[$profile]??null;$s=$p['ocr_sides'][$side]??null;
        if(!is_array($p)||($p['id_type']??null)!==$type||($p['layout_approved']??null)!==true||($p['synthetic_only']??null)!==false
            ||!in_array($type,['national_id','postal_id','drivers_license'],true)||!in_array($side,$p['sides']??[],true)
            ||!is_array($s)||!is_array($s['markers']??null)||count($s['markers'])<1||count($s['markers'])>12
            ||!is_array($s['labels']??null)||count($s['labels'])<1||count($s['labels'])>40
            ||!in_array($s['date_format']??null,['Y-m-d','d/m/Y','m/d/Y','F j, Y','j F Y'],true))throw new RegistrationIntakePersistenceException('INTAKE_APPROVED_LAYOUT_REQUIRED',503);
        foreach($s['markers']as $v)if(!is_string($v)||strlen($v)<1||strlen($v)>120||preg_match('//u',$v)!==1)throw new RegistrationIntakePersistenceException('INTAKE_APPROVED_LAYOUT_REQUIRED',503);
        foreach($s['labels']as $label=>$field)if(!is_string($label)||strlen($label)<1||strlen($label)>120||!in_array($field,RegistrationIntakeOcrParser::FIELDS,true))throw new RegistrationIntakePersistenceException('INTAKE_APPROVED_LAYOUT_REQUIRED',503);
        if(array_key_exists('text_orientation',$s)){
            require_once __DIR__.'/DocumentTextOrientation.php';if(!is_array($s['text_orientation']))throw new RegistrationIntakePersistenceException('INTAKE_APPROVED_LAYOUT_REQUIRED',503);
            DocumentTextOrientation::policy($s['text_orientation']);
        }
        return $s;
    }
    public function parse(string $raw,string $profile,string $type,string $evidence,string $side):array
    {
        $s=$this->profile($profile,$type,$side);RegistrationIntakePersistenceData::hex($evidence,32);
        if(strlen($raw)>1048576||preg_match('//u',$raw)!==1)throw new RegistrationIntakePersistenceException('INTAKE_OCR_OUTPUT_INVALID',503);
        foreach($s['markers']as $marker)if(mb_stripos($raw,$marker,0,'UTF-8')===false)throw new RegistrationIntakePersistenceException('INTAKE_OCR_TYPE_MISMATCH',422);
        $labels=[];foreach($s['labels']as $label=>$field){$key=mb_strtolower($label,'UTF-8');if(isset($labels[$key])&&$labels[$key]!==$field)throw new RegistrationIntakePersistenceException('INTAKE_APPROVED_LAYOUT_REQUIRED',503);$labels[$key]=$field;}
        return RegistrationIntakeOcrParser::observed(preg_split('/\r\n|\r|\n|\f/',$raw),$labels,$type,$evidence,$side,null,false,$s['date_format']);
    }
}

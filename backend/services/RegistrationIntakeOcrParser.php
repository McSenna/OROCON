<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeRepository.php';

/** Strict labeled SYNTHETIC layout profiles; not an issuer-layout validator.
 * Keeps legacy OCRService parsing unchanged (its guessing rules are not suitable
 * for immutable provenance). No score, authenticity, fuzzy correction or contacts.
 */
final class RegistrationIntakeOcrParser
{
    public const VERSION='synthetic-labeled-v1';
    public const FIELDS=['full_name','first_name','middle_name','last_name','suffix','address','birthdate','id_number'];
    public const PROFILES=[
        'synthetic-national-front'=>'national_id',
        'synthetic-driver-front'=>'drivers_license',
        'synthetic-postal-provisional'=>'postal_id',
    ];
    public static function profile(string $profile,string $type,string $side): void
    {
        if((self::PROFILES[$profile]??null)!==$type || $side!=='front') throw new RegistrationIntakePersistenceException('INTAKE_OCR_PROFILE_UNSUPPORTED',422);
    }
    public static function parse(#[SensitiveParameter] string $raw,string $profile,string $type,string $evidence,string $side,?DateTimeImmutable $now=null): array
    {
        self::profile($profile,$type,$side);RegistrationIntakePersistenceData::hex($evidence,32);
        if(strlen($raw)>1048576 || preg_match('//u',$raw)!==1 || preg_match('/[\x00-\x08\x0b\x0e-\x1f\x7f]/',$raw)) self::unavailable();
        $lines=preg_split('/\r\n|\r|\n|\f/',$raw);
        if(count($lines)>512)self::unavailable();
        foreach($lines as $line)if(strlen($line)>4096)self::unavailable();
        $heads=['national_id'=>"/^(?:SYNTHETIC )?(?:NATIONAL ID|PHILIPPINE IDENTIFICATION)(?:[ -]|$)/iu",
            'postal_id'=>"/^(?:SYNTHETIC )?(?:POSTAL ID|PHILIPPINE POSTAL ID)(?:[ -]|$)/iu",
            'drivers_license'=>"/^(?:SYNTHETIC )?DRIVER[’']?S LICENSE(?:[ -]|$)/iu"];
        $seen=[];
        foreach(array_slice(array_values(array_filter(array_map('trim',$lines))),0,4) as $line)
            foreach($heads as $kind=>$pattern)if(preg_match($pattern,$line))$seen[$kind]=true;
        if(array_keys($seen)!==[$type])throw new RegistrationIntakePersistenceException('INTAKE_OCR_TYPE_MISMATCH',422);
        $labels=['full name'=>'full_name','first name'=>'first_name','given names'=>'first_name','middle name'=>'middle_name',
            'last name'=>'last_name','surname'=>'last_name','suffix'=>'suffix','address'=>'address','date of birth'=>'birthdate','dob'=>'birthdate'];
        $labels+=match($type){'national_id'=>['pcn'=>'id_number'],'postal_id'=>['prn'=>'id_number'],'drivers_license'=>['license number'=>'id_number']};
        $observations=[];$issues=[];
        foreach($lines as $index=>$line) {
            $parts=explode(':',trim($line),2);$label=trim($parts[0]);$key=mb_strtolower($label,'UTF-8');
            if(!isset($labels[$key]))continue;
            $value=count($parts)===2?trim($parts[1]):'';
            if($value==='' && count($parts)===1 && isset($lines[$index+1])) {
                $next=trim($lines[$index+1]);$nextKey=mb_strtolower(trim(explode(':',$next,2)[0]),'UTF-8');
                if(!isset($labels[$nextKey]) && !str_contains($next,':'))$value=$next;
            }
            if($value==='')continue;
            $observations[$labels[$key]][]=['raw'=>$value,'label'=>$label,'line'=>$index+1];
        }
        $fields=[];$now=$now??new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));
        foreach(self::FIELDS as $field) {
            $items=$observations[$field]??[];$source=['evidence_id'=>$evidence,'side'=>$side,'label'=>$items[0]['label']??null,'line'=>$items[0]['line']??null];
            $values=[];$invalid=false;
            foreach($items as $item) {
                $value=self::normalize($item['raw'],$field,$type,$now);
                if($value===null)$invalid=true;
                else {
                    // Compare case/spacing separately; retain the FIRST observed
                    // spelling and its matching source, never last-writer wins.
                    $comparison=mb_strtolower($value,'UTF-8');
                    if(!array_key_exists($comparison,$values))$values[$comparison]=$value;
                }
            }
            $quality=$items===[]?'missing':(($invalid || count($values)!==1)?'ambiguous':'observed');
            $value=$quality==='observed'?(string)reset($values):null;
            $fields[$field]=['value'=>$value,'quality'=>$quality,'source'=>$source];
            if($quality==='ambiguous')$issues[]=(count($items)>1?'conflicting_':'uncertain_').$field;
        }
        // No concatenation or surname splitting: full_name only when observed.
        foreach(['first_name','last_name','birthdate','id_number'] as $field)
            if($fields[$field]['quality']!=='observed')$issues[]='review_'.$field;
        if($type==='postal_id')$issues[]='postal_layout_provisional';
        $hits=count(array_filter($fields,fn($f)=>$f['quality']==='observed'));
        $issues=array_values(array_unique($issues));sort($issues);
        return ['outcome'=>$issues===[]?'content_recognized':'review_required','recognized_type'=>$type,'fields'=>$fields,'issues'=>$issues,
            'completeness_label'=>$hits>=6?'high':($hits>=3?'medium':'low'),'processing_ms'=>0];
    }
    private static function normalize(string $value,string $field,string $type,DateTimeImmutable $now): ?string
    {
        $value=trim(preg_replace('/[\p{Z}\t ]+/u',' ',$value)??'');
        if($value==='' || preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u',$value) || mb_strlen($value,'UTF-8')>($field==='address'?2000:($field==='suffix'?20:($field==='full_name'?120:100))))return null;
        if($field==='birthdate') {
            if(preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m))[$y,$mo,$d]=[(int)$m[1],(int)$m[2],(int)$m[3]];
            elseif(preg_match('/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})$/D',$value,$m)) {
                $a=(int)$m[1];$b=(int)$m[2];$y=(int)$m[3];
                if($a>12 && $b<=12){$d=$a;$mo=$b;}elseif($b>12 && $a<=12){$d=$b;$mo=$a;}else return null;
            } else return null; // No locale/date-layout guessing.
            if(!checkdate($mo,$d,$y) || sprintf('%04d-%02d-%02d',$y,$mo,$d)>$now->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d'))return null;
            return sprintf('%04d-%02d-%02d',$y,$mo,$d);
        }
        if($field==='id_number') {
            if($type==='national_id') {
                if(!preg_match('/^[0-9 -]+$/D',$value))return null;
                $digits=str_replace([' ','-'],'',$value);return strlen($digits)===16?$digits:null;
            }
            if(!preg_match('/^[A-Za-z0-9-]{6,24}$/D',$value) || preg_match_all('/[0-9]/',$value)<6)return null;
            return $value; // Preserve spelling/separators; no issuer/checksum claim.
        }
        return $value;
    }
    private static function unavailable(): never { throw new RegistrationIntakePersistenceException('INTAKE_OCR_OUTPUT_INVALID',503); }
}

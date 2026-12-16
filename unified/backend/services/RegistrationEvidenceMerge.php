<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeOcrParser.php';

/** Deterministic union of independently owned, processed approved sides.
 * Contradictory or uncertain readings require correction, never last-writer wins.
 * Caller has verified ownership, exact side set, encryption and parser versions.
 */
final class RegistrationEvidenceMerge
{
    public static function combine(array $rows,array $required):array
    {
        $ordered=[];foreach($required as $side){$matches=array_values(array_filter($rows,fn($r)=>$r['side']===$side));
            if(count($matches)!==1)throw new RegistrationIntakePersistenceException('INTAKE_REVIEW_OCR_REQUIRED',409);$ordered[]=$matches[0];}
        if(count($ordered)!==count($rows))throw new RegistrationIntakePersistenceException('INTAKE_SIDE_INVALID',409);
        $primary=$ordered[0];$sources=[];$observed=[];$issues=[];
        foreach($ordered as $row){$f=json_decode($row['observed_fields_json'],true,16,JSON_THROW_ON_ERROR);
            if(array_keys($f)!==RegistrationIntakeOcrParser::FIELDS)throw new RegistrationIntakePersistenceException('INTAKE_REVIEW_OCR_REQUIRED',409);
            $sources[]=['evidence_id'=>$row['public_id'],'side'=>$row['side'],'extraction_id'=>$row['extraction_id']];$observed[]=$f;
            $issues=array_merge($issues,json_decode($row['issues_json'],true,16,JSON_THROW_ON_ERROR));
        }
        $fields=[];
        foreach(RegistrationIntakeOcrParser::FIELDS as $name){$values=[];$uncertain=false;$first=$observed[0][$name];
            foreach($observed as $set){$f=$set[$name];
                if($f['quality']==='ambiguous')$uncertain=true;
                if($f['quality']==='observed'){$key=mb_strtolower(trim($f['value']),'UTF-8');if(!isset($values[$key]))$values[$key]=$f;}
            }
            if($uncertain||count($values)>1){$first['value']=null;$first['quality']='ambiguous';$fields[$name]=$first;$issues[]='conflicting_'.$name;}
            elseif(count($values)===1)$fields[$name]=reset($values);
            else $fields[$name]=$first;
        }
        $primary['merged_fields']=$fields;$primary['evidence_sources']=$sources;
        $primary['merged_issues']=array_values(array_unique($issues));sort($primary['merged_issues']);
        return $primary;
    }
}

<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentServicePolicy.php';
require_once __DIR__.'/DocumentPrintPolicy.php';

/** Existing residents columns only. No request may update verified identity. */
final class DocumentResidentProfile
{
    public static function select(array $resident,string $type,array $required=[]):array
    {
        $fields=array_unique(array_merge($required,['first_name','middle_name','last_name','suffix'],
            $type==='Barangay Business Clearance'?['address','house_no','purok']:['birthdate','house_no','purok','address']));
        $out=[];foreach($fields as $key){
            if(!in_array($key,DocumentServicePolicy::RESIDENT_FIELDS,true))throw new DocumentWorkflowException('Unsupported resident-field mapping.',503);
            $value=$resident[$key]??null;$out[$key]=is_scalar($value)&&trim((string)$value)!==''?trim((string)$value):null;
        }
        $out['full_name']=implode(' ',array_values(array_filter(array_map(fn($key)=>$out[$key]??null,['first_name','middle_name','last_name','suffix']),fn($v)=>$v!==null)));
        $out['complete_address']=implode(', ',array_values(array_unique(array_filter(array_map(fn($key)=>$out[$key]??null,['house_no','purok','address']),fn($v)=>$v!==null))));
        return $out;
    }
    public static function owned(PDO $db,int $user,string $type,array $required=[]):array
    {
        $s=$db->prepare('SELECT role,verification_status FROM users WHERE id=?');$s->execute([$user]);$u=$s->fetch(PDO::FETCH_ASSOC);
        $s=$db->prepare('SELECT * FROM residents WHERE user_id=?');$s->execute([$user]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if(!$u||$u['role']!=='resident'||$u['verification_status']!=='verified'||count($rows)!==1
            ||$rows[0]['verification_status']!=='verified'||$rows[0]['masterlist_status']!=='active')
            throw new DocumentWorkflowException('An active verified resident profile is required.',403);
        return ['state'=>'available','fields'=>self::select($rows[0],$type,$required),
            'correction_instructions'=>'Ask authorized barangay staff to correct your resident record before submitting. This form cannot change verified identity.'];
    }
}

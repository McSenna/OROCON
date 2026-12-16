<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/Phase7dPlan.php';
final class Phase7fPlan
{
    public static function assertPrevious(array $r):void{
        $pins=['verification'=>'PASS','queries'=>'SELECT_only','run'=>'e6d09a8901f0ad7f86a7301fad36e4ce','owned_roots_absent'=>true,'deleted_row_count'=>11,
            'all_original_rows_unchanged'=>true,'all_original_file_hashes_unchanged'=>true,'original_file_count'=>376,'lease_archived_verified'=>true,'active_lease_absent'=>true,
            'after_row_manifest_sha256'=>'13535a6fe21b6f04a9a7ed16bc4db79135b48a9fb05bf90509439683087c2771',
            'upload_manifest_sha256'=>'61299216d14f68d077ad4710c574d5461e416eadf421841ff1d85ae129c36d27',
            'journal_sha256'=>'db84420bfc9262605267f4ffa0cfe5ad29ef13a472bfd434d036f288a05c1fff',
            'http_evidence_sha256'=>'ffaf2848cb5da66ec61a10041f0d2561cfa54081542325c5910a331b3ccfd473',
            'lease_archive_sha256'=>'99f42b0aa54855b1572a143a3969dd9267315fc836f63511cd6b7dc736705d9a'];
        foreach($pins as $key=>$value)if(!array_key_exists($key,$r)||$r[$key]!==$value)Phase7dPlan::refuse();
    }
    public static function scenarios(string $run):array{
        $p=Phase7dPlan::scenarios($run)['a'];$p['email']='p7f-'.$run.'-a@example.invalid';
        $p['names']['middle_name']=$p['candidate']['middle_name']='PhaseSevenF';return ['a'=>$p];
    }
    public static function sentinels(string $run):array{
        self::scenarios($run);return ['address'=>'FPrivateAddress-'.$run,'house_no'=>'FPrivateHouse-'.$run,'birthdate'=>'1970-01-02'];
    }
    public static function assertSentinelColumns(array $columns):void{
        if(count($columns)!==3||($columns['birthdate']['DATA_TYPE']??null)!=='date')Phase7dPlan::refuse();
        foreach(self::sentinels(str_repeat('f',32)) as $field=>$value){if($field==='birthdate')continue;
            if(!in_array($columns[$field]['DATA_TYPE']??null,['varchar','text','mediumtext','longtext'],true)
                ||(int)($columns[$field]['CHARACTER_MAXIMUM_LENGTH']??0)<strlen($value))Phase7dPlan::refuse();}
    }
    public static function inventory(array $baseline,array $rows,array $ctx):array{
        $inv=Phase7dPlan::inventory($baseline,$rows,$ctx,['a']);
        if($ctx['users']!==[]){
            $counts=['users'=>1,'residents'=>1,'registration_email_otps'=>1,'face_verification_logs'=>1,'registration_submissions'=>1,
                'admin_action_audit_logs'=>1,'verification_review_logs'=>1,'verification_timelines'=>2,'user_notifications'=>2,'notification_logs'=>4];
            foreach($counts as $table=>$n)if(count($inv['owned'][$table]??[])!==$n)Phase7dPlan::refuse();
            foreach($inv['owned'] as $table=>$ids)if(!isset($counts[$table])&&$ids!==[])Phase7dPlan::refuse();
            $events=[];foreach($inv['owned']['verification_timelines'] as $id)$events[]=$rows['verification_timelines'][$id]['event_type'];sort($events);
            $titles=[];foreach($inv['owned']['user_notifications'] as $id)$titles[]=$rows['user_notifications'][$id]['title'];sort($titles);
            if($events!==['masterlist_auto_approved','verification_submitted']||$titles!==['Identity verification approved','Registration approved'])Phase7dPlan::refuse();
        }
        return $inv;
    }
}

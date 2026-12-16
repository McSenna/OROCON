<?php
declare(strict_types=1);
if (!in_array(PHP_SAPI,['cli','cli-server'],true)) { http_response_code(403);exit; }

/** Pure evidence policy plus actual-schema backlink validation; never deletes. */
final class Phase7bCleanupGuard
{
    public static function referencesOwned(array $references,array $owned): bool
    {
        foreach ($references as $reference) if (!in_array((int)$reference['id'],$owned[$reference['table']]??[],true)) return false;
        return true;
    }
    public static function rowAllowed(string $table,array $row,array $context): bool
    {
        $uid=(int)($row['user_id']??0);
        $ownedUser=in_array($uid,$context['users'],true);
        $ownedLog=in_array((int)($row['verification_log_id']??0),$context['logs'],true);
        return match ($table) {
            'face_verification_logs'=>$ownedUser && ($row['reviewed_by']??null)===null
                && in_array($row['verification_status']??'', ['pending','auto_approved'],true)
                && (($row['matched_resident_id']??null)===null || in_array((int)$row['matched_resident_id'],$context['residents'],true)),
            'registration_submissions'=>$ownedUser && $ownedLog && ($row['email']??null)===($context['emails'][$uid]??null),
            'verification_timelines'=>$ownedUser && $ownedLog && in_array($row['event_type']??'',['verification_submitted','masterlist_auto_approved'],true),
            'verification_review_logs'=>$ownedLog && ($row['admin_id']??null)===null && ($row['action']??null)==='auto_approved'
                && ($row['previous_status']??null)==='pending' && ($row['new_status']??null)==='auto_approved',
            'resident_field_history'=>$ownedUser && $ownedLog && in_array((int)($row['resident_id']??0),$context['residents'],true)
                && ($row['admin_id']??null)===null && ($row['source']??null)==='registration_snapshot'
                && ($row['approval_method']??null)==='automatic' && (int)($row['applied']??1)===0 && in_array($row['status']??'',['pending','conflict'],true),
            'admin_action_audit_logs'=>in_array((int)($row['actor_user_id']??0),$context['users'],true)
                && (int)$row['actor_user_id']===(int)($row['target_user_id']??0)
                && in_array($row['action_type']??'',['resident_masterlist_auto_approved','resident_registration_manual_review_required'],true)
                && (json_decode((string)($row['metadata_json']??''),true)['identity_assurance']??null)==='name_match_only',
            'user_notifications'=>$ownedUser && in_array($row['title']??'',['Registration approved','Registration submitted','Identity verification approved'],true),
            'notification_logs'=>$ownedUser && ($row['retry_of_id']??null)===null && (int)($row['retry_count']??-1)===0
                && ((($row['type']??null)==='email' && ($row['recipient']??null)===($context['emails'][$uid]??null) && in_array($row['template_type']??'',['welcome_email','verification_approved'],true))
                    || (($row['type']??null)==='sms' && in_array($row['recipient']??'',['09000000000','+639000000000','639000000000'],true) && in_array($row['template_type']??'',['sms_registration','verification_approved'],true))),
            default=>false,
        };
    }
    public static function assertBacklinks(PDO $pdo,array $owned): void
    {
        foreach ($owned as $parent=>$ids) {
            if ($ids===[]) continue;
            $q=$pdo->prepare('SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=:parent');
            $q->execute(['parent'=>$parent]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $key) {
                $table=$key['TABLE_NAME'];$column=$key['COLUMN_NAME'];
                if ($key['REFERENCED_COLUMN_NAME']!=='id' || !preg_match('/^[a-zA-Z0-9_]+$/D',$table) || !preg_match('/^[a-zA-Z0-9_]+$/D',$column)) throw new RuntimeException('Unsupported incoming reference.');
                $sql='SELECT id FROM `'.$table.'` WHERE `'.$column.'` IN ('.implode(',',array_fill(0,count($ids),'?')).') FOR UPDATE';
                $child=$pdo->prepare($sql);$child->execute($ids);
                $references=array_map(static fn($id)=>['table'=>$table,'id'=>(int)$id],$child->fetchAll(PDO::FETCH_COLUMN));
                if (!self::referencesOwned($references,$owned)) throw new RuntimeException('Unknown incoming reference; no cleanup.');
            }
        }
    }
}

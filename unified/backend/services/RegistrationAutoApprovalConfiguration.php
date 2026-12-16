<?php
declare(strict_types=1);

/** Explicit isolated approval profiles; inspect an existing PDO only. Never connect or deliver. */
final class RegistrationAutoApprovalConfiguration
{
    public const SCHEMA=[
        'users'=>['id','name','email','password','phone_number','role','verification_status','verification_updated_at','verification_notes','updated_at','auth_version'],
        'residents'=>['id','user_id','first_name','middle_name','last_name','suffix','birthdate','place_of_birth','gender','house_no','address','purok','contact_number','record_source','masterlist_status','verification_status'],
        'registration_email_otps'=>['id','email','otp_hash','expires_at','verified_at','consumed_at','attempts','created_at'],
        'face_verification_logs'=>['id','user_id','verification_status','matched_resident_id','masterlist_match_status','masterlist_match_reason','reviewed_by','reviewed_at','review_notes','failure_reason','selfie_path','government_id_type','government_id_path','ocr_data_json','liveness_passed','face_detected','match_confidence','verification_notes','risk_level','created_at'],
        'registration_submissions'=>['id','user_id','verification_log_id','submitted_name','first_name','middle_name','last_name','suffix','email','phone_number','birthdate','place_of_birth','gender','house_no','address','purok','submitted_id_number','created_at'],
        'admin_action_audit_logs'=>['id','actor_user_id','target_user_id','action_type','metadata_json'],
        'verification_review_logs'=>['id','verification_log_id','admin_id','action','previous_status','new_status','notes'],
        'verification_timelines'=>['id','user_id','verification_log_id','event_type','event_title','event_description'],
        'resident_field_history'=>['id','resident_id','user_id','verification_log_id','field_name','previous_value','proposed_value','source','approval_method','admin_id','applied','status'],
        'rate_limit_events'=>['id','scope','subject_key','created_at'],
    ];
    public static function status(?PDO $pdo=null,?array $server=null): array {
        $mode=getenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL');
        $staging=$mode==='staging';
        $result=['requested_mode'=>in_array($mode,['local','staging','disabled'],true)?$mode:($mode===false?'disabled':'invalid'),'enabled'=>false,'scope'=>$staging?'isolated_staging_only':'local_functional_only','reason'=>'not_requested'];
        if($mode!=='local' && !$staging)return $result;
        if($staging){
            $result['reason']='validated_staging_process_required';
            if(getenv('OROCONNECT_ENV')!=='staging' || getenv('OROCONNECT_STAGING_PROFILE')!=='staging-v1'
                || !defined('OROCONNECT_STAGING_ACTIVE') || OROCONNECT_STAGING_ACTIVE!==true
                || !class_exists('StagingBootstrap',false) || !class_exists('StagingPdoProvider',false) || !$pdo)return $result;
            try {
                if(StagingPdoProvider::getDatabase()!==$pdo)return $result;
                // Requires the actual completed bootstrap, not merely a flag.
                StagingBootstrap::notificationConfig();
            }catch(Throwable){return $result;}
        }else{
        $result['reason']='development_process_required';
        if(!in_array(getenv('OROCONNECT_ENV'),['development','dev'],true))return $result;
        $server??=$_SERVER;$peer=$server['REMOTE_ADDR']??null;
        $result['reason']='direct_loopback_required';
        if(($peer!==null&&!in_array($peer,['127.0.0.1','::1'],true)) || ($peer===null&&PHP_SAPI!=='cli')
            || isset($server['HTTP_FORWARDED'])
            || isset($server['HTTP_X_FORWARDED_FOR']) || isset($server['HTTP_X_FORWARDED_PROTO'])
            || trim((string)getenv('OROCONNECT_TRUSTED_PROXIES'))!=='')return $result;
        $result['reason']='isolated_configuration_required';
        foreach(['HOST'=>'127.0.0.1','PORT'=>'3307','NAME'=>'oroconnect_func_test','USER'=>'oroconnect_func'] as $key=>$value)
            if(getenv('OROCONNECT_TEST_DB_'.$key)!==$value)return $result;
        $upload=strtolower(rtrim(str_replace('\\','/',(string)getenv('OROCONNECT_TEST_UPLOAD_ROOT')),'/'));
        $expected=strtolower(str_replace('\\','/',dirname(__DIR__).'/uploads_func_test'));
        if($upload!==$expected || getenv('OROCONNECT_TEST_SESSION_NAME')!=='oroconnect_func_session' || !$pdo)return $result;
        }
        try{
            $result['reason']='isolated_identity_required';
            $r=$pdo->query('SELECT DATABASE() AS database_name,@@port AS port,@@datadir AS data_directory,CURRENT_USER() AS account')->fetch(PDO::FETCH_ASSOC);
            $database=$staging?'oroconnect_acceptance_local':'oroconnect_func_test';
            $port=$staging?3317:3307;
            $directory=$staging?'c:/xampp/oroconnect-staging/mariadb/data':'c:/users/user/documents/oroconnect_recovery_isolated_3307/data';
            $account=$staging?'oroconnect_acceptance_app':'oroconnect_func';
            if(!$r || $r['database_name']!==$database || (int)$r['port']!==$port
                || strtolower(rtrim(str_replace('\\','/',$r['data_directory']),'/'))!==$directory
                || explode('@',(string)$r['account'],2)[0]!==$account)return $result;
            $result['reason']='schema_prerequisites_required';
            $tables=$pdo->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchAll(PDO::FETCH_ASSOC);
            $engines=array_column($tables,'ENGINE','TABLE_NAME');foreach(self::SCHEMA as $t=>$_)if(($engines[$t]??null)!=='InnoDB')return $result;
            $columns=$pdo->query('SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_ASSOC);
            $seen=[];$definitions=[];foreach($columns as $c){$seen[$c['TABLE_NAME']][]=$c['COLUMN_NAME'];$definitions[$c['TABLE_NAME']][$c['COLUMN_NAME']]=$c;}
            foreach(self::SCHEMA as $t=>$required)if(array_diff($required,$seen[$t]??[])!==[])return array_replace($result,['reason'=>'schema_columns_required','missing_columns'=>[$t=>array_values(array_diff($required,$seen[$t]??[]))]]);
            // Critical migration contracts: rejecting only absent names would
            // admit the old enum, then fail the registration transaction.
            foreach(['face_verification_logs'=>['pending','auto_approved'],'users'=>['pending','verified'],'residents'=>['pending']] as $t=>$values){
                $type=$definitions[$t]['verification_status']['COLUMN_TYPE'];
                if(!str_starts_with($type,'enum('))return array_replace($result,['reason'=>'status_type_required','schema_table'=>$t]);
                foreach($values as $value)if(!str_contains($type,"'".$value."'"))return array_replace($result,['reason'=>'status_value_required','schema_table'=>$t]);
            }
            foreach(['verification_review_logs'=>['admin_id'],'resident_field_history'=>['admin_id'],'face_verification_logs'=>['reviewed_by','failure_reason'],'residents'=>['user_id']] as $t=>$nullable)
                foreach($nullable as $c)if($definitions[$t][$c]['IS_NULLABLE']!=='YES')return array_replace($result,['reason'=>'nullable_contract_required','schema_table'=>$t,'schema_column'=>$c]);
            $indexes=$pdo->query("SELECT INDEX_NAME,COLUMN_NAME,SEQ_IN_INDEX FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND NON_UNIQUE=0 ORDER BY INDEX_NAME,SEQ_IN_INDEX")->fetchAll(PDO::FETCH_ASSOC);
            $unique=[];foreach($indexes as $i)$unique[$i['INDEX_NAME']][]=$i['COLUMN_NAME'];
            if(!in_array(['email'],$unique,true))return $result;
            if(!self::hasUniqueMasterlistLink($pdo))return array_replace($result,['reason'=>'unique_masterlist_link_required']);
            // Runtime visibility is limited. This is an additional refusal,
            // not proof of global metadata absence; CLI readiness independently
            // verifies that with an identity-checked metadata connection.
            $unsafe=$pdo->query("SELECT (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE()) + (SELECT COUNT(*) FROM information_schema.key_column_usage WHERE (table_schema=DATABASE() AND referenced_table_schema IS NOT NULL AND referenced_table_schema<>DATABASE()) OR (referenced_table_schema=DATABASE() AND table_schema<>DATABASE()))")->fetchColumn();
            if($unsafe===false || (int)$unsafe!==0)return $result;
            return array_replace($result,['enabled'=>true,'reason'=>'ready']);
        }catch(Throwable $e){return array_replace($result,['reason'=>'prerequisite_check_unavailable']);}
    }

    /** Every enablement path, including the old isolated flag, needs this. */
    public static function hasUniqueMasterlistLink(PDO $pdo): bool
    {
        try {
            $indexes=$pdo->query("SELECT INDEX_NAME,COLUMN_NAME,SEQ_IN_INDEX FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='residents' AND NON_UNIQUE=0 ORDER BY INDEX_NAME,SEQ_IN_INDEX")->fetchAll(PDO::FETCH_ASSOC);
            $unique=[];foreach($indexes as $i)$unique[$i['INDEX_NAME']][]=$i['COLUMN_NAME'];
            return in_array(['user_id'],$unique,true);
        }catch(Throwable){return false;}
    }
}

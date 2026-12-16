<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once dirname(__DIR__).'/browser/RegistrationCleanupGuard.php';

/** Pure policies: importing this file never connects, writes or sends HTTP. */
final class Phase7dPlan
{
    public const TABLES=['users','residents','face_verification_logs','registration_submissions','admin_action_audit_logs',
        'verification_timelines','verification_review_logs','resident_field_history','notification_logs','user_notifications','registration_email_otps','rate_limit_events'];
    public const DELETE_ORDER=['verification_review_logs','resident_field_history','verification_timelines','registration_submissions',
        'user_notifications','notification_logs','admin_action_audit_logs','face_verification_logs','residents','users','registration_email_otps'];
    public static function refuse():never{throw new RuntimeException('Phase7D ownership unconfirmed; preserve evidence and stop');}
    public static function budgetAllows(int $used,bool $beforeRegistration):bool{return $used>=0&&(!$beforeRegistration||$used<=6);}
    public static function fileMap(string $root):array{
        require_once __DIR__.'/../../tests/support/Phase7cReconciliation.php';
        $root=Phase7cReconciliation::canonicalDirectory($root,$root);$out=[];
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $file){
            $path=$file->getPathname();$stat=lstat($path);$real=realpath($path);if(!$stat||!$real)self::refuse();
            Phase7cReconciliation::assertPhysicalIdentity($path,$real,is_link($path),(int)$stat['mode']);
            if(!$file->isFile())continue;$hash=hash_file('sha256',$path);if(!$hash)self::refuse();
            $out[hash('sha256',substr($path,strlen($root)))]=$hash;
        }ksort($out);return $out;
    }
    /** Validate one owned image using the public physical-identity boundary, never a private Phase7C method. */
    public static function imagePath(string $uploads,string $ref,string $expectedHash):string{
        require_once __DIR__.'/../../tests/support/Phase7cReconciliation.php';
        $root=Phase7cReconciliation::canonicalDirectory($uploads,$uploads);
        if(!preg_match('#^uploads/(face_verify|id_verify)/[a-f0-9]{64}\\.png$#D',$ref))self::refuse();
        $path=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,substr($ref,8));
        Phase7cReconciliation::canonicalDirectory(dirname($path),dirname($path));
        $stat=lstat($path);$real=realpath($path);if(!$stat||!$real||!is_file($path))self::refuse();
        Phase7cReconciliation::assertPhysicalIdentity($path,$real,is_link($path),(int)$stat['mode']);
        if(!hash_equals($expectedHash,hash_file('sha256',$path)))self::refuse();return $path;
    }
    public static function rowHash(array $row):string{ksort($row);return hash('sha256',serialize($row));}
    /** Only explicitly expected columns of already receipted rows may change between steps. */
    public static function assertTransition(array $before,array $rows,array $restore,bool $allowAdditions):void{
        $after=self::hashes($rows);if(array_keys($before)!==array_keys($after))self::refuse();
        foreach($before as $table=>$items){
            foreach($items as $id=>$hash){
                if(!isset($rows[$table][$id]))self::refuse();$r=$rows[$table][$id];
                foreach($restore[$table][$id]??[] as $column=>$old)$r[$column]=$old;
                if(self::rowHash($r)!==$hash)self::refuse();
            }
            if(!$allowAdditions&&array_diff_key($after[$table],$items)!==[])self::refuse();
        }
    }
    public static function hashes(array $tables):array{
        $out=[];foreach($tables as $t=>$rows){$out[$t]=[];foreach($rows as $id=>$r)$out[$t][$id]=self::rowHash($r);ksort($out[$t],SORT_NUMERIC);}ksort($out);return $out;
    }
    public static function scenarios(string $run):array{
        if(!preg_match('/^[a-f0-9]{32}$/D',$run))self::refuse();$out=[];
        foreach(['a','b'] as $s){$names=['first_name'=>'Synthetic','middle_name'=>'PhaseSevenD','last_name'=>'P7d'.$run.strtoupper($s),'suffix'=>'III'];
            $out[$s]=['email'=>'p7d-'.$run.'-'.$s.'@example.invalid','names'=>$names,'candidate'=>$names];}
        $out['b']['names']['last_name']=substr($out['b']['names']['last_name'],0,-1).'X';return $out;
    }
    public static function requestAllowed(string $method,string $route,array $input,array $plan,array $fixtureUsers=[]):bool{
        if($method==='GET')return $input===[]&&(in_array($route,['csrf-token','me','registration/status','admin/auto-approvals'],true)
            ||(preg_match('#^documents/my-requests/([1-9][0-9]*)$#D',$route,$m)&&in_array((int)$m[1],$fixtureUsers,true)));
        if($method!=='POST')return false;if($route==='logout')return $input===[];
        $keys=match($route){'login'=>['email','password'],'register/email-otp/request'=>['email'],
            'register/email-otp/verify'=>['email','otp','registration_challenge_id','registration_attempt_id'],
            'register'=>['first_name','middle_name','last_name','suffix','email','phone_number','password','id_type','ocr_data','registration_challenge_id','registration_attempt_id'],default=>[]};
        if(!$keys||array_diff(array_keys($input),$keys)||!in_array($input['email']??null,array_column($plan,'email'),true))return false;
        foreach($input as $v)if(!is_string($v))return false;return true;
    }
    public static function inventory(array $baseline,array $rows,array $ctx,array $scenarioKeys=['a','b']):array{
        if(!in_array($scenarioKeys,[['a','b'],['b'],['a']],true)||array_keys($ctx['plan'])!==$scenarioKeys)self::refuse();
        if(($ctx['pending']??true)||($ctx['uncertain']??true))self::refuse();
        $current=self::hashes($rows);if(array_keys($baseline)!==array_keys($current))self::refuse();
        $extra=[];foreach($baseline as $t=>$items){foreach($items as $id=>$h)if(($current[$t][$id]??null)!==$h)self::refuse();$extra[$t]=array_diff_key($rows[$t],$items);}
        $plan=$ctx['plan'];$users=$ctx['users'];$seeds=$ctx['seeds'];$challenges=$ctx['challenges'];
        foreach([$users,$seeds,$challenges] as $ids){if(array_diff(array_keys($ids),$scenarioKeys)||count(array_unique($ids))!==count($ids))self::refuse();foreach($ids as $id)if(!is_int($id)||$id<1)self::refuse();}
        if(array_keys($seeds)!==$scenarioKeys||count(array_unique($seeds))!==count($scenarioKeys))self::refuse();
        foreach($seeds as $s=>$id){$r=$extra['residents'][$id]??null;if(!$r)self::refuse();
            $expected=$s==='a'?($users['a']??null):null;if(($r['user_id']===null?null:(int)$r['user_id'])!==$expected)self::refuse();
            $r['user_id']=null;if(self::rowHash($r)!==($ctx['seed_hashes'][$s]??null))self::refuse();}
        $actual=array_map('intval',array_keys($extra['users']));$expected=array_values($users);sort($actual);sort($expected);if($actual!==$expected)self::refuse();
        $actual=array_map('intval',array_keys($extra['registration_email_otps']));$expected=array_values($challenges);sort($actual);sort($expected);if($actual!==$expected)self::refuse();
        foreach($challenges as $s=>$id){$r=$extra['registration_email_otps'][$id];if($r['email']!==$plan[$s]['email']||(int)$r['attempts']!==0)self::refuse();
            if(isset($users[$s])&&($r['verified_at']===null||$r['consumed_at']===null))self::refuse();}
        $logs=[];$residentIds=array_values($seeds);$emails=[];
        foreach($users as $s=>$uid){$u=$extra['users'][$uid];if($u['email']!==$plan[$s]['email']||$u['role']!=='resident'||$u['verification_status']!==($s==='a'?'verified':'pending')||!isset($challenges[$s]))self::refuse();
            $emails[$uid]=$u['email'];$bound=static fn($items)=>array_filter($items,static fn($r)=>(int)($r['user_id']??0)===$uid);
            $l=array_values($bound($extra['face_verification_logs']));$profiles=array_values($bound($extra['residents']));
            if(count($l)!==1||count($profiles)!==1)self::refuse();$log=$l[0];$lid=(int)$log['id'];$logs[]=$lid;
            if($log['verification_status']!==($s==='a'?'auto_approved':'pending')||($log['matched_resident_id']===null?null:(int)$log['matched_resident_id'])!==($s==='a'?$seeds['a']:null))self::refuse();
            $profile=$profiles[0];if($profile['verification_status']!=='pending'||$profile['record_source']!==($s==='a'?'admin_entry':'online_registration'))self::refuse();
            foreach($plan[$s]['names'] as $k=>$v)if(($profile[$k]??'')!==$v)self::refuse();$residentIds[]=(int)$profile['id'];
            $subs=array_values($bound($extra['registration_submissions']));if(count($subs)!==1||(int)$subs[0]['verification_log_id']!==$lid)self::refuse();
            $audits=array_values(array_filter($extra['admin_action_audit_logs'],static fn($r)=>(int)($r['target_user_id']??0)===$uid));
            if(count($audits)!==1)self::refuse();$a=$audits[0];$m=json_decode((string)$a['metadata_json'],true);
            if((int)$a['actor_user_id']!==$uid||$a['action_type']!==($s==='a'?'resident_masterlist_auto_approved':'resident_registration_manual_review_required')
                ||($m['decision']??'')!==($s==='a'?'approved':'pending_manual_review')||($m['method']??'')!==($s==='a'?'automatic_four_field_masterlist':'manual_administrator_review'))self::refuse();
            $timeline=$bound($extra['verification_timelines']);if(count($timeline)!==($s==='a'?2:1))self::refuse();
            $review=array_filter($extra['verification_review_logs'],static fn($r)=>(int)($r['verification_log_id']??0)===$lid);if(count($review)!==($s==='a'?1:0))self::refuse();
        }
        $expectedResidents=count($seeds)+(isset($users['b'])?1:0);if(count($extra['residents'])!==$expectedResidents||$extra['resident_field_history']!==[])self::refuse();
        $context=['users'=>array_values($users),'residents'=>array_values(array_unique($residentIds)),'logs'=>$logs,'emails'=>$emails];
        $owned=[];$retained=[];$seen=[];
        foreach($extra as $t=>$items)foreach($items as $id=>$r){
            if(in_array($t,['users','residents','registration_email_otps'],true)){$owned[$t][]=(int)$id;continue;}
            if($t==='rate_limit_events'){
                if(($ctx['rate_receipts'][$id]??null)!==self::rowHash($r))self::refuse();
                if(!(($r['scope']==='registration_submit'&&$r['subject_key']==='ip:'.hash('sha256','127.0.0.1'))||($r['scope']==='registration_email'&&in_array($r['subject_key'],array_column($plan,'email'),true))))self::refuse();
                $retained[$t][$id]=self::rowHash($r);continue;
            }
            if($t==='notification_logs'&&($r['user_id']??null)===null){
                if(($ctx['delivery_receipts'][$id]??null)!==self::rowHash($r)||$r['type']!=='email'||$r['template_type']!=='registration_email_otp'||!in_array($r['recipient'],array_column($plan,'email'),true)||($r['retry_of_id']??null)!==null||(int)$r['retry_count']!==0)self::refuse();
                $retained[$t][$id]=self::rowHash($r);continue;
            }
            if(!Phase7bCleanupGuard::rowAllowed($t,$r,$context))self::refuse();
            $kind=match($t){'verification_timelines'=>$r['event_type'],'notification_logs'=>$r['type'].':'.$r['template_type'],'user_notifications'=>$r['title'],default=>'single'};
            $owner=$r['user_id']??$r['verification_log_id']??$r['target_user_id']??0;
            $key=$t.':'.$owner.':'.$kind;if(isset($seen[$key]))self::refuse();$seen[$key]=true;$owned[$t][]=(int)$id;
        }
        foreach($ctx['rate_receipts']??[] as $id=>$h)if(($retained['rate_limit_events'][$id]??null)!==$h)self::refuse();
        foreach($ctx['delivery_receipts']??[] as $id=>$h)if(($retained['notification_logs'][$id]??null)!==$h)self::refuse();
        return ['owned'=>$owned,'retained'=>$retained,'current_hashes'=>$current];
    }
}

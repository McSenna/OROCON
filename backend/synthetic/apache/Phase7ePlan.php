<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/Phase7dPlan.php';
/** Narrow pending-only policy. No connection or I/O on import. */
final class Phase7ePlan
{
    public static function scenarios(string $run):array{
        $p=Phase7dPlan::scenarios($run)['b'];
        $p['email']='p7e-'.$run.'-b@example.invalid';
        $p['names']['middle_name']=$p['candidate']['middle_name']='PhaseSevenE';
        return ['b'=>$p];
    }
    public static function inventory(array $baseline,array $rows,array $ctx):array{
        self::assertLoginHistoryAbsent($rows,$ctx['plan']['b']['email']);
        $inv=Phase7dPlan::inventory($baseline,$rows,$ctx,['b']);
        if($ctx['users']!==[]){
            $counts=['users'=>1,'residents'=>2,'registration_email_otps'=>1,'face_verification_logs'=>1,
                'registration_submissions'=>1,'admin_action_audit_logs'=>1,'verification_timelines'=>1,
                'user_notifications'=>1,'notification_logs'=>2];
            foreach($counts as $t=>$n)if(count($inv['owned'][$t]??[])!==$n)Phase7dPlan::refuse();
            foreach($inv['owned'] as $t=>$ids)if(!isset($counts[$t])&&$ids!==[])Phase7dPlan::refuse();
            $timeline=$rows['verification_timelines'][$inv['owned']['verification_timelines'][0]];
            $notice=$rows['user_notifications'][$inv['owned']['user_notifications'][0]];
            if($timeline['event_type']!=='verification_submitted'||$notice['title']!=='Registration submitted')Phase7dPlan::refuse();
        }
        return $inv;
    }
    public static function assertLoginHistoryAbsent(array $rows,string $email):void{
        foreach($rows['rate_limit_events']??[] as $r)
            if(($r['scope']??null)==='auth_login'&&($r['subject_key']??null)===$email)Phase7dPlan::refuse();
    }
}

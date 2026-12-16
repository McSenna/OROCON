<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/Phase7dRecoveryPlan.php';
require_once __DIR__.'/FixtureDatabaseState.php';
require_once __DIR__.'/../../synthetic/apache/Phase7fPlan.php';
/** SELECT-only observer/pure completion policy. Import opens no connection. */
final class Phase7fCompletion
{
    private static function digest(array $v):string{return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR));}
    public static function assess(array $s,array $current,array $files):array
    {
        $ctx=$s['context'];
        if($s['stage']!=='cleanup_complete'||$s['pending']!==''||$ctx['pending']!==false||$ctx['uncertain']!==false
            ||$ctx['plan']!==Phase7fPlan::scenarios($s['run'])||count($s['images'])!==2||$files!==$s['files'])Phase7dPlan::refuse();
        foreach(['seeds','users','challenges'] as $kind)if(array_keys($ctx[$kind])!==['a']||!is_int($ctx[$kind]['a'])||$ctx[$kind]['a']<1)Phase7dPlan::refuse();
        if(count($ctx['rate_receipts'])!==4||count($ctx['delivery_receipts'])!==1)Phase7dPlan::refuse();
        $retained=['notification_logs'=>$ctx['delivery_receipts'],'rate_limit_events'=>$ctx['rate_receipts']];$expected=$s['baseline'];
        foreach($retained as $table=>$items){if(array_intersect_key($expected[$table],$items)!==[])Phase7dPlan::refuse();$expected[$table]+=$items;ksort($expected[$table],SORT_NUMERIC);}ksort($expected);
        if($current!==$expected||array_keys($s['last'])!==array_keys($expected))Phase7dPlan::refuse();
        $counts=['residents'=>1,'users'=>1,'registration_email_otps'=>1,'face_verification_logs'=>1,'registration_submissions'=>1,
            'admin_action_audit_logs'=>1,'verification_review_logs'=>1,'verification_timelines'=>2,'user_notifications'=>2,'notification_logs'=>4];$owned=[];$deletedHashes=[];
        foreach($expected as $table=>$items){
            foreach($items as $id=>$hash)if(($s['last'][$table][$id]??null)!==$hash)Phase7dPlan::refuse();
            $removed=array_diff_key($s['last'][$table],$items);
            if(count($removed)!==($counts[$table]??0))Phase7dPlan::refuse();
            if($removed!==[]){$owned[$table]=array_keys($removed);$deletedHashes[$table]=$removed;}
        }
        if($owned['users']!==[$ctx['users']['a']]||$owned['registration_email_otps']!==[$ctx['challenges']['a']]
            ||!in_array($ctx['seeds']['a'],$owned['residents'],true))Phase7dPlan::refuse();
        foreach($s['images'] as $ref=>$image)if(!preg_match('#^uploads/(face_verify|id_verify)/[a-f0-9]{64}\.png$#D',$ref)
            ||!preg_match('/^[a-f0-9]{64}$/D',$image['key'])||isset($s['files'][$image['key']])
            ||$image['hash']!=='413153cee2353d555e753382b2c7387313ac7d8b2e20c343f82b94b66a4dc88d')Phase7dPlan::refuse();
        return ['verification'=>'PASS','all_original_rows_unchanged'=>true,'all_original_file_hashes_unchanged'=>true,'original_file_count'=>count($files),
            'owned_rows'=>$owned,'deleted_row_hashes'=>$deletedHashes,'deleted_row_count'=>array_sum(array_map('count',$owned)),
            'retained_history'=>$retained,'retained_rate_events'=>4,'retained_inert_audits'=>1,'owned_roots_absent'=>true,
            'before_row_manifest_sha256'=>self::digest($s['baseline']),'before_cleanup_manifest_sha256'=>self::digest($s['last']),
            'after_row_manifest_sha256'=>self::digest($current),'upload_manifest_sha256'=>self::digest($files),'removed_images'=>$s['images']];
    }
    public static function baselineForProfile(string $profile):string
    {
        return match($profile){'phase7f'=>'13535a6fe21b6f04a9a7ed16bc4db79135b48a9fb05bf90509439683087c2771',
            'phase7g'=>'d752b73a77d1322539dc03fc090bda3f4ec2fb5164e57b8c60b5ac37d2b3f8b3',default=>Phase7dPlan::refuse()};
    }
    public static function verify(PDO $pdo,string $root,string $run,string $uploads,string $profile='phase7f'):array
    {
        require_once __DIR__.'/../../synthetic/apache/LocalApacheEnvironment.php';
        $baseline=self::baselineForProfile($profile);
        if(!preg_match('/^[a-f0-9]{32}$/D',$run)||str_replace('\\','/',$root)!==LocalApacheEnvironment::PRIVATE_ROOT.'/'.$profile.'-'.$run)Phase7dPlan::refuse();
        LocalApacheEnvironment::assertPrivateDirectory($root);FixtureDatabaseState::identity($pdo);
        $bytes=Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl');$entries=[];
        foreach(explode("\n",rtrim($bytes,"\n")) as $line){$e=json_decode($line,true,512,JSON_THROW_ON_ERROR);if($e['run']!==$run)Phase7dPlan::refuse();$entries[]=$e;}
        $s=$entries[array_key_last($entries)];
        if(self::digest($s['baseline'])!==$baseline
            ||count($s['files'])!==376||self::digest($s['files'])!=='61299216d14f68d077ad4710c574d5461e416eadf421841ff1d85ae129c36d27')Phase7dPlan::refuse();
        $started=[];$confirmed=0;
        foreach($entries as $e){if($e['baseline']!==$s['baseline']||$e['files']!==$s['files'])Phase7dPlan::refuse();if($e['stage']==='http_started')$started[]=$e['pending'];if($e['stage']==='http_confirmed')++$confirmed;}
        if($started!==['a_issue','a_verify','a_register','a_replay','a_login','a_denials','a_logout']||$confirmed!==7)Phase7dPlan::refuse();
        $rows=FixtureDatabaseState::read($pdo);$files=Phase7dPlan::fileMap($uploads);$r=self::assess($s,FixtureDatabaseState::hashes($rows),$files);
        $scopes=['registration_submit'=>0,'registration_email'=>0];
        foreach($s['context']['rate_receipts'] as $id=>$hash){$v=$rows['rate_limit_events'][$id];$scope=$v['scope'];
            if(!isset($scopes[$scope])||$v['subject_key']!==($scope==='registration_submit'?'ip:'.hash('sha256','127.0.0.1'):$s['context']['plan']['a']['email']))Phase7dPlan::refuse();++$scopes[$scope];}
        if($scopes!==['registration_submit'=>2,'registration_email'=>2])Phase7dPlan::refuse();
        $audit=$rows['notification_logs'][array_key_first($s['context']['delivery_receipts'])];
        if($audit['user_id']!==null||$audit['template_type']!=='registration_email_otp'||$audit['recipient']!==$s['context']['plan']['a']['email']||$audit['retry_of_id']!==null||(int)$audit['retry_count']!==0)Phase7dPlan::refuse();
        Phase7dRecoveryPlan::assertSemanticReferences($rows,$r['owned_rows']);Phase7dRecoveryPlan::readBacklinks($pdo,$r['owned_rows']);
        if(Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl')!==$bytes)Phase7dPlan::refuse();
        $r['journal_sha256']=hash('sha256',$bytes);$r['run']=$run;$r['queries']='SELECT_only';return $r;
    }
}

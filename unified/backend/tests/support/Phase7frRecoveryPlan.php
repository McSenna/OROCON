<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/Phase7dRecoveryPlan.php';
require_once __DIR__.'/../../synthetic/apache/Phase7fPlan.php';
/** Frozen stopped-run assessment only: import opens no connection or file. */
final class Phase7frRecoveryPlan
{
    public const RUN='14ff245b3a483d1ff73b8e38f5ba76d4';
    public const JOURNAL='cb43c9ae09ba7fcad64ffda8e1c90a196474974b14f8a5503e10c4274b965f0f';
    public const FAILURE='2ac7812bd3012ce9f453797489107d0e653e54827fbd351bfbc9abaa6449e1e5';
    public const CURRENT='33e6ae018c9ab5163ac1d63c03f1957fa9fc36e39e09e17005fa17669f1a5027';
    public const BEFORE='13535a6fe21b6f04a9a7ed16bc4db79135b48a9fb05bf90509439683087c2771';
    public const FILES='61299216d14f68d077ad4710c574d5461e416eadf421841ff1d85ae129c36d27';
    public const OWNED=['admin_action_audit_logs'=>[2248],'face_verification_logs'=>[1706],'notification_logs'=>[1589,1590,1591,1592],
        'registration_email_otps'=>[705],'registration_submissions'=>[289],'residents'=>[1564],'user_notifications'=>[642,643],
        'users'=>[4671],'verification_review_logs'=>[1562],'verification_timelines'=>[1474,1475]];
    private static function hash(array $v):string{return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR));}
    private static function refuse():never{throw new RuntimeException('Stopped F recovery evidence refused');}
    public static function decode(string $journal,string $failure,string $lease):array
    {
        if(hash('sha256',$journal)!==self::JOURNAL||hash('sha256',$failure)!==self::FAILURE||$lease!==self::RUN)self::refuse();
        $entries=array_map(static fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),explode("\n",rtrim($journal,"\n")));
        if(count($entries)!==8)self::refuse();$s=$entries[7];$p=$entries[6];
        if($s['run']!==self::RUN||$s['stage']!=='http_started'||$s['pending']!=='a_register'||$s['context']['pending']!==true||$s['context']['uncertain']!==false
            ||$s['context']['seeds']!==['a'=>1564]||$s['context']['challenges']!==['a'=>705]||$s['context']['users']!==[]
            ||$s['context']['plan']!==Phase7fPlan::scenarios(self::RUN)||$p['stage']!=='http_confirmed'||$p['pending']!=='')self::refuse();
        foreach(['baseline','last','files','images'] as $key)if($s[$key]!==$p[$key])self::refuse();
        $ctx=$s['context'];$ctx['pending']=false;if($ctx!==$p['context'])self::refuse();
        $http=json_decode($failure,true,512,JSON_THROW_ON_ERROR);$routes=['csrf-token','register/email-otp/request','csrf-token','register/email-otp/verify','csrf-token','register'];
        if($http['complete']!==false||count($http['events'])!==6)self::refuse();
        foreach($routes as $i=>$route){$e=$http['events'][$i];if($e['route']!==$route||$e['method']!==($i%2===0?'GET':'POST')||$e['status']!==200||$e['success']!==true)self::refuse();}
        if($http['events'][5]['account_status']!=='verified')self::refuse();
        return $s;
    }
    /** Exact frozen hashes plus immutable baseline; no heuristic owner discovery. */
    public static function assessHashes(array $s,array $current):array
    {
        if(self::hash($s['baseline'])!==self::BEFORE||self::hash($current)!==self::CURRENT||count($s['files'])!==376||self::hash($s['files'])!==self::FILES)self::refuse();
        $extra=[];foreach($s['baseline'] as $t=>$items){foreach($items as $id=>$hash)if(($current[$t][$id]??null)!==$hash)self::refuse();$extra[$t]=array_diff_key($current[$t],$items);}
        if(array_keys($s['baseline'])!==array_keys($current))self::refuse();
        $retained=['notification_logs'=>[1588=>$current['notification_logs'][1588]],'rate_limit_events'=>[]];
        foreach([6475,6476,6477,6478] as $id)$retained['rate_limit_events'][$id]=$current['rate_limit_events'][$id];
        $expected=$s['baseline'];foreach($retained as $t=>$items){$expected[$t]+=$items;ksort($expected[$t],SORT_NUMERIC);}ksort($expected);
        $owned=[];foreach($current as $t=>$items){$ids=array_keys(array_diff_key($items,$expected[$t]));if($ids!==[])$owned[$t]=$ids;}
        if($owned!==self::OWNED)self::refuse();
        $deletes=[];foreach(Phase7dPlan::DELETE_ORDER as $t)foreach($owned[$t]??[] as $id)$deletes[]=['table'=>$t,'id'=>$id,'expected_affected_rows'=>1];
        return ['owned'=>$owned,'retained_history'=>$retained,'deletes'=>$deletes,'proposed_deletion_count'=>15,'retained_rate_events'=>4,'retained_inert_audits'=>1,
            'expected_after_row_manifest_sha256'=>self::hash($expected),'all_original_rows_unchanged'=>true];
    }
    public static function assessRows(array $s,array $rows):array
    {
        $r=self::assessHashes($s,Phase7dPlan::hashes($rows));
        Phase7dPlan::assertTransition($s['last'],$rows,['registration_email_otps'=>[705=>['consumed_at'=>null]],'residents'=>[1564=>['user_id'=>null]]],true);
        // Independent frozen recovery context, never appended as a completed HTTP
        // receipt and never supplied to the normal seven-step cleanup adapter.
        $ctx=$s['context'];$ctx['pending']=false;$ctx['users']=['a'=>4671];
        foreach($r['retained_history']['rate_limit_events'] as $id=>$hash)$ctx['rate_receipts'][$id]=$hash;
        $inv=Phase7fPlan::inventory($s['baseline'],$rows,$ctx);$owned=$inv['owned'];foreach($owned as &$ids)sort($ids,SORT_NUMERIC);unset($ids);ksort($owned);
        if($owned!==self::OWNED||$inv['retained']!==$r['retained_history'])self::refuse();
        $u=$rows['users'][4671];$sub=$rows['registration_submissions'][289];$log=$rows['face_verification_logs'][1706];
        $audit=$rows['admin_action_audit_logs'][2248];$m=json_decode($audit['metadata_json'],true,512,JSON_THROW_ON_ERROR);
        if($sub['email']!==$ctx['plan']['a']['email']||$u['email']!==$sub['email']||(int)$sub['user_id']!==4671||(int)$sub['verification_log_id']!==1706
            ||$log['reviewed_by']!==null||($m['identity_assurance']??null)!=='name_match_only'||$rows['residents'][1564]['verification_status']!=='pending')self::refuse();
        Phase7dRecoveryPlan::assertSemanticReferences($rows,self::OWNED);
        return $r;
    }
    public static function inspectFiles(string $uploads,array $s,array $rows):array
    {
        $current=Phase7dPlan::fileMap($uploads);$expected=$s['files'];$images=[];$root=realpath($uploads);
        foreach(['selfie_path','government_id_path'] as $field){
            $ref=$rows['face_verification_logs'][1706][$field];$hash='413153cee2353d555e753382b2c7387313ac7d8b2e20c343f82b94b66a4dc88d';
            $path=Phase7dPlan::imagePath($uploads,$ref,$hash);$key=hash('sha256',substr($path,strlen($root)));
            if(isset($expected[$key])||filesize($path)!==73)self::refuse();$expected[$key]=$hash;$images[]=['reference'=>$ref,'path_key'=>$key,'bytes'=>73,'sha256'=>$hash];
        }
        ksort($expected);if($current!==$expected||count($current)!==378||self::hash($current)!=='92caa44e3129f0cb031cd922dd70de3b496a071c02b8b4e99c756ad8b0739afd')self::refuse();
        return ['all_original_file_hashes_unchanged'=>true,'original_file_count'=>376,'missing_original_files'=>0,'changed_original_files'=>0,'additional_generated_images'=>2,'images'=>$images];
    }
    public static function assessAfterHashes(array $s,array $current):array
    {
        if(self::hash($s['baseline'])!==self::BEFORE||self::hash($current)!=='d752b73a77d1322539dc03fc090bda3f4ec2fb5164e57b8c60b5ac37d2b3f8b3')self::refuse();
        foreach($s['baseline'] as $t=>$items)foreach($items as $id=>$hash)if(($current[$t][$id]??null)!==$hash)self::refuse();
        foreach(self::OWNED as $t=>$ids)foreach($ids as $id)if(isset($current[$t][$id]))self::refuse();
        return ['all_original_rows_unchanged'=>true,'all_owned_rows_absent'=>true,'retained_rate_events'=>4,'retained_inert_audits'=>1,
            'after_row_manifest_sha256'=>self::hash($current)];
    }
}

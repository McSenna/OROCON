<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/../../synthetic/apache/Phase7dPlan.php';

/** Pinned recovery assessment only. No connection, transaction, DELETE, file write or execution mode. */
final class Phase7dRecoveryPlan
{
    public const RUN='1d63c78fd2e1716d06c3974959157168';
    public const JOURNAL='849f6fbc318d285aa735289eb4a1e14c6a8fc0a92210308a41e6b851e9afc037';
    public const FAILURE='b9eedc4b435a1ac354a4f54e43f7e83ae9d249c69819cffaaed49b7e7df88571';
    public const OWNED=['admin_action_audit_logs'=>[2246],'face_verification_logs'=>[1704],
        'notification_logs'=>[1580,1581,1582,1583],'registration_email_otps'=>[702],'registration_submissions'=>[287],
        'residents'=>[1559,1560],'user_notifications'=>[639,640],'users'=>[4669],
        'verification_review_logs'=>[1561],'verification_timelines'=>[1471,1472]];
    private static function refuse():never{throw new RuntimeException('Pinned recovery assessment refused; preserve evidence');}
    public static function readEvidenceFile(string $path):string{
        require_once __DIR__.'/Phase7cReconciliation.php';
        $real=realpath($path);$stat=lstat($path);if(!$real||!$stat||!is_file($path))self::refuse();
        Phase7cReconciliation::assertPhysicalIdentity($path,$real,is_link($path),(int)$stat['mode']);
        $bytes=file_get_contents($path);if($bytes===false)self::refuse();return $bytes;
    }
    public static function decodePinned(string $journal,string $failure):array{
        if(!hash_equals(self::JOURNAL,hash('sha256',$journal))||!hash_equals(self::FAILURE,hash('sha256',$failure)))self::refuse();
        $lines=explode("\n",rtrim($journal,"\n"));if(count($lines)!==14)self::refuse();
        $last=json_decode($lines[13],true,512,JSON_THROW_ON_ERROR);$previous=json_decode($lines[12],true,512,JSON_THROW_ON_ERROR);
        $http=json_decode($failure,true,512,JSON_THROW_ON_ERROR);
        if(($http['complete']??null)!==false||count($http['events']??[])!==15)self::refuse();
        $end=$http['events'][14];if($end['route']!=='documents/my-requests'||$end['method']!=='GET'||$end['status']!==422||$end['success']!==false)self::refuse();
        return ['last'=>$last,'previous'=>$previous];
    }
    public static function assess(array $evidence,array $rows):array{
        $last=$evidence['last'];$previous=$evidence['previous'];$ctx=$last['context'];
        if($last['run']!==self::RUN||$previous['run']!==self::RUN||$last['stage']!=='http_started'||$last['pending']!=='a_denials'
            ||$previous['stage']!=='http_confirmed'||$previous['pending']!==''||$ctx['pending']!==true||$ctx['uncertain']!==false
            ||$previous['context']['pending']!==false||$ctx['seeds']!==['a'=>1559,'b'=>1560]||$ctx['users']!==['a'=>4669]||$ctx['challenges']!==['a'=>702]
            ||$ctx['plan']!==Phase7dPlan::scenarios(self::RUN))self::refuse();
        foreach(['baseline','last','files','images'] as $key)if($last[$key]!==$previous[$key])self::refuse();
        // A separate recovery assessment of a frozen stopped state, not a success receipt.
        // The old pending operation/journal and normal full-flow cleanup gate remain unchanged.
        $assessmentContext=$ctx;$assessmentContext['pending']=false;
        if($assessmentContext!==$previous['context'])self::refuse();
        if(Phase7dPlan::hashes($rows)!==$last['last'])self::refuse();
        $inventory=Phase7dPlan::inventory($last['baseline'],$rows,$assessmentContext);
        $owned=$inventory['owned'];foreach($owned as &$ids)sort($ids,SORT_NUMERIC);unset($ids);ksort($owned);
        if($owned!==self::OWNED)self::refuse();
        self::assertSemanticReferences($rows,$owned);
        $rates=$inventory['retained']['rate_limit_events']??[];$audits=$inventory['retained']['notification_logs']??[];ksort($rates,SORT_NUMERIC);ksort($audits,SORT_NUMERIC);
        if(array_keys($rates)!==[6463,6464,6465,6466]||array_keys($audits)!==[1579])self::refuse();
        $deletes=[];foreach(Phase7dPlan::DELETE_ORDER as $table)foreach($owned[$table]??[] as $id)$deletes[]=['table'=>$table,'id'=>$id,'expected_affected_rows'=>1];
        $expected=$last['baseline'];foreach($inventory['retained'] as $table=>$items){$expected[$table]+=$items;ksort($expected[$table],SORT_NUMERIC);}ksort($expected);
        return ['owned'=>$owned,'retained'=>$inventory['retained'],'deletes'=>$deletes,'expected_after'=>$expected];
    }
    public static function assertReferences(array $references,array $owned):void{
        if(!Phase7bCleanupGuard::referencesOwned($references,$owned))self::refuse();
    }
    /** Include logical owner/audit references even where the schema declares no FK. */
    public static function assertSemanticReferences(array $rows,array $owned):void{
        $parents=['user_id'=>'users','actor_user_id'=>'users','target_user_id'=>'users','admin_id'=>'users','reviewed_by'=>'users','approved_by'=>'users','created_by'=>'users',
            'resident_id'=>'residents','matched_resident_id'=>'residents','verification_log_id'=>'face_verification_logs','notification_log_id'=>'notification_logs','retry_of_id'=>'notification_logs'];
        foreach($rows as $table=>$items)foreach($items as $id=>$row)foreach($parents as $column=>$parent){
            $value=$row[$column]??null;
            if($value!==null&&in_array((int)$value,$owned[$parent]??[],true))self::assertReferences([['table'=>$table,'id'=>(int)$id]],$owned);
        }
    }
    /** No FOR UPDATE: this is a read-only preview. Future execution must repeat under locks. */
    public static function readBacklinks(PDO $pdo,array $owned):array{
        $references=[];$constraints=0;
        foreach($owned as $parent=>$ids){
            $q=$pdo->prepare('SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?');$q->execute([$parent]);
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $key){
                ++$constraints;$table=$key['TABLE_NAME'];$column=$key['COLUMN_NAME'];
                if($key['REFERENCED_COLUMN_NAME']!=='id'||!preg_match('/^[a-zA-Z0-9_]+$/D',$table)||!preg_match('/^[a-zA-Z0-9_]+$/D',$column))self::refuse();
                $s=$pdo->prepare('SELECT id FROM `'.$table.'` WHERE `'.$column.'` IN ('.implode(',',array_fill(0,count($ids),'?')).')');$s->execute($ids);
                foreach($s->fetchAll(PDO::FETCH_COLUMN) as $id)$references[]=['table'=>$table,'id'=>(int)$id];
            }
        }
        self::assertReferences($references,$owned);return ['constraints_checked'=>$constraints,'owned_references_checked'=>count($references),'unknown_references'=>0];
    }
    public static function assertFileMap(array $receipt,array $current):void{
        if(count($receipt['files'])!==376||count($receipt['images'])!==2)self::refuse();$expected=$receipt['files'];
        foreach($receipt['images'] as $ref=>$image){
            if(!preg_match('#^uploads/(face_verify|id_verify)/[a-f0-9]{64}\\.png$#D',$ref)||isset($expected[$image['key']])
                ||!preg_match('/^[a-f0-9]{64}$/D',$image['key'])||!preg_match('/^[a-f0-9]{64}$/D',$image['hash']))self::refuse();
            $expected[$image['key']]=$image['hash'];
        }ksort($expected);if($expected!==$current)self::refuse();
    }
    public static function inspectImages(string $uploads,array $receipt,array $rows):array{
        $log=$rows['face_verification_logs'][1704];$root=realpath($uploads);$out=[];
        foreach(['selfie_path','government_id_path'] as $field){$ref=$log[$field];$image=$receipt['images'][$ref]??null;if(!$image)self::refuse();
            $file=Phase7dPlan::imagePath($uploads,$ref,$image['hash']);
            if(hash('sha256',substr($file,strlen($root)))!==$image['key'])self::refuse();
            $size=filesize($file);if(!is_int($size)||$size<1)self::refuse();$out[]=['path_key'=>$image['key'],'sha256'=>$image['hash'],'bytes'=>$size];
        }
        if(count(array_unique(array_column($out,'path_key')))!==2)self::refuse();return $out;
    }
}

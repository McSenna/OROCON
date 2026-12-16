<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/Phase7dRecoveryApply.php';
require_once __DIR__.'/../../synthetic/apache/Phase7ePlan.php';

/** No connection on import. The separately gated entry owns execution. */
final class Phase7erRecoveryApply
{
    public const RUN='8497fc6748eab4e40a82f6b2aa69092f';
    public const JOURNAL='fab652acdf1bf9c21b910360ba49438c0147e948f0c16f11791bff9d5cd657a0';
    public const FAILURE='28cf3d5768af8c9f15343ff87f9a18f1384e0c95b6ffff2e4f059f6b3a566368';
    public const BEFORE='23e0c5b64db5c0c247ab5f30c27554dba9510feabb3be2bc9e188d1aeb2e23f0';
    public const AFTER='d5411caddaff3fb6ca94d3b479195fc1e5e535bb0328214dbd1ff58a8afbbbb0';
    public const FILES='61299216d14f68d077ad4710c574d5461e416eadf421841ff1d85ae129c36d27';
    public const OWNED=['registration_email_otps'=>[703],'residents'=>[1561]];
    public const DELETES=[['table'=>'residents','id'=>1561,'expected_affected_rows'=>1],['table'=>'registration_email_otps','id'=>703,'expected_affected_rows'=>1]];
    public static function decodePinned(string $journal,string $failure):array{
        if(hash('sha256',$journal)!==self::JOURNAL||hash('sha256',$failure)!==self::FAILURE)FixtureDatabaseState::refuse();
        $lines=explode("\n",rtrim($journal,"\n"));if(count($lines)!==6)FixtureDatabaseState::refuse();
        $last=json_decode($lines[5],true,512,JSON_THROW_ON_ERROR);$previous=json_decode($lines[4],true,512,JSON_THROW_ON_ERROR);
        $http=json_decode($failure,true,512,JSON_THROW_ON_ERROR);
        if(($http['complete']??null)!==false||count($http['events']??[])!==4||$http['events'][3]['route']!=='register/email-otp/verify'||$http['events'][3]['status']!==422
            ||Phase7dRecoveryApply::digest($last['last'])!==self::BEFORE||Phase7dRecoveryApply::digest($last['baseline'])!=='baa154249ad2233b03f24e93dd5a77cea72929da8fcabd5b6c0ff3d94a4a2beb'
            ||count($last['files'])!==376||Phase7dRecoveryApply::digest($last['files'])!==self::FILES)FixtureDatabaseState::refuse();
        return ['last'=>$last,'previous'=>$previous];
    }
    public static function loadPinned(string $root):array{
        if(basename($root)!=='phase7e-'.self::RUN)FixtureDatabaseState::refuse();
        return self::decodePinned(Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl'),Phase7dRecoveryPlan::readEvidenceFile($root.'/http-failure.json'));
    }
    public static function expected(array $e):array{
        $expected=$e['last']['baseline'];
        foreach(['rate_receipts'=>'rate_limit_events','delivery_receipts'=>'notification_logs'] as $k=>$t){
            if(array_intersect_key($expected[$t],$e['last']['context'][$k])!==[])FixtureDatabaseState::refuse();
            $expected[$t]+=$e['last']['context'][$k];ksort($expected[$t],SORT_NUMERIC);
        }ksort($expected);return $expected;
    }
    /** Receipt-derived model; the live entry must load it through loadPinned(). */
    public static function assess(array $e,array $rows):array{
        $last=$e['last'];$previous=$e['previous'];$ctx=$last['context'];
        if($last['run']!==self::RUN||$previous['run']!==self::RUN||$last['stage']!=='http_started'||$last['pending']!=='b_verify'
            ||$previous['stage']!=='http_confirmed'||$previous['pending']!==''||$ctx['pending']!==true||$ctx['uncertain']!==false
            ||$ctx['plan']!==Phase7ePlan::scenarios(self::RUN)||$ctx['seeds']!==['b'=>1561]||$ctx['challenges']!==['b'=>703]||$ctx['users']!==[]
            ||$last['images']!==[]||Phase7dPlan::hashes($rows)!==$last['last'])FixtureDatabaseState::refuse();
        foreach(['baseline','last','files','images'] as $k)if($last[$k]!==$previous[$k])FixtureDatabaseState::refuse();
        $assessment=$ctx;$assessment['pending']=false;if($assessment!==$previous['context'])FixtureDatabaseState::refuse();
        $inv=Phase7ePlan::inventory($last['baseline'],$rows,$assessment);
        if($inv['owned']!==self::OWNED||array_keys($inv['retained']['rate_limit_events']??[])!==[6468,6469]
            ||array_keys($inv['retained']['notification_logs']??[])!==[1584])FixtureDatabaseState::refuse();
        $seed=$rows['residents'][1561];$challenge=$rows['registration_email_otps'][703];
        if($seed['record_source']!=='admin_entry'||$seed['masterlist_status']!=='active'||$seed['verification_status']!=='pending'||$seed['user_id']!==null
            ||$challenge['verified_at']!==null||$challenge['consumed_at']!==null||(int)$challenge['attempts']!==0)FixtureDatabaseState::refuse();
        foreach($ctx['plan']['b']['candidate'] as $k=>$v)if(($seed[$k]??null)!==$v)FixtureDatabaseState::refuse();
        Phase7dRecoveryPlan::assertSemanticReferences($rows,self::OWNED);
        return ['owned'=>self::OWNED,'deletes'=>self::DELETES,'retained'=>$inv['retained'],'expected_after'=>self::expected($e)];
    }
    public static function assertFiles(string $uploads,array $e):void{
        if(count($e['last']['files'])!==376||Phase7dRecoveryApply::digest($e['last']['files'])!==self::FILES
            ||Phase7dPlan::fileMap($uploads)!==$e['last']['files'])FixtureDatabaseState::refuse();
    }
    public static function database(PDO $pdo,array $e,callable $verifyUnderLock,callable $record):array{
        FixtureDatabaseState::identity($pdo);$guard=FixtureRollbackGuard::begin($pdo);$attempted=false;
        try{
            $rows=$guard->before();$plan=self::assess($e,$rows);$verifyUnderLock($rows,$plan);
            Phase7bCleanupGuard::assertBacklinks($pdo,self::OWNED);
            $record('before_delete',['deletes'=>self::DELETES,'expected_after_sha256'=>Phase7dRecoveryApply::digest($plan['expected_after'])]);
            foreach(self::DELETES as $item){$q=$pdo->prepare('DELETE FROM `'.$item['table'].'` WHERE id=?');if(!$q->execute([$item['id']])||$q->rowCount()!==1)FixtureDatabaseState::refuse();}
            if(FixtureDatabaseState::hashes(FixtureDatabaseState::read($pdo,true))!==$plan['expected_after'])FixtureDatabaseState::refuse();
            $record('commit_attempted',['deleted_count'=>2]);$guard->assertOriginal();$attempted=true;
            if(!$pdo->commit()||$pdo->inTransaction()||FixtureDatabaseState::hashes(FixtureDatabaseState::read($pdo))!==$plan['expected_after'])FixtureDatabaseState::refuse();
            $record('database_cleanup_verified',['deleted_count'=>2]);return ['database_cleanup_verified'=>true,'plan'=>$plan];
        }catch(Throwable $e){
            if(!$attempted){try{$guard->finish();}catch(Throwable $rollback){$record('rollback_uncertain');throw $rollback;}$record('rollback_verified');}
            else $record('database_outcome_uncertain');throw $e;
        }
    }
    public static function verifyAfter(PDO $pdo,array $e,string $uploads):array{
        FixtureDatabaseState::identity($pdo);$expected=self::expected($e);
        if(Phase7dRecoveryApply::digest($expected)!==self::AFTER)FixtureDatabaseState::refuse();
        $rows=FixtureDatabaseState::read($pdo);if(FixtureDatabaseState::hashes($rows)!==$expected)FixtureDatabaseState::refuse();
        foreach(self::OWNED as $t=>$ids)foreach($ids as $id)if(isset($rows[$t][$id]))FixtureDatabaseState::refuse();
        self::assertFiles($uploads,$e);return array_map('count',$rows);
    }
    public static function archiveLease(string $source,string $destination,mixed &$lease,callable $checkLease):string{
        if(basename($source)!=='phase7d-active.lock'||basename($destination)!=='phase7d-active.lock.recovered')FixtureDatabaseState::refuse();
        Phase7cReconciliation::canonicalDirectory(dirname($source),dirname($source));
        Phase7cReconciliation::canonicalDirectory(dirname($destination),dirname($destination));
        $checkLease();if(file_exists($destination)||is_link($destination))FixtureDatabaseState::refuse();
        $h=fopen($destination,'x+b');if(!$h)FixtureDatabaseState::refuse();
        try{if(fwrite($h,self::RUN)!==strlen(self::RUN))FixtureDatabaseState::refuse();Phase7dRecoveryApply::sync($h);rewind($h);if(stream_get_contents($h)!==self::RUN)FixtureDatabaseState::refuse();}finally{fclose($h);}
        $checkLease();flock($lease,LOCK_UN);fclose($lease);$lease=null;
        if(Phase7dRecoveryPlan::readEvidenceFile($destination)!==self::RUN||Phase7dRecoveryPlan::readEvidenceFile($source)!==self::RUN
            ||!unlink($source)||file_exists($source)||is_link($source))FixtureDatabaseState::refuse();return hash('sha256',self::RUN);
    }
}

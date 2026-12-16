<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/Phase7frRecoveryPlan.php';
require_once __DIR__.'/Phase7dRecoveryApply.php';
/** Test-only transaction/file primitives. No I/O on import; CLI owns authorization. */
final class Phase7frRecoveryApply
{
    public static function database(PDO $pdo,array $receipt,callable $verify,callable $record):array
    {
        return self::transaction($pdo,static fn(array $rows)=>Phase7frRecoveryPlan::assessRows($receipt,$rows),$verify,$record);
    }
    /** The gated live entry always supplies the pinned assessor through database(). */
    public static function transaction(PDO $pdo,callable $assess,callable $verify,callable $record):array
    {
        FixtureDatabaseState::identity($pdo);$guard=FixtureRollbackGuard::begin($pdo);$attempted=false;
        try{
            $rows=$guard->before();$plan=$assess($rows);$exact=[];
            foreach(Phase7dPlan::DELETE_ORDER as $t)foreach(Phase7frRecoveryPlan::OWNED[$t]??[] as $id)$exact[]=['table'=>$t,'id'=>$id,'expected_affected_rows'=>1];
            if($plan['owned']!==Phase7frRecoveryPlan::OWNED||$plan['deletes']!==$exact||count($exact)!==15)FixtureDatabaseState::refuse();
            $verify($rows,$plan);Phase7bCleanupGuard::assertBacklinks($pdo,Phase7frRecoveryPlan::OWNED);
            $record('before_delete',['deletes'=>$exact,'expected_after_row_manifest_sha256'=>$plan['expected_after_row_manifest_sha256']]);
            foreach($exact as $item){$q=$pdo->prepare('DELETE FROM `'.$item['table'].'` WHERE id=?');if(!$q->execute([$item['id']])||$q->rowCount()!==1)FixtureDatabaseState::refuse();}
            $hash=Phase7dRecoveryApply::digest(FixtureDatabaseState::hashes(FixtureDatabaseState::read($pdo,true)));
            if($hash!==$plan['expected_after_row_manifest_sha256'])FixtureDatabaseState::refuse();
            $record('commit_attempted',['deleted_count'=>15]);$guard->assertOriginal();$attempted=true;
            if(!$pdo->commit()||$pdo->inTransaction()||Phase7dRecoveryApply::digest(FixtureDatabaseState::hashes(FixtureDatabaseState::read($pdo)))!==$hash)FixtureDatabaseState::refuse();
            $record('database_cleanup_verified',['deleted_count'=>15,'row_manifest_sha256'=>$hash]);
            return ['database_cleanup_verified'=>true,'plan'=>$plan];
        }catch(Throwable $e){
            if(!$attempted){try{$guard->finish();}catch(Throwable $rollback){$record('rollback_uncertain');throw $rollback;}$record('rollback_verified');}
            else $record('database_outcome_uncertain');throw $e;
        }
    }
    public static function archiveLease(string $source,string $destination,mixed &$lease,callable $checkLease):string
    {
        if(basename($source)!=='phase7d-active.lock'||basename($destination)!=='phase7d-active.lock.completed')FixtureDatabaseState::refuse();
        Phase7cReconciliation::canonicalDirectory(dirname($source),dirname($source));Phase7cReconciliation::canonicalDirectory(dirname($destination),dirname($destination));
        $checkLease();rewind($lease);
        // Windows byte-range locks deny a second read handle, including one
        // opened by this process. Validate through the owned locked handle.
        if(stream_get_contents($lease)!==Phase7frRecoveryPlan::RUN||file_exists($destination)||is_link($destination))FixtureDatabaseState::refuse();
        $h=fopen($destination,'x+b');if(!$h)FixtureDatabaseState::refuse();
        try{if(fwrite($h,Phase7frRecoveryPlan::RUN)!==32)FixtureDatabaseState::refuse();Phase7dRecoveryApply::sync($h);rewind($h);if(stream_get_contents($h)!==Phase7frRecoveryPlan::RUN)FixtureDatabaseState::refuse();}finally{fclose($h);}
        $checkLease();if(Phase7dRecoveryPlan::readEvidenceFile($destination)!==Phase7frRecoveryPlan::RUN)FixtureDatabaseState::refuse();
        flock($lease,LOCK_UN);fclose($lease);$lease=null;
        if(Phase7dRecoveryPlan::readEvidenceFile($source)!==Phase7frRecoveryPlan::RUN||!unlink($source)||file_exists($source)||is_link($source))FixtureDatabaseState::refuse();
        return hash('sha256',Phase7frRecoveryPlan::RUN);
    }
}

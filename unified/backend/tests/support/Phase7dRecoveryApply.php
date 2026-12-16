<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/Phase7dRecoveryPlan.php';
require_once __DIR__.'/FixtureDatabaseState.php';

/** No connection or mutation on import. The separately gated entry owns authorization. */
final class Phase7dRecoveryApply
{
    public static function database(PDO $pdo,array $evidence,callable $verifyUnderLock,callable $record):array{
        FixtureDatabaseState::identity($pdo);$guard=FixtureRollbackGuard::begin($pdo);$attempted=false;
        try{
            $rows=$guard->before();$plan=Phase7dRecoveryPlan::assess($evidence,$rows);
            if(count($plan['deletes'])!==16)FixtureDatabaseState::refuse();
            $verifyUnderLock($rows,$plan);
            Phase7bCleanupGuard::assertBacklinks($pdo,$plan['owned']);
            $record('before_delete',['deletes'=>$plan['deletes'],'expected_row_manifest_sha256'=>self::digest($plan['expected_after'])]);
            foreach($plan['deletes'] as $item){
                $table=$item['table'];$id=$item['id'];
                if(!in_array($id,Phase7dRecoveryPlan::OWNED[$table]??[],true))FixtureDatabaseState::refuse();
                $q=$pdo->prepare('DELETE FROM `'.$table.'` WHERE id=?');
                if(!$q->execute([$id])||$q->rowCount()!==1)FixtureDatabaseState::refuse();
            }
            if(FixtureDatabaseState::hashes(FixtureDatabaseState::read($pdo,true))!==$plan['expected_after'])FixtureDatabaseState::refuse();
            // Persist before releasing the sentinel: a failed receipt can still roll back the original transaction.
            $record('commit_attempted',['deleted_count'=>16]);$guard->assertOriginal();$attempted=true;
            if(!$pdo->commit()||$pdo->inTransaction())FixtureDatabaseState::refuse();
            if(FixtureDatabaseState::hashes(FixtureDatabaseState::read($pdo))!==$plan['expected_after'])FixtureDatabaseState::refuse();
            $record('database_cleanup_verified',['deleted_count'=>16,'row_manifest_sha256'=>self::digest($plan['expected_after'])]);
            return ['database_cleanup_verified'=>true,'plan'=>$plan];
        }catch(Throwable $e){
            if(!$attempted){
                try{$guard->finish();}catch(Throwable $rollback){$record('rollback_uncertain');throw $rollback;}
                $record('rollback_verified');
            }else $record('database_outcome_uncertain');
            throw $e;
        }
    }
    public static function digest(array $value):string{return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));}
    public static function sync($handle):void{
        if(!function_exists('fsync')||!fflush($handle)||!fsync($handle))FixtureDatabaseState::refuse();
    }
    public static function archiveLease(string $source,string $destination):string{
        require_once __DIR__.'/Phase7cReconciliation.php';
        if(basename($source)!=='phase7d-active.lock'||basename($destination)!=='phase7d-active.lock.recovered')FixtureDatabaseState::refuse();
        Phase7cReconciliation::canonicalDirectory(dirname($source),dirname($source));
        Phase7cReconciliation::canonicalDirectory(dirname($destination),dirname($destination));
        $bytes=Phase7dRecoveryPlan::readEvidenceFile($source);
        if($bytes!==Phase7dRecoveryPlan::RUN||file_exists($destination)||is_link($destination))FixtureDatabaseState::refuse();
        $h=@fopen($destination,'x+b');if(!$h)FixtureDatabaseState::refuse();
        try{if(fwrite($h,$bytes)!==strlen($bytes))FixtureDatabaseState::refuse();self::sync($h);}finally{fclose($h);}
        if(Phase7dRecoveryPlan::readEvidenceFile($destination)!==$bytes||Phase7dRecoveryPlan::readEvidenceFile($source)!==$bytes)FixtureDatabaseState::refuse();
        if(!unlink($source)||file_exists($source)||is_link($source))FixtureDatabaseState::refuse();
        return hash('sha256',$bytes);
    }
}

/** Exclusive, digest-checked private append-only receipt; never edits the historical journal. */
final class Phase7dRecoveryReceipt
{
    private $handle;
    private string $hash;
    public function __construct(private string $path){
        if(!function_exists('fsync'))FixtureDatabaseState::refuse();
        require_once __DIR__.'/Phase7cReconciliation.php';
        Phase7cReconciliation::canonicalDirectory(dirname($path),dirname($path));
        $this->handle=@fopen($path,'x+b');if(!$this->handle||!flock($this->handle,LOCK_EX|LOCK_NB))FixtureDatabaseState::refuse();
        Phase7dRecoveryApply::sync($this->handle);
        $this->hash=hash('sha256','');
    }
    public function append(string $stage,array $facts=[]):void{
        if(!in_array($stage,['prepared','before_delete','commit_attempted','database_cleanup_verified','rollback_verified','rollback_uncertain','database_outcome_uncertain','image_removed','files_cleanup_verified','lease_archived','complete','stopped'],true))FixtureDatabaseState::refuse();
        clearstatcache(true,$this->path);$real=realpath($this->path);$stat=lstat($this->path);$open=fstat($this->handle);
        if(!$real||!$stat||!$open||$stat['size']!==$open['size'])FixtureDatabaseState::refuse();
        Phase7cReconciliation::assertPhysicalIdentity($this->path,$real,is_link($this->path),(int)$stat['mode']);
        rewind($this->handle);$bytes=stream_get_contents($this->handle);
        if(!hash_equals($this->hash,hash('sha256',$bytes)))FixtureDatabaseState::refuse();
        $line=json_encode(['stage'=>$stage,'utc'=>gmdate('c'),'facts'=>$facts],JSON_THROW_ON_ERROR)."\n";
        fseek($this->handle,0,SEEK_END);if(fwrite($this->handle,$line)!==strlen($line))FixtureDatabaseState::refuse();Phase7dRecoveryApply::sync($this->handle);
        $this->hash=hash('sha256',$bytes.$line);
        rewind($this->handle);if(!hash_equals($this->hash,hash('sha256',stream_get_contents($this->handle))))FixtureDatabaseState::refuse();
    }
    public function hash():string{return $this->hash;}
    public function close():void{if(is_resource($this->handle)){flock($this->handle,LOCK_UN);fclose($this->handle);}}
    public function __destruct(){$this->close();}
}

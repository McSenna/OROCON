<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalDatabase.php';require_once __DIR__.'/support/EnrichmentFixtures.php';require_once __DIR__.'/../services/ResidentUpdateService.php';
final class ResidentContextPdo extends PDO {
    public string $mode='';
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        if(in_array($this->mode,['rollback_false','rollback_throw','audit_known'],true)&&str_contains($query,'INSERT INTO admin_action_audit_logs'))throw new RuntimeException('Synthetic audit failure.');
        return parent::prepare($query,$options);
    }
    public function exec(string $statement):int|false{
        if(str_starts_with($statement,'ROLLBACK TO SAVEPOINT')){
            if($this->mode==='rollback_false')return false;
            if($this->mode==='rollback_throw')throw new RuntimeException('Synthetic savepoint failure.');
        }
        if(str_starts_with($statement,'RELEASE SAVEPOINT')){
            if($this->mode==='release_false')return false;
            if($this->mode==='release_lost'){parent::exec($statement);return false;}
        }
        return parent::exec($statement);
    }
}
$parent=oc05FunctionalDatabase();$config=oroconnect_func_load_config();$pdo=new ResidentContextPdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);if(!CredentialVersion::enabled($pdo))exit(2);
$pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');$users=[];$rows=[];$checks=0;$failures=[];
$check=static function(bool $ok,string $label)use(&$checks,&$failures):void{$checks++;if(!$ok)$failures[]=$label;};
$make=static function(?int $linked=null)use($parent,&$users,&$rows):array{$admin=oc06User($parent,'admin');$users[]=$admin;$s=$parent->prepare("INSERT INTO residents(user_id,first_name,last_name,address,record_source) VALUES(?,'Synthetic','Context','Synthetic address','admin_entry')");$s->execute([$linked]);$id=(int)$parent->lastInsertId();$rows[]=$id;return [$admin,$id,$parent->query('SELECT * FROM residents WHERE id='.$id)->fetch(PDO::FETCH_ASSOC)];};
try{
    $old=oc06User($parent);$new=oc06User($parent);$users[]=$old;$users[]=$new;[$admin,$id,$before]=$make($old);
    $pdo->beginTransaction();$pdo->query('SELECT user_id FROM residents WHERE id='.$id)->fetchColumn();
    $parent->prepare('UPDATE residents SET user_id=? WHERE id=?')->execute([$new,$id]);$latest=$parent->query('SELECT * FROM residents WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);
    $blocked=false;try{ResidentUpdateService::update($pdo,$admin,$id,['update_token'=>ResidentUpdateService::token($latest),'occupation'=>'Synthetic stale context'],'0');}catch(ResidentUpdateException $e){$blocked=$e->getCode()===409;}
    $check($blocked,'old outer snapshot cannot bypass the linked-account lock with a fresh external token');
    $check($pdo->inTransaction(),'ordinary link conflict preserves the caller transaction');$pdo->rollBack();
    $saved=ResidentUpdateService::update($pdo,$admin,$id,['update_token'=>ResidentUpdateService::token($latest),'occupation'=>'Synthetic fresh context'],'0');
    $check((int)$saved['user_id']===$new&&$saved['occupation']==='Synthetic fresh context','fresh transaction retries with the correct linked-account lock');
    foreach(['rollback_false','rollback_throw','release_false','release_lost','audit_known']as$mode){
        [$admin,$id,$before]=$make();$pdo->beginTransaction();$pdo->mode=$mode;$failed=false;
        try{ResidentUpdateService::update($pdo,$admin,$id,['update_token'=>ResidentUpdateService::token($before),'occupation'=>'Must not persist'],'0');}catch(Throwable $e){$failed=true;}
        $check($failed,'savepoint or audit failure is surfaced: '.$mode);
        $active=$pdo->inTransaction();$check($active===($mode==='audit_known'),'unconfirmed savepoint cleanup aborts the whole caller transaction: '.$mode);
        if($active)$pdo->commit();$pdo->mode='';
        $after=$parent->query('SELECT * FROM residents WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);$history=(int)$parent->query('SELECT COUNT(*) FROM resident_field_history WHERE resident_id='.$id)->fetchColumn();$audit=(int)$parent->query('SELECT COUNT(*) FROM admin_action_audit_logs WHERE actor_user_id='.$admin)->fetchColumn();
        $check($after===$before&&$history===0&&$audit===0,'caller cannot commit partial failed resident work: '.$mode);
    }
}finally{if($pdo->inTransaction())$pdo->rollBack();foreach($rows as$id){$parent->prepare('DELETE FROM resident_field_history WHERE resident_id=?')->execute([$id]);$parent->prepare('DELETE FROM residents WHERE id=?')->execute([$id]);}foreach($users as$id){$parent->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=?')->execute([$id]);$parent->prepare('DELETE FROM users WHERE id=?')->execute([$id]);}}
foreach($failures as$label)fwrite(STDERR,'FAIL: '.$label.PHP_EOL);echo "$checks resident transaction-context checks, ",count($failures)," failures.\n";exit($failures?1:0);

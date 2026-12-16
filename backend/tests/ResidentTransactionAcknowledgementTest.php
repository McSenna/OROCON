<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalDatabase.php';require_once __DIR__.'/support/EnrichmentFixtures.php';require_once __DIR__.'/../services/ResidentUpdateService.php';require_once __DIR__.'/../helpers/credential_version.php';
final class ResidentAcknowledgementPdo extends PDO {
    public string $mode='';
    public function beginTransaction():bool{return $this->mode==='begin_false'?false:parent::beginTransaction();}
    public function commit():bool{if(in_array($this->mode,['begin_false','commit_false'],true))return false;$ok=parent::commit();return $this->mode==='commit_lost'?false:$ok;}
}
$parent=oc05FunctionalDatabase();$config=oroconnect_func_load_config();$pdo=new ResidentAcknowledgementPdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);if(!CredentialVersion::enabled($pdo))exit(2);
$users=[];$rows=[];$failures=[];$checks=0;
$check=static function(bool $ok,string $label)use(&$failures,&$checks):void{$checks++;if(!$ok)$failures[]=$label;};
try{foreach(['begin_false','commit_false','commit_lost']as$mode){
    $admin=oc06User($parent,'admin');$users[]=$admin;$parent->exec("INSERT INTO residents(first_name,last_name,address,record_source) VALUES('Synthetic','Acknowledgement','Synthetic address','admin_entry')");$id=(int)$parent->lastInsertId();$rows[]=$id;$before=$parent->query('SELECT * FROM residents WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);
    $pdo->mode=$mode;$failed=false;try{ResidentUpdateService::update($pdo,$admin,$id,['update_token'=>ResidentUpdateService::token($before),'occupation'=>'Synthetic change'],'0');}catch(Throwable $e){$failed=true;}
    $check($failed,'unacknowledged '.$mode.' cannot report success');
    $check(!$pdo->inTransaction(),'transaction outcome is settled or explicitly uncertain');if($pdo->inTransaction())$pdo->rollBack();
    $after=$parent->query('SELECT * FROM residents WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);$history=(int)$parent->query('SELECT COUNT(*) FROM resident_field_history WHERE resident_id='.$id)->fetchColumn();$audit=(int)$parent->query('SELECT COUNT(*) FROM admin_action_audit_logs WHERE actor_user_id='.$admin)->fetchColumn();
    $check($mode==='commit_lost'?($after['occupation']==='Synthetic change' && $history===1 && $audit===1):($after===$before && $history===0 && $audit===0),'actual row/history/audit remain atomic for '.$mode);
}}finally{if($pdo->inTransaction())$pdo->rollBack();foreach($rows as$id){$parent->prepare('DELETE FROM resident_field_history WHERE resident_id=?')->execute([$id]);$parent->prepare('DELETE FROM residents WHERE id=?')->execute([$id]);}foreach($users as$id){$parent->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=?')->execute([$id]);$parent->prepare('DELETE FROM users WHERE id=?')->execute([$id]);}}
foreach($failures as$label)fwrite(STDERR,'FAIL: '.$label.PHP_EOL);echo "$checks resident transaction acknowledgement checks, ",count($failures)," failures.\n";exit($failures?1:0);

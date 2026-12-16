<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
$checks=0;$ok=static function(bool $value)use(&$checks):void{if(!$value)throw new RuntimeException('Recovery executor assertion');++$checks;};
$deny=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){return true;}};
$file=__DIR__.'/support/Phase7dRecoveryApply.php';$ok(is_file($file));require_once $file;
// Reuse the existing synthetic policy model only; it has no PDO driver or HTTP.
[$modelRows,$modelEvidence]=(static function():array{ob_start();try{require __DIR__.'/Phase7dRecoveryTest.php';return [$rows,$e];}finally{ob_end_clean();}})();
final class ApplyStatement extends PDOStatement {
    private int $affected=0;
    public function __construct(private ApplyPdo $db,private string $sql,private array $result=[]){}
    public function execute(?array $params=null):bool{
        if(str_starts_with($this->sql,'DELETE')){
            if(!preg_match('/^DELETE FROM `([a-z_]+)` WHERE id=\?$/D',$this->sql,$m))throw new RuntimeException('Non-exact model deletion');
            $id=$params[0];++$this->db->deletes;$this->db->deleted[]=[$m[1],$id];
            if($this->db->failDelete===$this->db->deletes)throw new RuntimeException('Injected deletion fault');
            $this->affected=isset($this->db->rows[$m[1]][$id])?1:0;
            if($this->db->zeroAffected)$this->affected=0;else unset($this->db->rows[$m[1]][$id]);
        }elseif(str_contains($this->sql,'information_schema.key_column_usage'))$this->result=$this->db->unknownBacklink?[['TABLE_NAME'=>'unowned','COLUMN_NAME'=>'user_id','REFERENCED_COLUMN_NAME'=>'id']]:[];
        elseif(str_starts_with($this->sql,'SELECT id FROM `unowned`'))$this->result=[['id'=>99]];
        else throw new RuntimeException('Unknown model statement');return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->result[0]??false;}
    public function fetchColumn(int $column=0):mixed{return array_values($this->result[0]??[])[$column]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>reset($r),$this->result):$this->result;}
    public function rowCount():int{return $this->affected;}
}
final class ApplyPdo extends PDO {
    public array $rows,$before=[],$deleted=[];public int $deletes=0,$failDelete=0,$rollbacks=0,$commits=0;
    public bool $tx=false,$wrongIdentity=false,$zeroAffected=false,$commitFalse=false,$commitThrows=false,$rollbackFalse=false,$unknownBacklink=false,$postCommitDrift=false;
    public function __construct(array $rows){$this->rows=$rows;}
    public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false{
        if(str_contains($sql,'@@datadir'))$r=[['db'=>$this->wrongIdentity?'wrong':'oroconnect_func_test','port'=>3307,'datadir'=>'C:/Users/USER/Documents/oroconnect_recovery_isolated_3307/data/']];
        elseif(str_contains($sql,'tx_isolation'))$r=[['isolation_level'=>'REPEATABLE-READ']];
        elseif(str_contains($sql,'AS unsafe'))$r=[['unsafe'=>0]];
        elseif(str_contains($sql,'information_schema.tables')){$keys=array_keys($this->rows);sort($keys);$r=array_map(static fn($t)=>['table_name'=>$t],$keys);}
        elseif(preg_match('/SELECT \* FROM `([a-z_]+)`/',$sql,$m))$r=array_values($this->rows[$m[1]]);
        else throw new RuntimeException('Unknown model query');return new ApplyStatement($this,$sql,$r);
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return new ApplyStatement($this,$sql);}
    public function beginTransaction():bool{$this->before=$this->rows;$this->tx=true;return true;}
    public function inTransaction():bool{return $this->tx;}
    public function exec(string $sql):int|false{if(!$this->tx)throw new RuntimeException('Missing transaction');return 0;}
    public function rollBack():bool{++$this->rollbacks;if($this->rollbackFalse)return false;$this->rows=$this->before;$this->tx=false;return true;}
    public function commit():bool{++$this->commits;$this->tx=false;if($this->postCommitDrift)$this->rows['admin_action_audit_logs'][7]['action_type']='drift';if($this->commitThrows)throw new RuntimeException('Lost acknowledgement');return !$this->commitFalse;}
}
$events=[];$record=static function(string $stage,array $facts=[])use(&$events):void{$events[]=$stage;};$verify=static function(array $rows,array $plan):void{};
$db=new ApplyPdo($modelRows);$result=Phase7dRecoveryApply::database($db,$modelEvidence,$verify,$record);
$ok($db->deletes===16&&$db->commits===1&&$db->rollbacks===0);$ok($result['database_cleanup_verified']===true);
$ok(count($db->rows['rate_limit_events'])===4&&isset($db->rows['notification_logs'][1579])&&isset($db->rows['admin_action_audit_logs'][7]));
$ok($db->rows['users']===[]&&$db->rows['residents']===[]&&$db->rows['registration_email_otps']===[]);
$count=$db->deletes;$ok($deny(fn()=>Phase7dRecoveryApply::database($db,$modelEvidence,$verify,$record))&&$db->deletes===$count);
foreach(['wrongIdentity','unknownBacklink','zeroAffected','failDelete','commitFalse','commitThrows','rollbackFalse','postCommitDrift'] as $fault){
    $db=new ApplyPdo($modelRows);$db->$fault=$fault==='failDelete'?2:true;if($fault==='rollbackFalse')$db->failDelete=2;$events=[];
    $ok($deny(fn()=>Phase7dRecoveryApply::database($db,$modelEvidence,$verify,$record)));
    if(in_array($fault,['commitFalse','commitThrows','postCommitDrift'],true))$ok($db->rollbacks===0&&in_array('database_outcome_uncertain',$events,true));
    elseif($fault==='rollbackFalse')$ok(in_array('rollback_uncertain',$events,true));
    else $ok($db->rows===$modelRows);
}
$db=new ApplyPdo($modelRows);$ok($deny(fn()=>Phase7dRecoveryApply::database($db,$modelEvidence,static function():void{throw new RuntimeException('File/metadata refusal');},$record))&&$db->deletes===0);
$db=new ApplyPdo($modelRows);$ok($deny(fn()=>Phase7dRecoveryApply::database($db,$modelEvidence,$verify,static function($stage):void{if($stage==='before_delete')throw new RuntimeException('Receipt write refused');}))&&$db->deletes===0&&$db->rows===$modelRows);
$tmp=sys_get_temp_dir().'/phase7dr_apply_'.bin2hex(random_bytes(8));mkdir($tmp,0700);mkdir($tmp.'/run');
try{
    $receipt=new Phase7dRecoveryReceipt($tmp.'/run/recovery-cleanup.jsonl');$receipt->append('prepared',['run'=>Phase7dRecoveryPlan::RUN]);
    $ok($deny(fn()=>new Phase7dRecoveryReceipt($tmp.'/run/recovery-cleanup.jsonl')));
    $receipt->append('before_delete',['count'=>16]);$receipt->close();$ok(count(file($tmp.'/run/recovery-cleanup.jsonl'))===2);
    file_put_contents($tmp.'/phase7d-active.lock',Phase7dRecoveryPlan::RUN);
    $digest=Phase7dRecoveryApply::archiveLease($tmp.'/phase7d-active.lock',$tmp.'/run/phase7d-active.lock.recovered');
    $ok(!file_exists($tmp.'/phase7d-active.lock')&&$digest===hash('sha256',Phase7dRecoveryPlan::RUN));
    file_put_contents($tmp.'/phase7d-active.lock',Phase7dRecoveryPlan::RUN);$ok($deny(fn()=>Phase7dRecoveryApply::archiveLease($tmp.'/phase7d-active.lock',$tmp.'/run/phase7d-active.lock.recovered'))&&is_file($tmp.'/phase7d-active.lock'));
    unlink($tmp.'/run/phase7d-active.lock.recovered');file_put_contents($tmp.'/phase7d-active.lock','unexpected');
    $ok($deny(fn()=>Phase7dRecoveryApply::archiveLease($tmp.'/phase7d-active.lock',$tmp.'/run/phase7d-active.lock.recovered'))&&!file_exists($tmp.'/run/phase7d-active.lock.recovered'));
}finally{if(isset($receipt))$receipt->close();foreach([$tmp.'/run/recovery-cleanup.jsonl',$tmp.'/run/phase7d-active.lock.recovered',$tmp.'/phase7d-active.lock'] as $p)if(is_file($p))unlink($p);rmdir($tmp.'/run');rmdir($tmp);}
if(($argv[1]??'')==='--preflight-boundary'){
    $pipes=[];$proc=proc_open([PHP_BINARY,'-n',__DIR__.'/support/ExecutePhase7dRecovery.php','--execute-authorized-cleanup'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($proc))throw new RuntimeException('Driver-free startup child unavailable');fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($proc);$failure=json_decode($stdout,true);
    $ok($exit===1&&$stderr===''&&($failure['stage']??'')==='identity'); // No PDO driver: must pass argument/evidence gates, then stop before SQL.
}
echo "$checks database-free recovery executor checks passed.\n";

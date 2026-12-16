<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('Two-row recovery assertion');++$n;};
$deny=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){return true;}};
$ok(is_file(__DIR__.'/support/Phase7erRecoveryApply.php'));require_once __DIR__.'/support/Phase7erRecoveryApply.php';
final class ErStatement extends PDOStatement{
    private int $affected=0;
    public function __construct(private ErPdo $db,private string $sql,private array $items=[]){}
    public function execute(?array $params=null):bool{
        if(str_starts_with($this->sql,'DELETE')){
            if(!preg_match('/^DELETE FROM `(residents|registration_email_otps)` WHERE id=\?$/D',$this->sql,$m))throw new RuntimeException('Non-exact delete');
            ++$this->db->deletes;$this->db->deleted[]=[$m[1],$params[0]];
            if($this->db->failDelete===$this->db->deletes)throw new RuntimeException('Delete fault');
            $this->affected=$this->db->zeroAffected?0:(isset($this->db->rows[$m[1]][$params[0]])?1:0);
            if(!$this->db->zeroAffected)unset($this->db->rows[$m[1]][$params[0]]);
        }elseif(str_contains($this->sql,'information_schema.key_column_usage'))$this->items=$this->db->unknownBacklink?[['TABLE_NAME'=>'unowned','COLUMN_NAME'=>'resident_id','REFERENCED_COLUMN_NAME'=>'id']]:[];
        elseif(str_starts_with($this->sql,'SELECT id FROM `unowned`'))$this->items=[['id'=>99]];
        else throw new RuntimeException('Unknown model statement');return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->items[0]??false;}
    public function fetchColumn(int $column=0):mixed{return array_values($this->items[0]??[])[$column]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>reset($r),$this->items):$this->items;}
    public function rowCount():int{return $this->affected;}
}
final class ErPdo extends PDO{
    public array $rows,$saved=[],$deleted=[];public int $deletes=0,$failDelete=0,$rollbacks=0;
    public bool $tx=false,$wrongIdentity=false,$unknownBacklink=false,$zeroAffected=false,$commitFalse=false,$commitThrows=false,$rollbackFalse=false,$postCommitDrift=false;
    public function __construct(array $rows){$this->rows=$rows;}
    public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false{
        if(str_contains($sql,'@@datadir'))$r=[['db'=>$this->wrongIdentity?'wrong':'oroconnect_func_test','port'=>3307,'datadir'=>'C:/Users/USER/Documents/oroconnect_recovery_isolated_3307/data/']];
        elseif(str_contains($sql,'tx_isolation'))$r=[['isolation_level'=>'REPEATABLE-READ']];
        elseif(str_contains($sql,'AS unsafe'))$r=[['unsafe'=>0]];
        elseif(str_contains($sql,'information_schema.tables')){$t=array_keys($this->rows);sort($t);$r=array_map(static fn($v)=>['table_name'=>$v],$t);}
        elseif(preg_match('/SELECT \* FROM `([a-z_]+)`/',$sql,$m))$r=array_values($this->rows[$m[1]]);
        else throw new RuntimeException('Unknown model query');return new ErStatement($this,$sql,$r);
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return new ErStatement($this,$sql);}
    public function beginTransaction():bool{$this->saved=$this->rows;$this->tx=true;return true;}
    public function inTransaction():bool{return $this->tx;}
    public function exec(string $sql):int|false{if(!$this->tx)throw new RuntimeException('Transaction missing');return 0;}
    public function rollBack():bool{++$this->rollbacks;if($this->rollbackFalse)return false;$this->rows=$this->saved;$this->tx=false;return true;}
    public function commit():bool{$this->tx=false;if($this->postCommitDrift)$this->rows['admin_action_audit_logs'][7]['action_type']='changed';if($this->commitThrows)throw new RuntimeException('Lost acknowledgement');return !$this->commitFalse;}
}
$base=array_fill_keys(Phase7dPlan::TABLES,[]);$base['admin_action_audit_logs'][7]=['id'=>7,'action_type'=>'unrelated'];$rows=$base;
$p=Phase7ePlan::scenarios(Phase7erRecoveryApply::RUN);$seed=['id'=>1561,'user_id'=>null,'record_source'=>'admin_entry','masterlist_status'=>'active','verification_status'=>'pending']+$p['b']['candidate'];
$rows['residents'][1561]=$seed;$rows['registration_email_otps'][703]=['id'=>703,'email'=>$p['b']['email'],'verified_at'=>null,'consumed_at'=>null,'attempts'=>0];
foreach([6468=>'registration_submit',6469=>'registration_email'] as $id=>$scope)$rows['rate_limit_events'][$id]=['id'=>$id,'scope'=>$scope,'subject_key'=>$scope==='registration_submit'?'ip:'.hash('sha256','127.0.0.1'):$p['b']['email']];
$rows['notification_logs'][1584]=['id'=>1584,'user_id'=>null,'recipient'=>$p['b']['email'],'type'=>'email','template_type'=>'registration_email_otp','retry_of_id'=>null,'retry_count'=>0];
$ctx=['plan'=>$p,'pending'=>true,'uncertain'=>false,'users'=>[],'seeds'=>['b'=>1561],'seed_hashes'=>['b'=>Phase7dPlan::rowHash($seed)],'challenges'=>['b'=>703],
    'rate_receipts'=>Phase7dPlan::hashes(['rate_limit_events'=>$rows['rate_limit_events']])['rate_limit_events'],'delivery_receipts'=>[1584=>Phase7dPlan::rowHash($rows['notification_logs'][1584])]];
$last=['run'=>Phase7erRecoveryApply::RUN,'stage'=>'http_started','pending'=>'b_verify','context'=>$ctx,'baseline'=>Phase7dPlan::hashes($base),'last'=>Phase7dPlan::hashes($rows),'files'=>[],'images'=>[]];
$previous=$last;$previous['stage']='http_confirmed';$previous['pending']='';$previous['context']['pending']=false;$e=['last'=>$last,'previous'=>$previous];
$events=[];$record=static function(string $stage,array $facts=[])use(&$events):void{$events[]=$stage;};$verify=static function():void{};
$db=new ErPdo($rows);$r=Phase7erRecoveryApply::database($db,$e,$verify,$record);
$ok($db->deleted===[['residents',1561],['registration_email_otps',703]]);$ok($r['database_cleanup_verified']===true);
$ok($db->rows['residents']===[]&&$db->rows['registration_email_otps']===[]);
$ok($db->rows['rate_limit_events']===$rows['rate_limit_events']&&$db->rows['notification_logs']===$rows['notification_logs']&&$db->rows['admin_action_audit_logs']===$base['admin_action_audit_logs']);
$count=$db->deletes;$ok($deny(fn()=>Phase7erRecoveryApply::database($db,$e,$verify,$record))&&$db->deletes===$count);
foreach(['wrongIdentity','unknownBacklink','zeroAffected','failDelete','commitFalse','commitThrows','rollbackFalse','postCommitDrift'] as $fault){
    $db=new ErPdo($rows);$db->$fault=$fault==='failDelete'?2:true;if($fault==='rollbackFalse')$db->failDelete=2;$events=[];
    $ok($deny(fn()=>Phase7erRecoveryApply::database($db,$e,$verify,$record)));
    if(in_array($fault,['commitFalse','commitThrows','postCommitDrift'],true))$ok($db->rollbacks===0&&in_array('database_outcome_uncertain',$events,true));
    elseif($fault==='rollbackFalse')$ok(in_array('rollback_uncertain',$events,true));else $ok($db->rows===$rows);
}
$db=new ErPdo($rows);$ok($deny(fn()=>Phase7erRecoveryApply::database($db,$e,static function():void{throw new RuntimeException('Metadata/files changed');},$record))&&$db->deletes===0);
$db=new ErPdo($rows);$ok($deny(fn()=>Phase7erRecoveryApply::database($db,$e,$verify,static function($stage):void{if($stage==='before_delete')throw new RuntimeException('Receipt write failed');}))&&$db->deletes===0);
$bad=$rows;$bad['admin_action_audit_logs'][7]['action_type']='altered';$ok($deny(fn()=>Phase7erRecoveryApply::assess($e,$bad)));
$bad=$e;unset($bad['last']['context']['challenges']['b']);$ok($deny(fn()=>Phase7erRecoveryApply::assess($bad,$rows)));
$bad=$e;$bad['previous']['last']['users'][99]='forged';$ok($deny(fn()=>Phase7erRecoveryApply::assess($bad,$rows)));
$ok($deny(fn()=>Phase7erRecoveryApply::decodePinned("{}\n",'{}')));
$tmp=sys_get_temp_dir().'/phase7er_apply_'.bin2hex(random_bytes(8));mkdir($tmp,0700);mkdir($tmp.'/run');$lease=null;$receipt=null;
$source=$tmp.'/phase7d-active.lock';$archive=$tmp.'/run/phase7d-active.lock.recovered';
$check=static function()use(&$lease):void{rewind($lease);if(stream_get_contents($lease)!==Phase7erRecoveryApply::RUN)FixtureDatabaseState::refuse();};
try{
    $receipt=new Phase7dRecoveryReceipt($tmp.'/run/phase7er-recovery.jsonl');$receipt->append('prepared',['run'=>Phase7erRecoveryApply::RUN]);
    $ok($deny(fn()=>new Phase7dRecoveryReceipt($tmp.'/run/phase7er-recovery.jsonl')));$receipt->close();$receipt=null;
    $lease=fopen($source,'x+b');fwrite($lease,Phase7erRecoveryApply::RUN);Phase7dRecoveryApply::sync($lease);flock($lease,LOCK_EX|LOCK_NB);
    $sha=Phase7erRecoveryApply::archiveLease($source,$archive,$lease,$check);
    $ok($lease===null&&!file_exists($source)&&$sha===hash('sha256',Phase7erRecoveryApply::RUN));
    $ok(file_get_contents($archive)===Phase7erRecoveryApply::RUN);
    $lease=fopen($source,'x+b');fwrite($lease,Phase7erRecoveryApply::RUN);Phase7dRecoveryApply::sync($lease);flock($lease,LOCK_EX|LOCK_NB);
    $ok($deny(fn()=>Phase7erRecoveryApply::archiveLease($source,$archive,$lease,$check))&&is_file($source));
    flock($lease,LOCK_UN);fclose($lease);$lease=null;unlink($archive);file_put_contents($source,'wrong');$lease=fopen($source,'rb');flock($lease,LOCK_EX|LOCK_NB);
    $ok($deny(fn()=>Phase7erRecoveryApply::archiveLease($source,$archive,$lease,$check))&&!file_exists($archive));
}finally{
    if($receipt)$receipt->close();if(is_resource($lease)){flock($lease,LOCK_UN);fclose($lease);}
    foreach([$tmp.'/run/phase7er-recovery.jsonl',$archive,$source] as $p)if(is_file($p))unlink($p);rmdir($tmp.'/run');rmdir($tmp);
}
if(($argv[1]??'')==='--private-evidence'){
    $actual=Phase7erRecoveryApply::loadPinned('C:/xampp/apache/oroconnect-local-approval/phase7e-'.Phase7erRecoveryApply::RUN);
    $ok(Phase7dRecoveryApply::digest(Phase7erRecoveryApply::expected($actual))===Phase7erRecoveryApply::AFTER);
    $ok($actual['last']['context']['seeds']===['b'=>1561]&&$actual['last']['context']['challenges']===['b'=>703]&&$actual['last']['pending']==='b_verify');
}
echo "$n database-free exact two-row recovery checks passed.\n";

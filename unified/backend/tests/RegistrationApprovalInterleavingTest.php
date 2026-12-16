<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../services/RegistrationMasterlistLock.php';
require_once __DIR__.'/../services/VerificationService.php';

final class ApprovalRaceStore { public array $locks=[];public array $rowLocks=[];public array $rows=[]; }
final class ApprovalRaceStatement extends PDOStatement {
    private array $rows=[];private int $affected=0;
    public function __construct(private ApprovalRacePdo $pdo,private string $sql){}
    public function execute(?array $params=null):bool{[$this->rows,$this->affected]=$this->pdo->run($this->sql,$params??[]);return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return array_shift($this->rows)??false;}
    public function fetchColumn(int $column=0):mixed{$row=array_shift($this->rows);return $row===null?false:array_values($row)[$column];}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function rowCount():int{return $this->affected;}
}
final class ApprovalRacePdo extends PDO {
    private bool $transaction=false;private array $pending=[];
    public function __construct(private ApprovalRaceStore $store,private string $connection){}
    public function getAttribute(int $attribute):mixed{return match($attribute){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_PERSISTENT=>false,default=>throw new LogicException('UNEXPECTED_MODEL_ATTRIBUTE')};}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return new ApprovalRaceStatement($this,$sql);}
    public function query(string $sql,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$s=$this->prepare($sql);$s->execute();return $s;}
    public function activate(int $id):bool{
        if(isset($this->store->rowLocks[$id]) && $this->store->rowLocks[$id]!==$this->connection)return false;
        $this->store->rows[$id]['masterlist_status']='active';return true;
    }
    public function beginTransaction():bool{$this->transaction=true;return true;}
    public function inTransaction():bool{return $this->transaction;}
    public function commit():bool{foreach($this->pending as $id=>$row)$this->store->rows[$id]=$row;$this->finish();return true;}
    public function rollBack():bool{$this->finish();return true;}
    private function finish():void{$this->pending=[];$this->transaction=false;foreach($this->store->rowLocks as $id=>$owner)if($owner===$this->connection)unset($this->store->rowLocks[$id]);}
    public function run(string $sql,array $p):array{
        if($sql==='SELECT DATABASE()')return [[['database'=>'synthetic']],0];
        // This historical fixture models legacy residents, never a new intake.
        if($sql==='SELECT id FROM registration_intakes WHERE user_id=? LIMIT 1')return [[],0];
        if(str_contains($sql,'WHERE first_name') && str_contains($sql,'FOR UPDATE')){
            $rows=[];foreach($this->store->rows as $id=>$row){
                // Model SQL eligibility: an active predicate would omit the
                // inactive namesake and let its concurrent activation through.
                if(str_contains($sql,"masterlist_status = 'active'") && $row['masterlist_status']!=='active')continue;
                if(($this->store->rowLocks[$id]??$this->connection)!==$this->connection)throw new RuntimeException('Synthetic row lock conflict.');
                $this->store->rowLocks[$id]=$this->connection;$rows[]=$row;
            }
            return [$rows,0];
        }
        if(str_contains($sql,'GET_LOCK')){
            $name=$p[':name']??$p[0];$owner=$this->store->locks[$name]??$this->connection;
            if($owner!==$this->connection)return [[['ok'=>0]],0];
            $this->store->locks[$name]=$this->connection;return [[['ok'=>1]],0];
        }
        if(str_contains($sql,'RELEASE_LOCK')){
            $name=$p[':name']??$p[0];if(($this->store->locks[$name]??null)!==$this->connection)return [[['ok'=>0]],0];
            unset($this->store->locks[$name]);return [[['ok'=>1]],0];
        }
        if(str_contains($sql,'FROM residents WHERE id')){
            $id=$p[':id'];if(($this->store->rowLocks[$id]??$this->connection)!==$this->connection)throw new RuntimeException('Synthetic row lock conflict.');
            $this->store->rowLocks[$id]=$this->connection;return [[($this->pending[$id]??$this->store->rows[$id])],0];
        }
        if(str_contains($sql,'FROM residents WHERE user_id'))return [array_values(array_filter($this->store->rows,static fn($r)=>$r['user_id']===$p[':user_id'])),0];
        if(str_starts_with($sql,'UPDATE residents')){
            $id=$p[':id'];$row=$this->pending[$id]??$this->store->rows[$id];
            if($row['user_id']!==null)return [[],0];$row['user_id']=$p[':user_id'];$this->pending[$id]=$row;return [[],1];
        }
        throw new RuntimeException('Unexpected race-model SQL.');
    }
}
$store=new ApprovalRaceStore();$names=['first_name'=>'Synthetic','middle_name'=>'','last_name'=>'Race','suffix'=>null];
$original=$names+['id'=>1,'user_id'=>null,'masterlist_status'=>'active','record_source'=>'admin_entry'];$store->rows=[1=>$original];
$a=new ApprovalRacePdo($store,'A');$b=new ApprovalRacePdo($store,'B');$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;};
$held=RegistrationMasterlistLock::acquire($a,'synthetic',$names);
$blocked=false;try{RegistrationMasterlistLock::acquire($b,'synthetic',$names);}catch(RuntimeException){$blocked=true;}
$check($blocked && !$b->inTransaction(),'waiter has not started a stale snapshot');
$a->beginTransaction();VerificationService::linkMasterlistResident($a,101,1);
$check($store->rows[1]['user_id']===null,'uncommitted link invisible');
$b->beginTransaction();$blocked=false;try{VerificationService::linkMasterlistResident($b,102,1);}catch(RuntimeException){$blocked=true;}finally{$b->rollBack();}
$check($blocked,'row lock prevents bypass');
$a->commit();RegistrationMasterlistLock::release($a,$held);
$held=RegistrationMasterlistLock::acquire($b,'synthetic',$names);$b->beginTransaction();
$check(ResidentMatchingService::classifyCandidates($names,array_values($store->rows))['classification']==='already_linked','waiter classifies current committed link for manual review');
$blocked=false;try{VerificationService::linkMasterlistResident($b,102,1);}catch(RuntimeException){$blocked=true;}
$check($blocked && $store->rows[1]['user_id']===101,'second account cannot overwrite');
$b->rollBack();RegistrationMasterlistLock::release($b,$held);
$check($store->locks===[] && $store->rowLocks===[],'all modeled locks released');
$store->rows=[1=>$original];$a->beginTransaction();VerificationService::linkMasterlistResident($a,101,1);$a->rollBack();
$b->beginTransaction();VerificationService::linkMasterlistResident($b,102,1);$b->commit();
$check($store->rows[1]['user_id']===102,'rollback permits a fresh competing claim');
$store->rows=[1=>$original,2=>array_replace($original,['id'=>2,'masterlist_status'=>'inactive'])];
$a->beginTransaction();$match=ResidentMatchingService::classifyForRegistration($a,$names);
$check($match['classification']==='possible_match','current read initially finds one active candidate');
$check(!$b->activate(2),'inactive exact namesake cannot activate during registration');$a->rollBack();
$check($b->activate(2),'activation proceeds after transaction releases locks');
$a->beginTransaction();$match=ResidentMatchingService::classifyForRegistration($a,$names);$a->rollBack();
$check($match['classification']==='ambiguous_match','subsequent registration observes both active namesakes');
try{ResidentMatchingService::classifyForRegistration($a,$names);throw new RuntimeException('Matching accepted without transaction.');}
catch(LogicException){$check(true,'current matching read requires a transaction');}
echo "$checks deterministic competing-connection checks passed; MariaDB scheduling remains untested.\n";

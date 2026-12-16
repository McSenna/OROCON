<?php
declare(strict_types=1);
// Execute the actual CLI constraint branch with transaction/exception doubles.
// No PDO constructor, native database driver, SQL execution or provider calls.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
final class NativeConstraintStatement extends PDOStatement {
    public function __construct(private NativeConstraintPdo $db,private string $sql){}
    public function execute(?array $params=null):bool {
        $this->db->executed[]=['sql'=>$this->sql,'parameter_count'=>count($params??[])];
        if(str_starts_with($this->sql,'SELECT'))return true;
        $index=++$this->db->mutation;
        $fault=$this->db->faults[$index]??null;
        if($fault==='success')return true;
        if($fault==='runtime')throw new RuntimeException('FICTIONAL_UNEXPECTED');
        [$state,$number]=is_array($fault)?$fault:match($index){1,3=>['45000',1644],2=>['23000',1452],4=>['23000',1062]};
        $e=new PDOException('FICTIONAL_PRIVATE_MESSAGE');$e->errorInfo=[$state,$number,'FICTIONAL_PRIVATE_MESSAGE'];
        $property=new ReflectionProperty(Exception::class,'code');$property->setValue($e,$state);throw $e;
    }
    public function fetchColumn(int $column=0):mixed{return str_contains($this->sql,'COUNT(*)')?$this->db->collision:7;}
}
final class NativeConstraintPdo extends PDO {
    public array $executed=[],$faults=[];
    public int $mutation=0,$begun=0,$rolledBack=0,$collision=0;
    private bool $active=false;
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new NativeConstraintStatement($this,$query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{return new NativeConstraintStatement($this,$query);}
    public function beginTransaction():bool{if($this->active)throw new LogicException('NESTED_TRANSACTION');$this->begun++;$this->active=true;return true;}
    public function inTransaction():bool{return $this->active;}
    public function rollBack():bool{if(!$this->active)throw new LogicException('NO_TRANSACTION');$this->rolledBack++;$this->active=false;return true;}
}
$source=file_get_contents(__DIR__.'/../../tools/registration-native.php');
$start=strpos($source,"    if(\$mode==='schema-constraints'){");$end=strpos($source,"    if(\$mode==='retention'){",$start);
if($start===false||$end===false)throw new RuntimeException('NATIVE_BRANCH_NOT_FOUND');
$branch=substr($source,$start,$end-$start);
// Replace only the terminal serialization/exit, retaining every validation step.
$terminal="echo json_encode(['status'=>'PASS','checks'=>\$checks]),PHP_EOL;exit;";
if(substr_count($branch,$terminal)!==1)throw new RuntimeException('NATIVE_BRANCH_TERMINAL_CHANGED');
$branch=str_replace($terminal,"return ['status'=>'PASS','checks'=>\$checks];",$branch);
$run=static function(NativeConstraintPdo $db)use($branch):array{$mode='schema-constraints';$id=str_repeat('a',32);return eval($branch);};
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('CONSTRAINT_TEST_FAILED: '.$label);$checks++;};
$db=new NativeConstraintPdo();$result=$run($db);
$check($result===['status'=>'PASS','checks'=>['actual account association immutability','actual foreign-key rejection','actual sealed revision immutability','actual duplicate submission-key rejection']],'four distinct checks');
$check($db->begun===4&&$db->rolledBack===4&&!$db->inTransaction(),'every negative mutation rolled back');
$check($db->mutation===4,'four separate mutations');
$sql=array_column($db->executed,'sql');
$check(str_starts_with($sql[2],'INSERT INTO registration_intake_operations')&&str_contains($sql[2],"NULL,'native_fk_probe'"),'FK probe avoids association UPDATE trigger');
$check(!str_contains(json_encode($result),'PRIVATE'),'success never exposes database messages');
$migration=file_get_contents(__DIR__.'/../migrations/20261129_registration_intake_a2.sql');
$association=substr($migration,strpos($migration,'CREATE TRIGGER ri_case_association'),1300);
$check(str_contains($association,"SIGNAL SQLSTATE '45000'")&&str_contains($association,'INTAKE_ACCOUNT_ASSOCIATION_IMMUTABLE'),'source trigger confirms R7 precedence');
$check(str_contains($migration,'fk_rio_intake FOREIGN KEY (intake_id) REFERENCES registration_intakes(id)'),'separate parent FK exists');
$check(!preg_match('/CREATE TRIGGER\s+\w+\s+BEFORE INSERT ON registration_intake_operations/i',$migration),'probe insert has no competing trigger');
foreach([1,2,3,4]as $position){
    foreach([['HY000',999],['45000',999],['23000',1062],'success','runtime']as $fault){
        // Correct FK and duplicate errors must not be confused with each other.
        if($position===4&&$fault===['23000',1062])$fault=['23000',1452];
        $db=new NativeConstraintPdo();$db->faults[$position]=$fault;$caught=null;
        try{$run($db);}catch(Throwable $e){$caught=$e;}
        $check($caught!==null,'unexpected success/error rejected');
        $check($db->rolledBack===$position&&!$db->inTransaction(),'failure rollback remains complete');
        $check($db->mutation===$position,'failure never continues to later mutations');
    }
}
$db=new NativeConstraintPdo();$db->collision=1;$caught=null;
try{$run($db);}catch(Throwable $e){$caught=$e;}
$check($caught instanceof RuntimeException&&$caught->getMessage()==='NATIVE_CONSTRAINT_FIXTURE_COLLISION','nonexistent-parent fixture required');
$check($db->mutation===1&&$db->rolledBack===1&&!$db->inTransaction(),'fixture collision prevents FK mutation');
$sealed=file_get_contents(__DIR__.'/../../docs/verification/linux-native-pressure-evidence-20261208-r7/source/tools/registration-native.php');
$oldStart=strpos($sealed,"    if(\$mode==='schema-constraints'){");$oldEnd=strpos($sealed,"    if(\$mode==='retention'){",$oldStart);
$oldBranch=str_replace($terminal,"return ['status'=>'PASS','checks'=>\$checks];",substr($sealed,$oldStart,$oldEnd-$oldStart));
$db=new NativeConstraintPdo();$caught=null;
$runOld=static function(NativeConstraintPdo $db)use($oldBranch):array{$mode='schema-constraints';$id=str_repeat('a',32);return eval($oldBranch);};
try{$runOld($db);}catch(Throwable $e){$caught=$e;}
$check($caught instanceof PDOException&&(string)$caught->getCode()==='45000','sealed R7 first mutation reproduces observed exception');
$check($db->mutation===1&&$db->rolledBack===1,'sealed R7 reproduction stops at first association guard');
echo json_encode(['status'=>'PASS','checks'=>$checks,'database_connections'=>0,'database_driver'=>false,'native_sql_enforcement'=>'NOT_TESTED','production_operations'=>0]),PHP_EOL;

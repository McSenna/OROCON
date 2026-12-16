<?php
declare(strict_types=1);
require_once __DIR__.'/../config/UnifiedDevelopment.php';

// Connection protocol doubles only. No PDO constructor/native connection or SQL
// execution. The final private runtime check must exercise the real MariaDB SET.
final class ConnectionMetadataStatement extends PDOStatement
{
    public function __construct(private readonly array $row){}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->row;}
}
final class ConnectionAdmissionPdo extends PDO
{
    public array $operations=[];
    public bool $rejectSession=false;
    public function __construct(public array $metadata){}
    public function exec(string $statement):int|false
    {
        $this->operations[]=$statement;
        if($this->rejectSession)throw new PDOException('FICTIONAL_SESSION_ADMISSION_FAILURE');
        return 0;
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false
    {
        $this->operations[]=$query;
        return new ConnectionMetadataStatement($this->metadata);
    }
}
$checks=0;
$check=static function(bool $ok)use(&$checks):void{++$checks;if(!$ok)throw new RuntimeException('CONNECTION_ADMISSION_TEST_FAILED');};
$deny=static function(Closure $work)use($check):void{try{$work();}catch(RuntimeException){$check(true);return;}$check(false);};
$dir=realpath(__DIR__);
$c=['db_name'=>'oro_live_v2','db_port'=>3306,'db_user'=>'oro_live_svc','private_datadir'=>$dir];
$v=['db'=>'oro_live_v2','port'=>3306,'account'=>'oro_live_svc@127.0.0.1','datadir'=>$dir,'fk'=>1,'ck'=>1,
    'mode'=>'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION,STRICT_ALL_TABLES'];
$p=new ConnectionAdmissionPdo($v);
UnifiedDevelopment::initializeDatabase($p,$c);
$check(count($p->operations)===3);
$check(str_starts_with($p->operations[0],'SET SESSION sql_mode='));
$check(str_contains($p->operations[0],'@@SESSION.sql_mode')); // Retains existing modes.
$check(str_starts_with($p->operations[1],'SELECT DATABASE()'));
$check($p->operations[2]==="SET SESSION time_zone = '+00:00'");
foreach(['fk'=>0,'ck'=>0,'db'=>'oroconnect_db','account'=>'root@localhost','port'=>33939,'datadir'=>'/FICTIONAL/ABSENT/DATADIR',
    'mode'=>'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION']as $key=>$wrong){
    $bad=new ConnectionAdmissionPdo(array_replace($v,[$key=>$wrong]));
    $deny(fn()=>UnifiedDevelopment::initializeDatabase($bad,$c));
    $check(count($bad->operations)===2); // Refusal precedes timezone/application work.
}
$p=new ConnectionAdmissionPdo($v);$p->rejectSession=true;
$deny(fn()=>UnifiedDevelopment::initializeDatabase($p,$c));
$check(count($p->operations)===1);
foreach($p->operations as $sql)$check(!preg_match('/\b(?:GLOBAL|GRANT|UPDATE|INSERT|DELETE|ALTER)\b/i',$sql));
echo json_encode(['status'=>'PASS','checks'=>$checks,'native_database_connections'=>0,'native_sql_mode_change_verified'=>false,
    'session_initialization_protocol_only'=>true,'production_configuration_changed'=>false],JSON_THROW_ON_ERROR),PHP_EOL;

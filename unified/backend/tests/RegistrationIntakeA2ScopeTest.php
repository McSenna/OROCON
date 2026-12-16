<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/RegistrationIntakeA2Scope.php';
final class A2ScopeStatement extends PDOStatement
{
    public function __construct(private array $row){}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->row;}
}
final class A2ScopePdo extends PDO
{
    public function __construct(private array $row){}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{return new A2ScopeStatement($this->row);}
}
$base=['db'=>'oroconnect_module01a_a2_test','port'=>33929,
    'datadir'=>str_replace('\\','/',(string)realpath(__DIR__.'/../../.codex-tmp/module01a-a2-20261129-r1')).'/data/',
    'hostname'=>gethostname(),'version'=>'10.4.32-MariaDB','account'=>'oro_a2_test@127.0.0.1','fk'=>1,'ck'=>1,'mode'=>'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'];
$checks=0;$failed=0;
try{RegistrationIntakeA2Scope::verify(new A2ScopePdo($base));$checks++;}catch(Throwable){$failed++;}
foreach(['db'=>['oroconnect_db','oroconnect_func_test','oroconnect_e2e_test',''],
    'port'=>[3306,3307,0],'datadir'=>['C:/xampp/mysql/data/','C:/other/'],
    'hostname'=>['srv2145834','remote'],'version'=>['8.0-MySQL','10.1-MariaDB'],
    'account'=>['root@localhost','oro_a2_test@%'],'fk'=>[0],'ck'=>[0],'mode'=>['','STRICT_TRANS_TABLES']] as $key=>$badValues) {
    foreach($badValues as $bad){++$checks;try{RegistrationIntakeA2Scope::verify(new A2ScopePdo(array_replace($base,[$key=>$bad])));$failed++;}catch(RuntimeException $e){if($e->getMessage()!=='A2_LAB_IDENTITY_REFUSED')$failed++;}}
}
echo "$checks A2 fail-closed lab-scope checks; $failed failures; no connections opened.\n";exit($failed?1:0);

<?php
declare(strict_types=1);
require_once __DIR__.'/../services/DocumentFinanceService.php';
if(PDO::getAvailableDrivers()!==[])throw new RuntimeException('No PDO drivers permitted in this suite.');
final class FinanceGuardPdo extends PDO {
    public bool $active=false,$begin=true,$commit=true,$rollback=true,$lose=false;
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{if($this->begin)$this->active=true;return $this->begin;}
    public function commit():bool{if($this->lose){$this->active=false;throw new RuntimeException('lost acknowledgement');}if($this->commit)$this->active=false;return $this->commit;}
    public function rollBack():bool{if($this->rollback)$this->active=false;return $this->rollback;}
}
$m=new ReflectionMethod(DocumentFinanceService::class,'transaction');$checks=0;
$check=function($v)use(&$checks){$checks++;if(!$v)throw new RuntimeException('Guard assertion failed.');};
$db=new FinanceGuardPdo();$db->begin=false;$ran=false;
try{$m->invoke(new DocumentFinanceService($db),function()use(&$ran){$ran=true;return [];});}catch(RuntimeException){}
$check(!$ran&&!$db->active);
$db=new FinanceGuardPdo();$db->commit=false;
try{$m->invoke(new DocumentFinanceService($db),fn()=>[]);$check(false);}catch(RuntimeException $e){$check(str_contains($e->getMessage(),'commit'));}
$check(!$db->active);
$db=new FinanceGuardPdo();$db->commit=false;$db->rollback=false;
try{$m->invoke(new DocumentFinanceService($db),fn()=>[]);$check(false);}catch(RuntimeException $e){$check(str_contains($e->getMessage(),'rollback'));}
$check($db->active);
$db=new FinanceGuardPdo();$db->lose=true;
try{$m->invoke(new DocumentFinanceService($db),fn()=>[]);$check(false);}catch(RuntimeException $e){$check(str_contains($e->getMessage(),'reconciliation'));}
echo json_encode(['status'=>'PASS','checks'=>$checks,'database_connections'=>0]),PHP_EOL;

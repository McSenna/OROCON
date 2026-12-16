<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../helpers/credential_version.php';
/** Inert transport: exercises actual credential proof logic, never an account DB. */
final class LegacyEpochStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private LegacyEpochPdo $db,private string $sql){}
    public function execute(?array $params=null):bool
    {
        if(str_contains($this->sql,'information_schema.columns'))$this->rows=[['count'=>1]];
        elseif($this->sql==='SELECT auth_version FROM users WHERE id=?'){
            $id=$params[0]??null;$this->rows=isset($this->db->accounts[$id])?[['auth_version'=>$this->db->accounts[$id]['auth_version']]]:[];
        }else throw new RuntimeException('UNEXPECTED_LEGACY_EPOCH_QUERY');
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return array_shift($this->rows)??false;}
    public function fetchColumn(int $column=0):mixed{$v=$this->fetch();return is_array($v)?array_values($v)[$column]:false;}
}
final class LegacyEpochPdo extends PDO
{
    public array $accounts=[1=>['role'=>'resident','auth_version'=>'0','verification_status'=>'verified'],
        2=>['role'=>'admin','auth_version'=>'0','verification_status'=>'verified'],
        3=>['role'=>'resident','auth_version'=>'0','verification_status'=>'pending']];
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new LegacyEpochStatement($this,$query);}
}
$checks=0;$check=static function(bool $v)use(&$checks):void{++$checks;if(!$v)throw new RuntimeException('LEGACY_AUTH_COMPATIBILITY_FAILED');};
$db=new LegacyEpochPdo();$before=$db->accounts;
foreach([0,'0',1,'1',CredentialVersion::MAX]as $v)$check(CredentialVersion::normalize($v)!==null);
foreach([null,false,true,0.0,-1,'-1','00','01','0e0',' 0','0 ','18446744073709551616']as $v){
    $check(CredentialVersion::normalize($v)===null);$check(!CredentialVersion::current($db,1,$v));
}
foreach([1,2,3]as $id){
    $check(CredentialVersion::current($db,$id,'0'));
    $check(CredentialVersion::current($db,$id,0));
    $check(!CredentialVersion::current($db,$id,'1'));
}
$check($db->accounts===$before); // Checking a proof cannot activate or rewrite an account.
$proof='0';$db->accounts[1]['auth_version']='1';
$check(!CredentialVersion::current($db,1,$proof));$check($proof==='0');
$check(CredentialVersion::current($db,1,'1'));
$check(!CredentialVersion::current($db,99,'0'));
$check(!CredentialVersion::equal(null,'0'));$check(!CredentialVersion::equal('0','1'));
$check(CredentialVersion::equal(0,'0'));
$db->accounts[2]['auth_version']=CredentialVersion::MAX;
$check(CredentialVersion::current($db,2,CredentialVersion::MAX));
$check(!CredentialVersion::current($db,2,'18446744073709551614'));
$check($db->accounts[2]['role']==='admin'&&$db->accounts[3]['verification_status']==='pending');
echo json_encode(['status'=>'PASS','checks'=>$checks,'legacy_zero_supported'=>true,'stale_and_missing_proofs_rejected'=>true,
    'database_connections'=>0,'production_accounts_modified'=>0,'authentication_helper_changed'=>false]),PHP_EOL;

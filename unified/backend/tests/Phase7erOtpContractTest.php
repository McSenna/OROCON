<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
require_once __DIR__.'/../services/RegistrationEmailOtpService.php';
// Driver-free execution of the unchanged service; all state lives in this array.
final class E7rOtpStatement extends PDOStatement{
    private mixed $result=false;private int $affected=0;
    public function __construct(private E7rOtpPdo $db,private string $sql){}
    public function execute(?array $params=null):bool{
        if(str_starts_with($this->sql,'SELECT')){
            if(!str_contains($this->sql,'FOR UPDATE')||!str_contains($this->sql,'consumed_at IS NULL')
                ||!is_string($params[':id'])||$params[':id']!=='1'||$params[':email']!=='contract@example.invalid')throw new RuntimeException('Model query contract');
            $r=$this->db->row;
            $this->result=$r['consumed_at']!==null?false:$r;
            if(str_contains($this->sql,'verified_at IS NOT NULL')&&($r['verified_at']===null||$r['fresh']!==1))$this->result=false;
        }elseif(str_contains($this->sql,'SET verified_at = COALESCE')){
            if($this->db->row['verified_at']===null)$this->db->row['verified_at']='original-verification-time';
            ++$this->db->writes;$this->affected=1;
        }elseif(str_contains($this->sql,'SET consumed_at = CURRENT_TIMESTAMP')&&str_contains($this->sql,'consumed_at IS NULL LIMIT 1')){
            $this->affected=$this->db->row['consumed_at']===null?1:0;
            if($this->affected)$this->db->row['consumed_at']='consumed-once';++$this->db->writes;
        }else throw new RuntimeException('Unexpected model write');
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->result;}
    public function rowCount():int{return $this->affected;}
}
final class E7rOtpPdo extends PDO{
    public array $row;public int $queries=0,$writes=0;public bool $tx=true;
    public function __construct(string $otp,string $attempt){$this->row=['id'=>1,'otp_hash'=>'oc04:'.hash('sha256',$attempt).':'.password_hash(hash_hmac('sha256',$otp,$attempt),PASSWORD_DEFAULT),
        'fresh'=>1,'expires_at'=>'model-only','attempts'=>0,'verified_at'=>null,'consumed_at'=>null];}
    public function inTransaction():bool{return $this->tx;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{++$this->queries;return new E7rOtpStatement($this,$query);}
}
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('OTP contract assertion');++$n;};
$deny=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException|LogicException $e){return true;}};
$valid=new ReflectionMethod(RegistrationEmailOtpService::class,'validBinding');
$binding=['registration_challenge_id'=>'1','registration_attempt_id'=>str_repeat('a',64)];
$ok($valid->invoke(null,$binding)===true);
$ok($valid->invoke(null,json_decode(json_encode($binding,JSON_THROW_ON_ERROR),true))===true);
$large=$binding;$large['registration_challenge_id']='9007199254740993';$ok($valid->invoke(null,$large)===true);
foreach([1,1.0,null,true,'01','1 ','1e3','',"1\n","1\r\n","1\u{2028}"] as $id){$b=$binding;$b['registration_challenge_id']=$id;$ok($valid->invoke(null,$b)===false);}
foreach([null,1,'invalid',str_repeat('A',64),str_repeat('a',64)."\n",str_repeat('a',64)."\u{2028}"] as $attempt){$b=$binding;$b['registration_attempt_id']=$attempt;$ok($valid->invoke(null,$b)===false);}
$otp='123456';$pdo=new E7rOtpPdo($otp,$binding['registration_attempt_id']);
$numeric=$binding;$numeric['registration_challenge_id']=1;
$r=RegistrationEmailOtpService::verifyOtp($pdo,'contract@example.invalid',$otp,$numeric);
$ok($r['ok']===false&&$r['status']===422);$ok($pdo->queries===0&&$pdo->writes===0);
$ok($deny(fn()=>RegistrationEmailOtpService::consumeVerified($pdo,'contract@example.invalid',$numeric)));
$ok($pdo->queries===0&&$pdo->writes===0);
$ok($deny(fn()=>RegistrationEmailOtpService::consumeVerified($pdo,'contract@example.invalid',$binding)));$ok($pdo->writes===0);
$r=RegistrationEmailOtpService::verifyOtp($pdo,'contract@example.invalid',$otp,$binding);$ok($r['ok']===true);
$first=$pdo->row['verified_at'];$ok($first!==null&&$pdo->row['consumed_at']===null);
$r=RegistrationEmailOtpService::verifyOtp($pdo,'contract@example.invalid',$otp,$binding);$ok($r['ok']===true&&$pdo->row['verified_at']===$first);
RegistrationEmailOtpService::consumeVerified($pdo,'contract@example.invalid',$binding);$ok($pdo->row['consumed_at']!==null);
$before=$pdo->row;$writes=$pdo->writes;
$r=RegistrationEmailOtpService::verifyOtp($pdo,'contract@example.invalid',$otp,$binding);$ok($r['ok']===false&&$r['status']===422);
$ok($deny(fn()=>RegistrationEmailOtpService::consumeVerified($pdo,'contract@example.invalid',$binding)));
$ok($pdo->row===$before&&$pdo->writes===$writes);
$pdo->tx=false;$queries=$pdo->queries;$ok($deny(fn()=>RegistrationEmailOtpService::verifyOtp($pdo,'contract@example.invalid',$otp,$binding)));
$ok($deny(fn()=>RegistrationEmailOtpService::consumeVerified($pdo,'contract@example.invalid',$binding)));$ok($queries===$pdo->queries);
echo "$n database-free production OTP contract/replay checks passed.\n";

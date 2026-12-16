<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])throw new RuntimeException('Run this inert model with CLI php -n and no PDO drivers.');
require_once __DIR__.'/../services/PasswordRecoveryService.php';

final class RecoveryMemoryStatement extends PDOStatement
{
    private array $rows=[];private int $affected=0;
    public function __construct(private RecoveryMemoryPdo $db,private string $sql){}
    public function execute(?array $params=null):bool{$this->rows=$this->db->run($this->sql,$params??[],$this->affected);return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return array_shift($this->rows)??false;}
    public function fetchColumn(int $column=0):mixed{$row=$this->fetch(PDO::FETCH_NUM);if(!is_array($row))return false;$values=array_values($row);return array_key_exists($column,$values)?$values[$column]:false;}
    public function rowCount():int{return $this->affected;}
}

final class RecoveryMemoryPdo extends PDO
{
    public array $user;public array $challenge;public array $adminOtps=[];public array $audit=[];public int $rollbacks=0;public bool $knownAccount=true;public int $emailEventCount=0;public int $ipEventCount=0;
    public bool $schemaAvailable=true;public bool $failAudit=false;public ?int $cooldownSeconds=null;public int $begins=0;
    private bool $tx=false;private array $snapshot=[];
    public function __construct(public bool $commitAck=true,public bool $failUserUpdate=false,string $role='resident'){
        $this->user=['id'=>44,'role'=>$role,'auth_version'=>'0','password'=>password_hash('old-password',PASSWORD_DEFAULT)];
        $token='c'.str_repeat('d',63);
        $this->challenge=['id'=>str_repeat('a',32),'user_id'=>44,'reset_token_hash'=>hash('sha256',$token),'verified_at'=>'2026-10-23 10:00:00','consumed_at'=>null,'token_unexpired'=>'1'];
        $this->adminOtps=[['user_id'=>44,'used_at'=>null]];
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new RecoveryMemoryStatement($this,$query);}
    public function beginTransaction():bool{$this->begins++;$this->snapshot=[$this->user,$this->challenge,$this->adminOtps,$this->audit];$this->tx=true;return true;}
    public function commit():bool{$this->tx=false;return $this->commitAck;}
    public function rollBack():bool{$this->rollbacks++;[$this->user,$this->challenge,$this->adminOtps,$this->audit]=$this->snapshot;$this->tx=false;return true;}
    public function inTransaction():bool{return $this->tx;}
    public function run(string $sql,array $p,int &$affected):array{
        $affected=0;
        if(str_contains($sql,'information_schema.columns'))return [['count'=>(int)$this->schemaAvailable]];
        if(str_contains($sql,'GET_LOCK')||str_contains($sql,'RELEASE_LOCK'))return [[array_values($p)[0]??1=>1]];
        if(str_contains($sql,'TIMESTAMPDIFF(SECOND,MAX(created_at)'))return [['elapsed'=>$this->cooldownSeconds]];
        if(str_contains($sql,"scope='password_reset_email'"))return [['count'=>$this->emailEventCount]];
        if(str_contains($sql,"scope='password_reset_ip'"))return [['count'=>$this->ipEventCount]];
        if(str_starts_with($sql,'INSERT INTO rate_limit_events')){$affected=2;return [];}
        if(str_starts_with($sql,'SELECT id,email,role FROM users WHERE email='))return $this->knownAccount?[['id'=>44,'email'=>$p[0],'role'=>$this->user['role']]]:[];
        if(str_starts_with($sql,'UPDATE password_reset_otps SET consumed_at=')&&str_contains($sql,'email_key=')){$this->challenge['consumed_at']='retired';$affected=1;return [];}
        if(str_starts_with($sql,'INSERT INTO password_reset_otps')){
            [$id,$user,$emailKey,$otpHash]=$p;$this->challenge=['id'=>$id,'user_id'=>$user,'email_key'=>$emailKey,'otp_hash'=>$otpHash,'reset_token_hash'=>null,'attempts'=>0,'verified_at'=>null,'consumed_at'=>null,'is_unexpired'=>'1'];$affected=1;return [];
        }
        if(str_starts_with($sql,'INSERT INTO password_recovery_audit')){if($this->failAudit)throw new RuntimeException('synthetic audit fault');$this->audit[]=['event_type'=>str_contains($sql,"'requested'")?'requested':'completed'];$affected=1;return [];}
        if(str_contains($sql,'FROM password_reset_otps WHERE id=')&&str_contains($sql,'FOR UPDATE'))return $this->challenge['id']===$p[0]?[$this->challenge]:[];
        if(str_contains($sql,'FROM users WHERE id=')&&str_contains($sql,'FOR UPDATE'))return (int)$p[0]===$this->user['id']?[['id'=>$this->user['id'],'role'=>$this->user['role'],'auth_version'=>$this->user['auth_version']]]:[];
        if($sql==='SELECT auth_version FROM users WHERE id=?')return (int)$p[0]===$this->user['id']?[['auth_version'=>$this->user['auth_version']]]:[];
        if(str_starts_with($sql,'UPDATE users SET password=')){
            if($this->failUserUpdate)throw new RuntimeException('synthetic storage fault');
            $this->user['password']=$p[0];$this->user['auth_version']=(string)((int)$this->user['auth_version']+1);$affected=1;return [];
        }
        if(str_starts_with($sql,'UPDATE admin_login_otps SET used_at=')){$this->adminOtps[0]['used_at']='now';$affected=1;return [];}
        if(str_starts_with($sql,'UPDATE password_reset_otps SET attempts=')){$this->challenge['attempts']=$p[0];if($p[1]>=5)$this->challenge['consumed_at']='locked';$affected=1;return [];}
        if(str_starts_with($sql,'UPDATE password_reset_otps SET verified_at=')){$this->challenge['verified_at']='now';$this->challenge['reset_token_hash']=$p[0];$this->challenge['token_unexpired']='1';$affected=1;return [];}
        if(str_starts_with($sql,'UPDATE password_reset_otps SET consumed_at=')){$this->challenge['consumed_at']='now';$this->challenge['reset_token_hash']=null;$affected=1;return [];}
        throw new RuntimeException('Unexpected database-free SQL contract.');
    }
}

$checks=0;$check=static function(bool $ok,string $name)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$name);$checks++;};
$id=str_repeat('a',32);$token='c'.str_repeat('d',63);$next='new-synthetic-password';
$issuedDb=new RecoveryMemoryPdo();$captured=[];
$issued=PasswordRecoveryService::request($issuedDb,' RESIDENT@EXAMPLE.TEST ','synthetic-ip',static function(string $to,?string $code)use(&$captured):bool{$captured=[$to,$code];return true;});
$check($issued['success']&&$issued['status']===202&&$issued['message']==='If an account matches that address, recovery instructions have been sent.','request returns a generic success for a known account');
$check($captured[0]==='resident@example.test'&&is_string($captured[1])&&preg_match('/^\d{6}$/D',$captured[1])===1,'known account receives one OTP through the injected test sender');
$check(!str_contains(json_encode($issuedDb->challenge,JSON_THROW_ON_ERROR),$captured[1]),'challenge storage contains only an OTP verifier');
$verified=PasswordRecoveryService::verify($issuedDb,$issued['data']['challenge_id'],$captured[1]);
$check($verified['success']&&isset($verified['data']['reset_token']),'valid OTP produces a one-time reset token');
$check(PasswordRecoveryService::verify($issuedDb,$issued['data']['challenge_id'],$captured[1])['success']===false,'OTP replay is refused after verification');
$unknownDb=new RecoveryMemoryPdo();$unknownDb->knownAccount=false;$unknownDelivery=[];
$unknown=PasswordRecoveryService::request($unknownDb,'missing@example.test','synthetic-ip',static function(string $to,?string $code)use(&$unknownDelivery):bool{$unknownDelivery=[$to,$code];return true;});
$check($unknown['status']===$issued['status']&&$unknown['message']===$issued['message']&&array_keys($unknown['data'])===array_keys($issued['data']),'unknown account response has the same status, message, and fields');
$check($unknownDelivery===['missing@example.test',null]&&$unknownDb->challenge['user_id']===null,'unknown account gets generic mail only, through the injected sender');
$limitedDb=new RecoveryMemoryPdo();$limitedDb->emailEventCount=PasswordRecoveryPolicy::EMAIL_LIMIT;
$limited=PasswordRecoveryService::request($limitedDb,'resident@example.test','synthetic-ip',static function():bool{throw new RuntimeException('sender must not run while throttled');});
$check($limited['success']&&$limited['message']===$issued['message'],'throttled request preserves the non-enumerating public response');

$resident=new RecoveryMemoryPdo();$before=$resident->user['password'];
$result=PasswordRecoveryService::complete($resident,$id,$token,$next,$next);
$check($result['success']&&$result['status']===200,'valid reset completes after acknowledged commit');
$check(password_verify($next,$resident->user['password'])&&$resident->user['password']!==$before,'password is securely replaced');
$check($resident->user['auth_version']==='1'&&!CredentialVersion::equal('0',$resident->user['auth_version']),'credential epoch revokes existing sessions');
$check($resident->challenge['consumed_at']==='now'&&$resident->challenge['reset_token_hash']===null,'reset token is consumed and erased');
$check(PasswordRecoveryService::complete($resident,$id,$token,$next,$next)['success']===false,'replayed reset token is rejected');

$admin=new RecoveryMemoryPdo(true,false,'admin');
$adminResult=PasswordRecoveryService::complete($admin,$id,$token,$next,$next);
$check($adminResult['success']&&$adminResult['data']['role']==='admin','admin recovery preserves the shared account role');
$check($admin->adminOtps[0]['used_at']==='now','administrator recovery retires outstanding login OTPs');

$rollback=new RecoveryMemoryPdo(true,true);$oldHash=$rollback->user['password'];
try{PasswordRecoveryService::complete($rollback,$id,$token,$next,$next);$check(false,'failed password write must throw');}
catch(RuntimeException $e){$check($rollback->rollbacks===1&&$rollback->user['password']===$oldHash&&$rollback->challenge['consumed_at']===null,'failed transaction rolls back without consuming reset proof');}

$uncertain=new RecoveryMemoryPdo(false);
try{PasswordRecoveryService::complete($uncertain,$id,$token,$next,$next);$check(false,'unacknowledged commit must not report success');}
catch(PasswordRecoveryUnconfirmed $e){$check(password_verify($next,$uncertain->user['password'])&&$uncertain->challenge['consumed_at']==='now','uncertain commit is reported while possible committed state remains explicit');}

// Exercise the real service with constructor-free PDO doubles only. No driver,
// configuration, mail service, filesystem writes or application bootstrap loads.
$check(PasswordRecoveryService::complete($issuedDb,$issued['data']['challenge_id'],$verified['data']['reset_token'],$next,$next)['success']===true,'issued challenge verifies and completes through all three real service methods');
$check(array_column($issuedDb->audit,'event_type')===['requested','completed'],'acknowledged recovery persists both lifecycle audit events in the model');

$sessions=new RecoveryMemoryPdo();
$check(CredentialVersion::current($sessions,44,'0'),'existing session proof is current before recovery');
PasswordRecoveryService::complete($sessions,$id,$token,$next,$next);
$check(!CredentialVersion::current($sessions,44,'0')&&CredentialVersion::current($sessions,44,'1'),'live credential guard denies old proof and permits a newly proved version after reset');
$check(!CredentialVersion::current($sessions,44,null)&&!CredentialVersion::current($sessions,999,'1'),'missing session proof and missing user never inherit the live version');

$attemptDb=new RecoveryMemoryPdo();$attemptCode='';
$attempt=PasswordRecoveryService::request($attemptDb,'synthetic@example.test','synthetic-ip',static function(string $to,?string $code)use(&$attemptCode):bool{$attemptCode=(string)$code;return true;});
$attemptId=$attempt['data']['challenge_id'];$wrong=$attemptCode==='000000'?'111111':'000000';
$invalid=PasswordRecoveryService::verify($unknownDb,$unknown['data']['challenge_id'],'123456');
for($number=1;$number<=PasswordRecoveryPolicy::MAX_OTP_ATTEMPTS;$number++){
    $denied=PasswordRecoveryService::verify($attemptDb,$attemptId,$wrong);
    $check($denied===$invalid&&$attemptDb->challenge['attempts']===$number,'wrong OTP attempt '.$number.' persists its count without disclosing account existence');
}
$check($attemptDb->challenge['consumed_at']==='locked'&&PasswordRecoveryService::verify($attemptDb,$attemptId,$attemptCode)===$invalid,'correct OTP cannot revive an exhausted challenge');

$expiredDb=new RecoveryMemoryPdo();$expiredCode='';
$expired=PasswordRecoveryService::request($expiredDb,'synthetic@example.test','synthetic-ip',static function(string $to,?string $code)use(&$expiredCode):bool{$expiredCode=(string)$code;return true;});
$expiredDb->challenge['is_unexpired']='0';
$check(PasswordRecoveryService::verify($expiredDb,$expired['data']['challenge_id'],$expiredCode)===$invalid&&$expiredDb->challenge['verified_at']===null,'expired correct OTP yields the same refusal without issuing reset proof');
$check(PasswordRecoveryService::verify($expiredDb,str_repeat('e',32),'123456')===$invalid,'nonexistent challenge uses the same invalid/expired result');

foreach(['expired','foreign','unverified','consumed','wrong-role','wrong-user']as$case){
    $db=new RecoveryMemoryPdo();$proof=$token;
    if($case==='expired')$db->challenge['token_unexpired']='0';
    if($case==='foreign')$proof=str_repeat('f',64);
    if($case==='unverified')$db->challenge['verified_at']=null;
    if($case==='consumed')$db->challenge['consumed_at']='already used';
    if($case==='wrong-role')$db->user['role']='superadmin';
    if($case==='wrong-user')$db->challenge['user_id']=999;
    $old=$db->user;
    $denied=PasswordRecoveryService::complete($db,$id,$proof,$next,$next);
    $check(!$denied['success']&&$denied['status']===422&&$db->user===$old&&$db->audit===[],$case.' reset proof cannot change credentials, role or audit');
}

$failedSender=new RecoveryMemoryPdo();
$failed=PasswordRecoveryService::request($failedSender,'synthetic@example.test','synthetic-ip',static fn():bool=>false);
$check($failed['status']===202&&$failed['message']===$issued['message']&&$failedSender->challenge['consumed_at']==='now','failed delivery retires the challenge while preserving the public response');

foreach([['email',5,null],['ip',10,null],['cooldown',0,59]]as[$kind,$events,$elapsed]){
    $db=new RecoveryMemoryPdo();$deliveries=0;
    if($kind==='email')$db->emailEventCount=$events;
    if($kind==='ip')$db->ipEventCount=$events;
    $db->cooldownSeconds=$elapsed;
    $result=PasswordRecoveryService::request($db,'synthetic@example.test','synthetic-ip',static function()use(&$deliveries):bool{$deliveries++;return true;});
    $check($result['status']===202&&$result['message']===$issued['message']&&$deliveries===0&&$db->audit===[],$kind.' throttle denies delivery without account disclosure');
}

$missingSchema=new RecoveryMemoryPdo();$missingSchema->schemaAvailable=false;$deliveries=0;
try{PasswordRecoveryService::request($missingSchema,'synthetic@example.test','synthetic-ip',static function()use(&$deliveries):bool{$deliveries++;return true;});$check(false,'missing schema must refuse recovery');}
catch(RuntimeException $e){$check($missingSchema->begins===0&&$deliveries===0,'missing credential-version schema fails closed before transaction or sender');}

$auditFault=new RecoveryMemoryPdo(true,false,'admin');$auditFault->failAudit=true;
$snapshot=[$auditFault->user,$auditFault->challenge,$auditFault->adminOtps];
try{PasswordRecoveryService::complete($auditFault,$id,$token,$next,$next);$check(false,'audit fault must fail reset');}
catch(RuntimeException $e){$check($auditFault->rollbacks===1&&[$auditFault->user,$auditFault->challenge,$auditFault->adminOtps]===$snapshot,'audit failure rolls back password, credential epoch, reset consumption and admin OTP retirement together');}

$maxVersion=new RecoveryMemoryPdo();$maxVersion->user['auth_version']=CredentialVersion::MAX;$old=$maxVersion->user;
try{PasswordRecoveryService::complete($maxVersion,$id,$token,$next,$next);$check(false,'exhausted credential version must refuse reset');}
catch(RuntimeException $e){$check($maxVersion->user===$old&&$maxVersion->challenge['consumed_at']===null,'credential-version overflow fails closed without consuming reset proof');}

echo $checks." password recovery persistence-model checks passed.\n";

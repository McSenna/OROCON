<?php
declare(strict_types=1);

// Contract model only. No native PDO construction, app bootstrap, transport,
// environment reads, filesystem writes, sessions or execution authority.
if (PHP_SAPI!=='cli' || !class_exists(PDO::class) || PDO::getAvailableDrivers()!==[]) { exit(2); }
require_once __DIR__.'/../support/SyntheticOtpMailCapture.php';
require_once __DIR__.'/../../services/AdminLoginOtpService.php'; // CredentialVersion declarations only.
require_once __DIR__.'/../../services/RegistrationRateLimiter.php'; // Declarations, no bootstrap/queries.
require_once __DIR__.'/../../services/DemoAccountPolicy.php';

$checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('Synthetic OTP semantics failed: '.$label); }
    ++$checks;
};
$refuses=static function(callable $operation): bool {
    try { $operation(); return false; } catch (RuntimeException|LogicException) { return true; }
};

// Remove only the four exact reviewed imports. The two pure dependencies above
// are real classes; ambient database/bootstrap imports are deliberately not loaded.
// A changed import graph fails before evaluation rather than broad stripping.
$registrationSource=file_get_contents(__DIR__.'/../../services/RegistrationEmailOtpService.php');
if (!is_string($registrationSource)) { throw new RuntimeException('Registration source unavailable.'); }
foreach (["require_once __DIR__ . '/../config/database.php';","require_once __DIR__ . '/../helpers/rate_limit.php';",
    "require_once __DIR__ . '/RegistrationRateLimiter.php';","require_once __DIR__ . '/DemoAccountPolicy.php';"] as $bootstrap) {
    $check(substr_count($registrationSource,$bootstrap)===1,'known registration bootstrap statement');
    $registrationSource=str_replace($bootstrap,'',$registrationSource);
}
$check(str_starts_with($registrationSource,'<?php'),'registration PHP opening tag is fixed');
$registrationSource=substr($registrationSource,5);
$check(substr_count($registrationSource,'declare(strict_types=1);')===1,'registration strict declaration is fixed');
$registrationSource=str_replace('declare(strict_types=1);','',$registrationSource);
foreach (token_get_all('<?php '.$registrationSource) as $token) {
    if (is_array($token) && in_array($token[0],[T_INCLUDE,T_INCLUDE_ONCE,T_REQUIRE,T_REQUIRE_ONCE,T_EVAL,T_EXIT],true)) {
        throw new RuntimeException('Unexpected registration executable dependency.');
    }
}
eval($registrationSource);
unset($registrationSource);

// No replacement limiter: the real facade must fail closed without a database.
function getDatabase(): PDO { throw new RuntimeException('Ambient database access is forbidden in this model.'); }

final class SyntheticOtpMemoryStatement extends PDOStatement
{
    private array $rows=[];
    private int $affected=0;
    public function __construct(private SyntheticOtpMemoryPdo $model,private string $sql) {}
    public function execute(?array $params=null): bool {
        [$this->rows,$this->affected]=$this->model->run($this->sql,$params??[]);
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed { return array_shift($this->rows)??false; }
    public function fetchColumn(int $column=0): mixed {
        $row=array_shift($this->rows);
        return $row===null?false:(array_values($row)[$column]??false);
    }
    public function rowCount(): int { return $this->affected; }
}

final class SyntheticOtpMemoryPdo extends PDO
{
    public array $registration=[];
    public array $admin=[];
    public array $actor=['id'=>71,'name'=>'Synthetic Administrator','email'=>'otp-admin@synthetic.invalid','phone_number'=>'','role'=>'admin','profile_photo'=>null,'verification_status'=>'verified','verification_updated_at'=>null,'verification_notes'=>null,'created_at'=>'model-only','auth_version'=>'0'];
    public int $now=1900000000;
    public int $queries=0;
    public int $commits=0;
    private int $last=100;
    private bool $transaction=false;
    private array $snapshot=[];
    public function __construct() {} // Never invoke PDO's native constructor.
    public function prepare(string $query,array $options=[]): PDOStatement|false { ++$this->queries; return new SyntheticOtpMemoryStatement($this,preg_replace('/\s+/',' ',trim($query))); }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false { throw new RuntimeException('Native query boundary unavailable.'); }
    public function exec(string $statement): int|false { throw new RuntimeException('Native exec boundary unavailable.'); }
    public function lastInsertId(?string $name=null): string|false { return (string)$this->last; }
    public function inTransaction(): bool { return $this->transaction; }
    public function beginTransaction(): bool {
        if ($this->transaction) { throw new RuntimeException('Nested model transaction.'); }
        $this->snapshot=[$this->registration,$this->admin,$this->last]; $this->transaction=true; return true;
    }
    public function commit(): bool {
        if (!$this->transaction) { throw new RuntimeException('No model transaction.'); }
        $this->transaction=false; ++$this->commits; return true;
    }
    public function rollBack(): bool {
        if (!$this->transaction) { throw new RuntimeException('No model transaction.'); }
        [$this->registration,$this->admin,$this->last]=$this->snapshot; $this->transaction=false; return true;
    }
    /** Only the reviewed SQL contracts below exist; unexpected SQL is an error. */
    public function run(string $sql,array $params): array {
        $p=[]; foreach ($params as $key=>$value) { $p[ltrim((string)$key,':')]=$value; }
        if ($sql==="SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='auth_version'") { return [[['count'=>1]],0]; }
        if (!$this->transaction) { throw new RuntimeException('Model SQL requires a transaction.'); }
        if ($sql==='SELECT id, otp_hash, consumed_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_s FROM registration_email_otps WHERE email = :email ORDER BY created_at DESC, id DESC LIMIT 1 FOR UPDATE') {
            $rows=array_filter($this->registration,static fn($row)=>$row['email']===$p['email']);
            if ($rows===[]) { return [[],0]; } $row=end($rows); $row['age_s']=$this->now-$row['created_at']; return [[$row],0];
        }
        if ($sql==='UPDATE registration_email_otps SET consumed_at = CURRENT_TIMESTAMP WHERE email = :email AND consumed_at IS NULL') {
            $affected=0; foreach ($this->registration as &$row) { if ($row['email']===$p['email'] && $row['consumed_at']===null) { $row['consumed_at']=$this->now; ++$affected; } } unset($row); return [[], $affected];
        }
        if ($sql==='INSERT INTO registration_email_otps (email, otp_hash, expires_at) VALUES (:email, :otp_hash, DATE_ADD(NOW(), INTERVAL 600 SECOND))') {
            $id=++$this->last; $this->registration[$id]=['id'=>$id,'email'=>$p['email'],'otp_hash'=>$p['otp_hash'],'created_at'=>$this->now,'expires_at'=>$this->now+600,'attempts'=>0,'verified_at'=>null,'consumed_at'=>null]; return [[],1];
        }
        if ($sql==='SELECT id, otp_hash, expires_at, attempts, verified_at, (expires_at > NOW()) AS fresh FROM registration_email_otps WHERE id = :id AND email = :email AND consumed_at IS NULL FOR UPDATE'
            || $sql==='SELECT id, otp_hash FROM registration_email_otps WHERE id = :id AND email = :email AND consumed_at IS NULL AND verified_at IS NOT NULL AND verified_at >= (NOW() - INTERVAL 1800 SECOND) AND expires_at > NOW() FOR UPDATE') {
            $row=$this->registration[(int)$p['id']]??null;
            if ($row===null || $row['email']!==$p['email'] || $row['consumed_at']!==null) { return [[],0]; }
            if (str_contains($sql,'verified_at IS NOT NULL') && ($row['verified_at']===null || $row['verified_at']<$this->now-1800 || $row['expires_at']<=$this->now)) { return [[],0]; }
            $row['fresh']=$row['expires_at']>$this->now?1:0; return [[$row],0];
        }
        if (in_array($sql,[
            'UPDATE registration_email_otps SET consumed_at = CURRENT_TIMESTAMP WHERE id = :id',
            'UPDATE registration_email_otps SET consumed_at = CURRENT_TIMESTAMP WHERE id = :id AND consumed_at IS NULL LIMIT 1',
            'UPDATE registration_email_otps SET attempts = :attempts WHERE id = :id',
            'UPDATE registration_email_otps SET verified_at = COALESCE(verified_at, CURRENT_TIMESTAMP) WHERE id = :id',
        ],true)) {
            $id=(int)$p['id']; if (!isset($this->registration[$id])) { return [[],0]; }
            if (str_contains($sql,'consumed_at IS NULL') && $this->registration[$id]['consumed_at']!==null) { return [[],0]; }
            if (str_contains($sql,'SET attempts')) { $this->registration[$id]['attempts']=$p['attempts']; }
            elseif (str_contains($sql,'SET verified_at')) { $this->registration[$id]['verified_at']??=$this->now; }
            else { $this->registration[$id]['consumed_at']=$this->now; } return [[],1];
        }
        if ($sql==='SELECT id,name,email,phone_number,role,profile_photo,verification_status, verification_updated_at,verification_notes,created_at,auth_version FROM users WHERE id=:id FOR UPDATE') { return [(int)$p['id']===$this->actor['id']?[$this->actor]:[],0]; }
        if ($sql==='SELECT id FROM users WHERE id=:id FOR UPDATE') { return [(int)$p['id']===$this->actor['id']?[['id'=>$this->actor['id']]]:[],0]; }
        if ($sql==='SELECT id,otp_hash,attempts,used_at,expires_at<=NOW() AS expired, TIMESTAMPDIFF(SECOND,created_at,NOW()) AS age FROM admin_login_otps WHERE id=:id AND user_id=:user FOR UPDATE') {
            $row=$this->admin[(int)$p['id']]??null; if ($row===null || $row['user_id']!==(int)$p['user']) { return [[],0]; }
            $row['expired']=$row['expires_at']<=$this->now?1:0; $row['age']=$this->now-$row['created_at']; return [[$row],0];
        }
        if ($sql==='SELECT id FROM admin_login_otps WHERE user_id=:user ORDER BY id DESC LIMIT 1 FOR UPDATE') {
            $rows=array_filter($this->admin,static fn($row)=>$row['user_id']===(int)$p['user']); return [$rows===[]?[]:[['id'=>end($rows)['id']]],0];
        }
        if ($sql==='UPDATE admin_login_otps SET used_at=CURRENT_TIMESTAMP WHERE user_id=:user AND used_at IS NULL') {
            $affected=0; foreach ($this->admin as &$row) { if ($row['user_id']===(int)$p['user'] && $row['used_at']===null) { $row['used_at']=$this->now; ++$affected; } } unset($row); return [[], $affected];
        }
        if ($sql==='INSERT INTO admin_login_otps(user_id,otp_hash,expires_at) VALUES (:user,:hash,DATE_ADD(NOW(),INTERVAL 5 MINUTE))') {
            $id=++$this->last; $this->admin[$id]=['id'=>$id,'user_id'=>(int)$p['user'],'otp_hash'=>$p['hash'],'created_at'=>$this->now,'expires_at'=>$this->now+300,'attempts'=>0,'used_at'=>null]; return [[],1];
        }
        if (in_array($sql,[
            'UPDATE admin_login_otps SET used_at=CURRENT_TIMESTAMP WHERE id=:id AND user_id=:user AND used_at IS NULL',
            'UPDATE admin_login_otps SET used_at=CURRENT_TIMESTAMP WHERE id=:id AND user_id=:user AND used_at IS NULL AND attempts<5 AND expires_at>NOW()',
            'UPDATE admin_login_otps SET attempts=:attempts WHERE id=:id AND user_id=:user AND used_at IS NULL',
        ],true)) {
            $id=(int)$p['id']; $row=$this->admin[$id]??null;
            if ($row===null || $row['user_id']!==(int)$p['user'] || $row['used_at']!==null || (str_contains($sql,'attempts<5') && ($row['attempts']>=5 || $row['expires_at']<=$this->now))) { return [[],0]; }
            if (str_contains($sql,'SET attempts')) { $this->admin[$id]['attempts']=$p['attempts']; } else { $this->admin[$id]['used_at']=$this->now; } return [[],1];
        }
        throw new RuntimeException('Unexpected SQL in inert OTP model.');
    }
}

$captureFor=static function(array $recipients,int $limit=16): SyntheticOtpMailCapture {
    return SyntheticOtpMailCapture::forContractTest(['run_id'=>str_repeat('a',64),'recipients'=>$recipients,'not_before'=>1900000000,'expires_at'=>1900000600,'retention_seconds'=>300,'max_messages'=>$limit]);
};
$capturedCode=static function(SyntheticOtpMailCapture $capture,int $now,int $index=0): string {
    $messages=$capture->messages($now); $value=$messages[$index]['otp']??null;
    if (!is_string($value) || preg_match('/\A[0-9]{6}\z/D',$value)!==1) { throw new RuntimeException('Synthetic OTP capture record unavailable.'); }
    return $value;
};
$withoutCode=static function(array $response,string $code) use ($check): void {
    $json=json_encode($response,JSON_THROW_ON_ERROR);
    $check(!str_contains($json,'"'.$code.'"') && !str_contains($json,'"otp_hash"') && !str_contains($json,'"otp"') && !str_contains($json,'"code"'),'service response JSON omits OTP value and verifier');
};
$wrong=static fn(string $code): string=>$code==='000000'?'000001':'000000';
$registrationEmail='otp-registration@synthetic.invalid'; $adminEmail='otp-admin@synthetic.invalid';
$registrationIssue=static function(SyntheticOtpMemoryPdo $db,SyntheticOtpMailCapture $capture,array $binding=[]) use ($registrationEmail): array {
    return RegistrationEmailOtpService::requestOtp($db,$registrationEmail,static function(string $to,string $code) use ($db,$capture): bool {
        if (!$db->inTransaction()) { throw new RuntimeException('Registration callback lost its caller transaction.'); }
        return $capture->send('registration',$to,$code,$db->now);
    },$binding);
};
$adminIssue=static function(SyntheticOtpMemoryPdo $db,SyntheticOtpMailCapture $capture,?array $pending=null) use ($check): array {
    return AdminLoginOtpService::issue($db,71,$pending,static function(string $to,string $code) use ($db,$capture,$check): bool {
        $check(!$db->inTransaction() && $db->commits>0,'administrator capture follows confirmed model commit');
        return $capture->send('admin_login',$to,$code,$db->now);
    },static fn():bool=>true,'0');
};

// Registration issuance, verifier-only persistence, ownership and replay.
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$registrationEmail]);
$check($refuses(static fn()=>$registrationIssue($db,$capture)),'registration refuses issuance without a caller transaction');
$db->beginTransaction(); $issued=$registrationIssue($db,$capture); $code=$capturedCode($capture,$db->now); $id=(int)$issued['registration_challenge_id'];
$check($issued['ok']===true && count($capture->messages($db->now))===1,'registration captures once through the real issue callback');
$parts=explode(':',$db->registration[$id]['otp_hash'],3);
$check(count($parts)===3 && $parts[0]==='oc04' && password_verify(hash_hmac('sha256',$code,$issued['registration_attempt_id']),$parts[2]),'persisted registration verifier matches captured code and bound attempt');
$check(!in_array($code,array_values($db->registration[$id]),true) && !in_array($issued['registration_attempt_id'],array_values($db->registration[$id]),true),'registration row stores neither plaintext code nor attempt secret');
$withoutCode($issued,$code);
$queries=$db->queries; $bad=RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,'short',$issued);
$check($bad['status']===422 && $db->queries===$queries && $db->registration[$id]['attempts']===0,'malformed registration code consumes no attempt');
$foreign=$issued; $foreign['registration_attempt_id']=str_repeat('b',64);
$bad=RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$code,$foreign);
$check($bad['status']===422 && $db->registration[$id]['attempts']===0,'foreign attempt secret cannot use a captured code');
$bad=RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$wrong($code),$issued);
$check($bad['status']===422 && $db->registration[$id]['attempts']===1 && $bad['attempts_remaining']===4,'invalid registration code consumes one bounded attempt');
$verified=RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$code,$issued); $verifiedAt=$db->registration[$id]['verified_at']; $db->now+=2;
$again=RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$code,$issued);
$check($verified['ok'] && $again['ok'] && $db->registration[$id]['verified_at']===$verifiedAt,'verification retry preserves the first verification timestamp');
RegistrationEmailOtpService::consumeVerified($db,$registrationEmail,$issued); $consumed=$db->registration;
$check($db->registration[$id]['consumed_at']!==null,'verified registration proof consumes once');
$check(!RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$code,$issued)['ok'] && $refuses(static fn()=>RegistrationEmailOtpService::consumeVerified($db,$registrationEmail,$issued)) && $db->registration===$consumed,'registration replay neither revives nor changes consumed proof');
$db->commit();

// Delivery inside a caller transaction is not proof of persistence: rollback
// removes the modeled challenge even if the private capture received its code.
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$registrationEmail]); $db->beginTransaction(); $issued=$registrationIssue($db,$capture); $code=$capturedCode($capture,$db->now);
$db->rollBack();
$check($db->registration===[] && count($capture->messages($db->now))===1,'captured delivery does not imply a committed registration challenge');
$db->beginTransaction();
$check(!RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$code,$issued)['ok'],'rolled-back challenge cannot be verified through a captured code');
$check($refuses(static fn()=>RegistrationEmailOtpService::consumeVerified($db,$registrationEmail,$issued)),'rolled-back challenge cannot be consumed'); $db->rollBack();

// Exact modeled DB-clock boundaries, binding and rollback-safe consumption.
$check(RegistrationEmailOtpService::CODE_EXPIRY_SECONDS===600,'approved lifetime stays600 seconds');
$db=new SyntheticOtpMemoryPdo();$capture=$captureFor([$registrationEmail]);$db->beginTransaction();
$issued=$registrationIssue($db,$capture);$code=$capturedCode($capture,$db->now);$id=(int)$issued['registration_challenge_id'];
$check($db->registration[$id]['expires_at']-$db->registration[$id]['created_at']===600,'SQL contract creates exact600-second lifetime');
$check($refuses(static fn()=>RegistrationEmailOtpService::consumeVerified($db,$registrationEmail,$issued)),'unverified challenge cannot be consumed');
$foreign=$issued;$foreign['registration_challenge_id']='999999';
$check(!RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$code,$foreign)['ok'],'wrong challenge identifier rejected');
$check(!RegistrationEmailOtpService::verifyOtp($db,'other@synthetic.invalid',$code,$issued)['ok']&&$db->registration[$id]['attempts']===0,'different email cannot verify or charge owned attempt');
$db->now+=599;
$check(RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$code,$issued)['ok'],'correct code verifies one second before expiry');
$db->commit();$db->beginTransaction();RegistrationEmailOtpService::consumeVerified($db,$registrationEmail,$issued);$db->rollBack();
$check($db->registration[$id]['consumed_at']===null,'transaction rollback restores unconsumed proof');
$db->beginTransaction();$db->now+=1;
$check($refuses(static fn()=>RegistrationEmailOtpService::consumeVerified($db,$registrationEmail,$issued)),'verified proof cannot be consumed at original expiry');
$expired=RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$code,$issued);
$check($expired['status']===410&&$db->registration[$id]['consumed_at']!==null,'at exact expiry correct code is rejected and retired');$db->commit();

// Expiry and exhaustion are service decisions against the modeled database clock.
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$registrationEmail]); $db->beginTransaction(); $issued=$registrationIssue($db,$capture); $code=$capturedCode($capture,$db->now); $id=(int)$issued['registration_challenge_id']; $db->now+=601;
$expired=RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$code,$issued);
$check($expired['status']===410 && $db->registration[$id]['consumed_at']!==null,'expired registration code is rejected and retired'); $db->commit();
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$registrationEmail]); $db->beginTransaction(); $issued=$registrationIssue($db,$capture); $code=$capturedCode($capture,$db->now); $id=(int)$issued['registration_challenge_id'];
for ($attempt=1;$attempt<=5;++$attempt) { $bad=RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$wrong($code),$issued); $check($db->registration[$id]['attempts']===$attempt,'registration failure increments exactly one attempt'); }
$check($bad['status']===429 && $db->registration[$id]['consumed_at']!==null && !RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$code,$issued)['ok'],'registration exhaustion cannot be bypassed with the correct captured code'); $db->commit();

// A resend requires cooldown and current ownership, and retires the old proof.
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$registrationEmail]); $db->beginTransaction(); $first=$registrationIssue($db,$capture); $firstCode=$capturedCode($capture,$db->now);
$cooldown=$registrationIssue($db,$capture,$first); $check($cooldown['status']===429 && count($capture->messages($db->now))===1,'registration cooldown produces no extra capture');
$db->now+=61; $second=$registrationIssue($db,$capture,$first); $secondCode=$capturedCode($capture,$db->now,1);
$check($second['ok'] && $second['registration_challenge_id']!==$first['registration_challenge_id'] && $db->registration[(int)$first['registration_challenge_id']]['consumed_at']!==null,'registration resend creates a new bound proof and retires the old one');
$check(!RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$firstCode,$first)['ok'] && RegistrationEmailOtpService::verifyOtp($db,$registrationEmail,$secondCode,$second)['ok'],'resend prevents old proof replay and accepts the current captured code'); $db->commit();

// Current orchestration throttles BEFORE opening the issuance transaction.
// The low-level requestOtp method no longer calls the old global limiter.
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$registrationEmail]);
$check(!RegistrationEmailOtpService::throttleAllows($registrationEmail,'otp')
    && RegistrationEmailOtpService::throttleFailure()['status']===503
    && $db->registration===[] && $capture->messages($db->now)===[],
    'real throttle facade fails closed without ambient database access');
$check(RegistrationEmailOtpService::normalizeEmail('resident@demo.invalid')==='', 'reserved demonstration namespace cannot receive a registration challenge');
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$registrationEmail],1); $check($capture->send('registration',$registrationEmail,'123456',$db->now),'full-sink fixture uses only inert synthetic capture');
$db->beginTransaction(); $failed=$registrationIssue($db,$capture); $row=end($db->registration);
$check($failed['status']===503 && $row['consumed_at']!==null && count($capture->messages($db->now))===1,'registration delivery failure from a full sink retires the unsent proof'); $db->commit();

// Administrator issuance, binding, invalid input, expiry, attempts and replay.
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$adminEmail]); $issued=$adminIssue($db,$capture); $pending=$issued['pending']; $code=$capturedCode($capture,$db->now); $id=$pending['otp_id'];
$check($issued['ok'] && password_verify($code,$db->admin[$id]['otp_hash']) && !in_array($code,array_values($db->admin[$id]),true),'administrator row persists only a verifier matching the captured code'); $withoutCode($issued,$code);
$queries=$db->queries; $bad=AdminLoginOtpService::verify($db,$pending,'short');
$check($bad['status']===422 && $db->queries===$queries && $db->admin[$id]['attempts']===0,'malformed administrator code consumes no attempt');
$bad=AdminLoginOtpService::verify($db,$pending,$wrong($code));
$check($bad['status']===422 && $bad['clear_pending']===false && $db->admin[$id]['attempts']===1,'administrator invalid code keeps a bounded pending challenge');
$verified=AdminLoginOtpService::verify($db,$pending,$code); $withoutCode($verified,$code); $state=$db->admin;
$check($verified['ok'] && $verified['user']['id']===71 && $db->admin[$id]['used_at']!==null,'administrator authentication requires successful exact challenge consumption');
$replay=AdminLoginOtpService::verify($db,$pending,$code);
$check(!$replay['ok'] && $db->admin===$state,'administrator consumed challenge cannot be replayed');
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$adminEmail]); $issued=$adminIssue($db,$capture); $pending=$issued['pending']; $code=$capturedCode($capture,$db->now); $db->now+=301;
$expired=AdminLoginOtpService::verify($db,$pending,$code); $check($expired['status']===410 && $db->admin[$pending['otp_id']]['used_at']!==null,'expired administrator challenge is rejected and retired');
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$adminEmail]); $issued=$adminIssue($db,$capture); $pending=$issued['pending']; $code=$capturedCode($capture,$db->now);
for ($attempt=1;$attempt<=5;++$attempt) { $bad=AdminLoginOtpService::verify($db,$pending,$wrong($code)); $check($db->admin[$pending['otp_id']]['attempts']===$attempt,'administrator failure increments exactly one attempt'); }
$check($bad['clear_pending']===true && $db->admin[$pending['otp_id']]['used_at']!==null && !AdminLoginOtpService::verify($db,$pending,$code)['ok'],'administrator exhaustion retires pending proof and refuses correct-code replay');

// Resend/latest binding and credential epochs remain owned by the real service.
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$adminEmail]); $first=$adminIssue($db,$capture); $firstCode=$capturedCode($capture,$db->now);
$cooldown=$adminIssue($db,$capture,$first['pending']); $check($cooldown['status']===429 && count($capture->messages($db->now))===1,'administrator cooldown produces no extra capture');
$db->now+=61; $second=$adminIssue($db,$capture,$first['pending']); $secondCode=$capturedCode($capture,$db->now,1);
$check($second['ok'] && $second['pending']['otp_id']!==$first['pending']['otp_id'] && !AdminLoginOtpService::verify($db,$first['pending'],$firstCode)['ok'],'administrator resend retires old pending proof');
$check(AdminLoginOtpService::verify($db,$second['pending'],$secondCode)['ok'],'current administrator resend capture verifies through the real service');
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$adminEmail]); $issued=$adminIssue($db,$capture); $code=$capturedCode($capture,$db->now); $db->actor['auth_version']='1';
$stale=AdminLoginOtpService::verify($db,$issued['pending'],$code);
$check($stale['status']===401 && $db->admin[$issued['pending']['otp_id']]['used_at']===null,'changed credentials refuse captured administrator code without consuming another proof');
$db=new SyntheticOtpMemoryPdo(); $capture=$captureFor([$adminEmail],1); $check($capture->send('admin_login',$adminEmail,'123456',$db->now),'administrator full-sink fixture stays in memory');
$failed=$adminIssue($db,$capture); $row=end($db->admin);
$check($failed['status']===503 && !isset($failed['pending']) && $row['used_at']!==null && count($capture->messages($db->now))===1,'full sink retires only the failed administrator issue and grants no pending binding');

// Guard the model's scope as well as service outcomes.
$check($refuses(static fn()=>(new SyntheticOtpMemoryPdo())->query('SELECT 1')),'native query path is closed');
$check($refuses(static function():void { $model=new SyntheticOtpMemoryPdo(); $model->beginTransaction(); $model->prepare('SELECT unreviewed')->execute(); }),'unrecognized SQL is closed');
echo "$checks synthetic OTP service semantics checks passed; no database, delivery or runtime activation.\n";

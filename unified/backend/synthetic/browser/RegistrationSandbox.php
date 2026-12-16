<?php
declare(strict_types=1);
if (!in_array(PHP_SAPI, ['cli','cli-server'], true)) { http_response_code(403); exit; }

/** Local test infrastructure only. No DDL, normal-runtime flag or HTTP unlock. */
final class Phase7bSandbox
{
    public function __construct(private Phase6bRuntime $runtime) {}

    public static function scenarios(string $run): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $run)) throw new RuntimeException('Invalid run.');
        $result = [];
        foreach (['a'=>'Exact','b'=>'Mismatch','c'=>'Duplicate','d'=>'Linked','e'=>'Unverified','f1'=>'Race','f2'=>'Race'] as $key=>$label) {
            $names = ['first_name'=>'Synthetic','middle_name'=>'PhaseSeven','last_name'=>'P7b'.$run.$label,'suffix'=>'III'];
            $result[$key] = ['email'=>'p7b-'.$run.'-'.$key.'@example.invalid','names'=>$names,'candidate'=>$names];
        }
        $result['b']['names']['last_name'] = substr($result['b']['candidate']['last_name'],0,-1).'i';
        return $result;
    }

    public static function grantValid(mixed $grant, string $run, int $now): bool
    {
        return is_array($grant) && ($grant['run_id']??null)===$run
            && ($grant['scope']??null)==='registration-integration'
            && is_array($grant['scenarios']??null) && count($grant['scenarios'])>0
            && array_filter($grant['scenarios'],'is_string')===$grant['scenarios']
            && array_is_list($grant['scenarios']) && count(array_unique($grant['scenarios'],SORT_REGULAR))===count($grant['scenarios'])
            && array_diff($grant['scenarios'],['a','b','c','d','e','f1','f2'])===[]
            && is_int($grant['issued_at']??null) && is_int($grant['expires_at']??null)
            && $grant['issued_at']<=$now && $grant['expires_at']>$now
            && $grant['expires_at']>$grant['issued_at'] && $grant['expires_at']-$grant['issued_at']<=1800;
    }

    public static function identityValid(array $id): bool
    {
        return ($id['name']??null)==='oroconnect_func_test' && ($id['host']??null)==='127.0.0.1'
            && ($id['port']??null)===3307
            && strtolower(str_replace('\\','/',(string)($id['datadir']??'')))==='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/';
    }

    public static function syntheticPng(): string
    {
        $chunk = static fn(string $type,string $bytes): string => pack('N',strlen($bytes)).$type.$bytes.pack('N',crc32($type.$bytes));
        $row = "\0".str_repeat("\x0c\x53\x31",2);
        return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',2,2,8,2,0,0,0)).$chunk('IDAT',gzcompress($row.$row)).$chunk('IEND','');
    }

    public static function requestAllowed(string $method,string $route,#[SensitiveParameter] array $input,array $plan): bool
    {
        if ($method==='GET') return $input===[] && in_array($route,['csrf-token','me','registration/status'],true);
        if ($method!=='POST') return false;
        if ($route==='logout') return $input===[];
        $allowed = match ($route) {
            'register/email-otp/request'=>['email','registration_challenge_id','registration_attempt_id'],
            'register/email-otp/verify'=>['email','otp','registration_challenge_id','registration_attempt_id'],
            'login'=>['email','password'],
            'register'=>['first_name','middle_name','last_name','suffix','email','phone_number','password','id_type','ocr_data','registration_challenge_id','registration_attempt_id'],
            default=>[],
        };
        if ($allowed===[] || array_diff(array_keys($input),$allowed)!==[]) return false;
        foreach ($input as $value) if (!is_string($value)) return false;
        $scenario = null;
        foreach ($plan as $candidate) if (($input['email']??null)===$candidate['email']) $scenario=$candidate;
        if ($scenario===null) return false;
        if ($route==='register') {
            foreach ($scenario['names'] as $key=>$value) if (($input[$key]??null)!==$value) return false;
            if (($input['phone_number']??null)!=='09000000000' || ($input['id_type']??null)!=='national_id' || ($input['ocr_data']??null)!=='{}') return false;
        }
        return true; // Password, OTP, binding, expiry and CSRF are still checked by the real application.
    }

    public function root(): string { return $this->runtime->root(); }
    public function run(): string { return $this->runtime->safeMetadata()['run_id']; }
    public function plan(): array { return self::scenarios($this->run()); }
    public function allowedPlan(): array
    {
        $grant=$this->read('phase7b-grant.json');
        if (!self::grantValid($grant,$this->run(),time())) return [];
        return array_intersect_key($this->plan(),array_flip($grant['scenarios']));
    }
    public function read(string $name): ?array
    {
        if (!in_array($name,['phase7b-grant.json','phase7b-fixtures.json'],true)) throw new RuntimeException('Unknown private file.');
        $path=$this->root().'/'.$name;
        if (!file_exists($path)) return null;
        if (is_link($path) || !is_file($path)) throw new RuntimeException('Private metadata refused.');
        $data=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new RuntimeException('Private metadata refused.');
        return $data;
    }
    public function write(string $name,array $data): void
    {
        if (PHP_SAPI!=='cli' || !in_array($name,['phase7b-grant.json','phase7b-fixtures.json'],true)) throw new RuntimeException('CLI metadata only.');
        $path=$this->root().'/'.$name;
        if (is_link($path)) throw new RuntimeException('Private metadata refused.');
        $bytes=json_encode($data,JSON_THROW_ON_ERROR);
        if (file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes)) throw new RuntimeException('Metadata not persisted.');
    }
    public function granted(): bool { return self::grantValid($this->read('phase7b-grant.json'),$this->run(),time()); }
    public function active(): bool
    {
        $manifest=$this->read('phase7b-fixtures.json');
        return $this->granted() && ($manifest['run_id']??null)===$this->run() && ($manifest['state']??null)==='ready'
            && is_array($manifest['residents']??null) && count($manifest['residents'])===7
            && is_file($this->root().'/phase7b-auto-approval.flag') && !is_link($this->root().'/phase7b-auto-approval.flag');
    }
    public function assertIdentity(): PDO
    {
        if (!self::identityValid($this->runtime->connect())) throw new RuntimeException('Synthetic identity refused.');
        return getDatabase();
    }
    /** Hold through exit/response completion so revocation/cleanup can drain requests. */
    public function lock(bool $exclusive)
    {
        $path=$this->root().'/phase7b.lock';
        if (is_link($path)) throw new RuntimeException('Lock path refused.');
        $handle=fopen($path,'c+b');
        if (!$handle || !flock($handle,($exclusive?LOCK_EX:LOCK_SH)|LOCK_NB)) throw new RuntimeException('Run is busy; retry after it drains.');
        return $handle;
    }
    public function configure(): void
    {
        // Never inherit the old machine-wide default flag, even when locked.
        putenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG='.$this->root().($this->active()?'/phase7b-auto-approval.flag':'/phase7b-disabled.flag'));
        // Store application uploads under this run, not alongside older evidence.
        if ($this->active()) {
            $images=$this->root().DIRECTORY_SEPARATOR.'images';
            if (is_link($images) || realpath($images)!==$images || is_link($images.'/.htaccess') || !is_file($images.'/.htaccess')) throw new RuntimeException('Run image root refused.');
            putenv('OROCONNECT_TEST_UPLOAD_ROOT='.$images);
        }
    }
    public function assertRequest(PDO $pdo,string $method,string $route,#[SensitiveParameter] array $input,array $files): void
    {
        if (!$this->active() || !self::requestAllowed($method,$route,$input,$this->allowedPlan())) throw new RuntimeException('Run scope refused.');
        if (!self::identityValid($this->runtime->connect())) throw new RuntimeException('SQL identity refused.');
        $this->assertFixtures($pdo);
        if ($files!==[] && ($route!=='register' || array_diff(array_keys($files),['selfie','government_id'])!==[])) throw new RuntimeException('Upload scope refused.');
        foreach ($files as $file) {
            if (!is_array($file) || !is_string($file['tmp_name']??null) || !is_uploaded_file($file['tmp_name'])
                || !hash_equals(hash('sha256',self::syntheticPng()),(string)hash_file('sha256',$file['tmp_name']))) throw new RuntimeException('Only generated synthetic image bytes are permitted.');
        }
        if (isset($input['registration_challenge_id'])) {
            $stmt=$pdo->prepare('SELECT email FROM registration_email_otps WHERE id=:id');
            $stmt->execute(['id'=>$input['registration_challenge_id']]);
            if ($stmt->fetchColumn()!==($input['email']??null)) throw new RuntimeException('Challenge scope refused.');
        }
        // No new session/CSRF bypass: existing authority must also belong to this run.
        require_once dirname(__DIR__,2).'/helpers/session.php';
        oroconnect_session_start();
        if (isset($_SESSION['pending_admin_2fa'])) throw new RuntimeException('Administrator OTP is outside this registration surface.');
        foreach (['user_id','registration_status_user_id'] as $key) {
            if (!isset($_SESSION[$key])) continue;
            $stmt=$pdo->prepare('SELECT email FROM users WHERE id=:id');$stmt->execute(['id'=>$_SESSION[$key]]);
            if (!in_array($stmt->fetchColumn(),array_column($this->allowedPlan(),'email'),true)) throw new RuntimeException('Session scope refused.');
        }
        // Refuse unknown preexisting accounts rather than adopt them for login/retry.
        if (isset($input['email'])) {
            $stmt=$pdo->prepare('SELECT id,name,role FROM users WHERE email=:email');$stmt->execute(['email'=>$input['email']]);
            $user=$stmt->fetch(PDO::FETCH_ASSOC);
            if ($user) {
                $receipt=$this->receipt($input['email']);
                if (!$receipt || (int)$receipt['id']!==(int)$user['id'] || $user['role']!=='resident') throw new RuntimeException('Unrecorded account requires review.');
            }
        }
    }
    public function assertFixtures(PDO $pdo): void
    {
        $manifest=$this->read('phase7b-fixtures.json');
        if (($manifest['run_id']??null)!==$this->run() || ($manifest['state']??null)!=='ready' || count($manifest['residents']??[])!==7) throw new RuntimeException('Fixture ownership unavailable.');
        foreach ($manifest['residents'] as $owned) {
            $stmt=$pdo->prepare('SELECT id,first_name,middle_name,last_name,suffix,record_source,masterlist_status,user_id FROM residents WHERE id=:id');
            $stmt->execute(['id'=>$owned['id']]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row || $row['record_source']!=='admin_entry' || $row['masterlist_status']!=='active') throw new RuntimeException('Fixture changed.');
            foreach ($this->plan()[$owned['scenario']]['candidate'] as $key=>$value) if ($row[$key]!==$value) throw new RuntimeException('Fixture name changed.');
            if ($row['user_id']!==null) {
                $stmt=$pdo->prepare('SELECT email FROM users WHERE id=:id');$stmt->execute(['id'=>$row['user_id']]);
                $email=$stmt->fetchColumn();
                if ($email!==($manifest['linked_email']??null) && !in_array($email,array_column($this->plan(),'email'),true)) throw new RuntimeException('Unknown resident link.');
            }
        }
    }
    public function receipt(string $email): ?array
    {
        if (!in_array($email,array_column($this->plan(),'email'),true)) throw new RuntimeException('Unknown recipient.');
        $path=$this->root().'/receipt-'.hash('sha256',$email).'.json';
        if (!is_file($path)) return null;
        if (is_link($path)) throw new RuntimeException('Receipt refused.');
        return json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    }
    /** Record only a confirmed successful application response, never guess after a crash. */
    public function registrationOutput(#[SensitiveParameter] string $bytes,string $email): string
    {
        $response=json_decode($bytes,true);
        if (($response['success']??false)===true && ($response['data']['user']['email']??null)===$email) {
            $id=$response['data']['user']['id']??null;
            if (is_int($id) && $id>0) {
                $path=$this->root().'/receipt-'.hash('sha256',$email).'.json';
                $handle=@fopen($path,'x+b');
                if ($handle) {
                    $safe=json_encode(['run_id'=>$this->run(),'email'=>$email,'id'=>$id],JSON_THROW_ON_ERROR);
                    if (fwrite($handle,$safe)!==strlen($safe) || !fflush($handle)) { fclose($handle); throw new RuntimeException('Receipt persistence uncertain; stop.'); }
                    fclose($handle);
                } elseif (!$this->receipt($email) || (int)$this->receipt($email)['id']!==$id) throw new RuntimeException('Receipt conflict; stop.');
            }
        }
        return $bytes;
    }
    public function challengeOutput(#[SensitiveParameter] string $bytes,string $email): string
    {
        $response=json_decode($bytes,true);
        $id=$response['data']['registration_challenge_id']??null;
        if (($response['success']??false)!==true || !is_string($id) || !preg_match('/^[1-9][0-9]{0,19}$/D',$id)) return $bytes;
        if (!in_array($email,array_column($this->allowedPlan(),'email'),true)) throw new RuntimeException('Challenge recipient outside grant.');
        $path=$this->root().'/challenge-'.$id.'.json';$handle=fopen($path,'x+b');
        if (!$handle) throw new RuntimeException('Challenge receipt conflict.');
        $data=json_encode(['run_id'=>$this->run(),'email'=>$email,'id'=>$id],JSON_THROW_ON_ERROR);
        try { if (fwrite($handle,$data)!==strlen($data) || !fflush($handle)) throw new RuntimeException('Challenge receipt uncertain.'); }
        finally { fclose($handle); }
        return $bytes;
    }
}

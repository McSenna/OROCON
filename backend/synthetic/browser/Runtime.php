<?php
declare(strict_types=1);
if (!in_array(PHP_SAPI,['cli','cli-server'],true)) { http_response_code(403); exit; }

/** Prerequisite-only local runtime. No fixture creation or mutation unlock. */
final class Phase6bRuntime
{
    private function __construct(private string $root,private array $config) {}
    public static function load(string $path): self
    {
        $root=realpath($path);$uploads=realpath(dirname(__DIR__,2).'/uploads_func_test');
        if (!$root || !$uploads || dirname($root)!==$uploads || is_link($path)
            || !preg_match('/^phase6b_operator_([a-f0-9]{32})$/D',basename($root),$match)) throw new RuntimeException('Private runtime refused.');
        foreach (['runtime.json','sessions','mailbox'] as $name) {
            if (!file_exists($root.'/'.$name) || is_link($root.'/'.$name)) throw new RuntimeException('Private storage refused.');
        }
        $config=json_decode((string)file_get_contents($root.'/runtime.json'),true,512,JSON_THROW_ON_ERROR);
        if (($config['run_id']??null)!==$match[1] || ($config['mutations_approved']??null)!==false
            || !is_array($config['accounts']??null) || count($config['accounts'])!==0) throw new RuntimeException('Prerequisite-only runtime refused.');
        return new self($root,$config);
    }
    public function accountCount(): int { return count($this->config['accounts']); }
    public function allowsMethod(string $method): bool { return in_array($method,['GET','HEAD','OPTIONS'],true); }
    public function root(): string { return $this->root; }
    public function connect(): array
    {
        require_once dirname(__DIR__,2).'/helpers/func_test_guard.php';
        $config=oroconnect_func_boot();
        if ($config['db_host']!=='127.0.0.1') throw new RuntimeException('Functional host refused.');
        require_once dirname(__DIR__,2).'/config/database.php';
        $pdo=getDatabase();
        $identity=$pdo->query('SELECT DATABASE() AS name,@@port AS port,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
        if ($identity['name']!=='oroconnect_func_test' || (int)$identity['port']!==3307
            || strtolower(str_replace('\\','/',$identity['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') throw new RuntimeException('Functional SQL identity refused.');
        return ['name'=>$identity['name'],'host'=>'127.0.0.1','port'=>3307,'datadir'=>$identity['datadir']];
    }
    public function requireInertProcess(): void
    {
        if (extension_loaded('curl') || extension_loaded('sockets') || filter_var(ini_get('allow_url_fopen'),FILTER_VALIDATE_BOOLEAN)) throw new RuntimeException('Network-capable process refused.');
        foreach (['mail','fsockopen','pfsockopen','stream_socket_client','socket_create','socket_connect'] as $name)
            if (function_exists($name)) throw new RuntimeException('Native delivery must be disabled.');
        if (realpath((string)ini_get('session.save_path'))!==realpath($this->root.'/sessions')) throw new RuntimeException('Private sessions required.');
    }
    public function configure(): void
    {
        foreach ([
            'OROCONNECT_ENV'=>'testing','OROCONNECT_API_ORIGIN'=>'http://localhost:8765',
            'OROCONNECT_CORS_ORIGINS'=>'http://localhost:5173','OROCONNECT_TRUSTED_PROXIES'=>'',
            'OROCONNECT_SMTP_HOST'=>'localhost','OROCONNECT_SMTP_PORT'=>'2525',
            'OROCONNECT_SMTP_USERNAME'=>'local-inert-only','OROCONNECT_SMTP_PASSWORD'=>'local-inert-only',
            'OROCONNECT_SMTP_FROM_EMAIL'=>'no-reply@phase6b.test','OROCONNECT_SMTP_FROM_NAME'=>'Local synthetic acceptance',
            'OROCONNECT_SMS_API_KEY'=>'local-inert-only','OROCONNECT_SMS_DEVICE_ID'=>'local-inert-device',
        ] as $key=>$value) putenv($key.'='.$value);
        putenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG');
    }
    public function safeMetadata(): array
    {
        return ['run_id'=>$this->config['run_id'],'mutations'=>'locked','accounts'=>$this->accountCount(),
            'transport'=>['smtp'=>'inert','sms'=>'inert','external_delivery'=>false],
            'operator_mailbox'=>'private_files_only_no_HTTP_endpoint','cookie'=>'oroconnect_func_session',
            'csrf'=>'existing_session_bound_guard','automatic_approval'=>'unchanged_not_activated'];
    }
    public function captureMail(string $recipient,string $subject,#[SensitiveParameter] string $body): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_.+-]+@(?:[a-zA-Z0-9-]+\.)*(?:invalid|test)$/D',$recipient)) throw new RuntimeException('Synthetic recipient required.');
        $channel=match($subject) {
            'OroConnect Admin Login Verification'=>'admin',
            'OroConnect Registration Verification Code'=>'registration',
            default=>null,
        };
        if ($channel!==null) {
            if (!preg_match('/>\s*(\d{6})\s*</',$body,$match)) throw new RuntimeException('Synthetic capture format refused.');
            $path=$this->root.'/mailbox/'.hash('sha256',strtolower(trim($recipient))).'.json';
            if (is_link($path)) throw new RuntimeException('Capture path refused.');
            $data=json_encode(['channel'=>$channel,'code'=>$match[1],'captured_at'=>gmdate('c')],JSON_THROW_ON_ERROR);
            if (file_put_contents($path,$data,LOCK_EX)!==strlen($data)) throw new RuntimeException('Private capture failed.');
        }
        return true;
    }
}

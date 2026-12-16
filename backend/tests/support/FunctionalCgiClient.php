<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/FunctionalDatabase.php';
final class FunctionalCgiClient
{
    public readonly string $sessionDir;
    private readonly string $ip;
    private array $sessionFiles=[];
    private array $children=[];
    private bool $uncertainChildren=false;
    public function __construct(?string $remoteAddress=null) {
        if ($remoteAddress!==null && $remoteAddress!=='127.0.0.1') throw new RuntimeException('Only fixed loopback test identity is supported.');
        oc05FunctionalDatabase(); $config=oroconnect_func_load_config();
        $this->sessionDir=$config['upload_root'] . '/phase3d_sessions_' . bin2hex(random_bytes(8));
        $this->ip=$remoteAddress??('phase3d-' . bin2hex(random_bytes(12)));
        if (!mkdir($this->sessionDir,0700)) { throw new RuntimeException('Cannot create isolated CGI sessions.'); }
    }
    public function session(array $fields,bool $versioned=true): string {
        AcceptanceExecutionGate::requireLegacy('cgi');
        // Explicit synthetic fixture creation only. Real session restoration
        // never acquires a missing version; negative legacy tests pass false.
        if ($versioned) {
            $owner=(int)($fields['user_id']??$fields['registration_status_user_id']??$fields['pending_admin_2fa']['admin_id']??0);
            if ($owner>0) {
                $s=oc05FunctionalDatabase()->prepare('SELECT auth_version FROM users WHERE id=?');$s->execute([$owner]);$value=$s->fetchColumn();
                if ($value===false) throw new RuntimeException('Synthetic session owner absent.');
                if (isset($fields['pending_admin_2fa'])) {
                    if (!array_key_exists('auth_version',$fields['pending_admin_2fa'])) $fields['pending_admin_2fa']['auth_version']=(string)$value;
                } elseif (!array_key_exists('auth_version',$fields)) $fields['auth_version']=(string)$value;
            }
        }
        $id=bin2hex(random_bytes(24)); $body='';
        foreach ($fields as $key=>$value) { $body.=$key . '|' . serialize($value); }
        file_put_contents($this->sessionDir . '/sess_' . $id,$body);
        $this->sessionFiles[$this->sessionDir . '/sess_' . $id]=true;
        return $id;
    }
    public function mutationProof(string $session=''): array {
        $proof=$this->call('csrf-token','GET',[],$session);$token=$proof['json']['data']['csrf_token']??null;
        if ($proof['status']!==200 || !is_string($token)) throw new RuntimeException('Synthetic CSRF bootstrap failed.');
        return ['token'=>$token,'session'=>$proof['session']?:$session];
    }
    public function open(string $route,string $method='GET',array $payload=[],string $session='',?array $multipart=null,bool $complaintFault=false,?string $adminOtpTest=null,array $identity=[],?string $identityMode=null,?string $passwordFault=null,?array $preparedProof=null): array {
        // Checked again for each launch, including calls on constructor-free probes.
        AcceptanceExecutionGate::requireLegacy('cgi');
        $csrf=null;
        if (in_array($method,['POST','PUT','PATCH','DELETE'],true)) {
            $proof=$preparedProof??$this->mutationProof($session);
            if (!is_string($proof['token']??null) || !preg_match('/^[a-f0-9]{64}$/D',$proof['token']) || !is_string($proof['session']??null)
                || !preg_match('/^[a-zA-Z0-9,-]+$/D',$proof['session']) || !is_file($this->sessionDir.'/sess_'.$proof['session'])) throw new RuntimeException('Synthetic prepared proof refused.');
            $csrf=$proof['token'];$session=$proof['session'];
        }
        $entry=dirname(__DIR__,2) . '/func_test.php';
        if ($complaintFault) $entry=__DIR__ . '/ComplaintFaultEntry.php';
        if ($identityMode!==null) {
            if ($complaintFault || $adminOtpTest!==null || !in_array($identityMode,['capture','insert','update','resident','timeline','commit','false_commit','commit_lost','storage','registration','registration_insert','registration_timeline','id_storage','profile_update','ocr','ocr_failure'],true)) throw new RuntimeException('Invalid identity test mode.');
            $entry=__DIR__ . '/IdentityUploadTestEntry.php';
        }
        if ($adminOtpTest!==null) {
            if ($complaintFault || !in_array($adminOtpTest,['capture','delivery_failure','consume_failure','commit_failure','attempt_failure','issue_failure',
                'login_capture','login_delay','login_lock_probe','login_count_failure','login_write_failure','login_reset_failure','login_lock_failure','login_release_failure','login_commit_failure'],true)) throw new RuntimeException('Invalid administrator test mode.');
            $entry=__DIR__ . '/AdminOtpTestEntry.php';
        }
        if ($passwordFault!==null) {
            if ($complaintFault || $adminOtpTest!==null || $identityMode!==null || !in_array($passwordFault,['update','commit_before','commit_lost'],true)) throw new RuntimeException('Invalid password test mode.');
            $entry=__DIR__.'/PasswordChangeFaultEntry.php';
        }
        $path=explode('?',$route,2); $body=$method==='POST'?json_encode($payload,JSON_THROW_ON_ERROR):'';
        $contentType='application/json';
        if ($multipart!==null) {
            $boundary='Oc08' . bin2hex(random_bytes(16)); $contentType='multipart/form-data; boundary=' . $boundary; $body='';
            foreach ($payload as $key=>$value) $body.="--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n" . $value . "\r\n";
            foreach ($multipart as $file) $body.="--$boundary\r\nContent-Disposition: form-data; name=\"" . ($file['field']??'image') . "\"; filename=\"" . $file['name'] . "\"\r\nContent-Type: " . $file['type'] . "\r\n\r\n" . $file['bytes'] . "\r\n";
            $body.="--$boundary--\r\n";
        }
        $env=array_merge(getenv(),['REDIRECT_STATUS'=>'200','REQUEST_METHOD'=>$method,'SCRIPT_FILENAME'=>$entry,
            'SCRIPT_NAME'=>'/oroconnect/backend/func_test.php','REQUEST_URI'=>'/oroconnect/backend/func_test.php/' . $route,
            'PATH_INFO'=>'/' . $path[0],'QUERY_STRING'=>$path[1]??'','CONTENT_TYPE'=>$contentType,'CONTENT_LENGTH'=>(string)strlen($body),
            'REMOTE_ADDR'=>$this->ip,'HTTP_COOKIE'=>$session===''?'':'oroconnect_func_session=' . $session,'OROCONNECT_ENV'=>'testing','OC08_AUDIT_FAILURE_TEST'=>$complaintFault?'1':'0',
            'OROCONNECT_ADMIN_OTP_TEST'=>$adminOtpTest??'','OROCONNECT_IDENTITY_TEST_MODE'=>$identityMode??'','OROCONNECT_PASSWORD_FAULT'=>$passwordFault??'']);
        if ($csrf!==null) $env['HTTP_X_CSRF_TOKEN']=$csrf;
        if (array_diff(array_keys($identity),['REMOTE_ADDR','HTTP_X_FORWARDED_FOR','HTTP_FORWARDED','HTTP_X_REAL_IP'])) throw new RuntimeException('Invalid synthetic request identity.');
        foreach ($identity as $key=>$value) { if (!is_string($value)) throw new RuntimeException('Invalid synthetic request identity.'); $env[$key]=$value; }
        $cmd=[dirname(PHP_BINARY) . '/php-cgi.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql',
            '-d','extension=mbstring','-d','extension=fileinfo','-d','allow_url_fopen=0',
            '-d','disable_functions=stream_socket_client,fsockopen,pfsockopen,mail,curl_exec','-d','display_errors=0',
            '-d','upload_max_filesize=6M','-d','post_max_size=7M','-d','session.save_path=' . $this->sessionDir,'-f',$entry];
        AcceptanceExecutionGate::requireLegacy('cgi');
        $process=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env,['bypass_shell'=>true]);
        if (!is_resource($process)) { throw new RuntimeException('Could not run guarded CGI request.'); }
        $this->children[get_resource_id($process)]=true;
        $offset=0;
        while ($offset<strlen($body)) {
            $written=fwrite($pipes[0],substr($body,$offset));
            if ($written===false || $written===0) {
                $this->uncertainChildren=true;
                throw new RuntimeException('CGI input incomplete; retain child and fixture evidence.');
            }
            $offset+=$written;
        }
        fclose($pipes[0]); return [$process,$pipes];
    }
    public function finish(array $child): array {
        [$process,$pipes]=$child;
        if (!is_resource($process) || !isset($this->children[get_resource_id($process)])) {
            $this->uncertainChildren=true;
            throw new RuntimeException('Untracked or duplicate CGI completion.');
        }
        $childId=get_resource_id($process);
        $output=stream_get_contents($pipes[1]); $diagnostics=stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $exit=proc_close($process);
        unset($this->children[$childId]);
        if (str_contains($output . $diagnostics,'[2002]') || str_contains($output . $diagnostics,'server has gone away')) {
            $this->uncertainChildren=true;
            throw new RuntimeException('Database unavailable; testing stopped.');
        }
        if ($exit!==0 || !preg_match('/\A(.*?)\r?\n\r?\n(.*)\z/s',$output,$parts)) {
            $this->uncertainChildren=true;
            throw new RuntimeException('CGI request failed; diagnostics suppressed.');
        }
        preg_match('/^Status:\s*(\d+)/mi',$parts[1],$status);
        preg_match_all('/^Set-Cookie:\s*oroconnect_func_session=([^;\r\n]*)/mi',$parts[1],$cookies);
        $this->trackResponseHeaders($parts[1]);
        $cookie=$cookies[1]===[]?'':end($cookies[1]);
        $isJson=preg_match('/^Content-Type:\s*application\/json/mi',$parts[1])===1;
        try { $json=$isJson?json_decode($parts[2],true,512,JSON_THROW_ON_ERROR):null; }
        catch (Throwable $e) { $this->uncertainChildren=true; throw new RuntimeException('CGI outcome undecodable; retain fixture evidence.',0,$e); }
        return ['status'=>(int)($status[1]??200),'json'=>$json,'body'=>$isJson?'':$parts[2],'headers'=>$parts[1],'session'=>$cookie];
    }
    public function call(string $route,string $method='GET',array $payload=[],string $session=''): array {
        return $this->finish($this->open($route,$method,$payload,$session));
    }
    public function multipart(string $route,array $payload,array $files,string $session=''): array {
        return $this->finish($this->open($route,'POST',$payload,$session,$files));
    }
    public function adminOtp(string $route,array $payload=[],string $session='',string $mode='capture'): array {
        return $this->finish($this->open($route,'POST',$payload,$session,null,false,$mode));
    }
    public function passwordFault(array $payload,string $session,string $mode): array {
        return $this->finish($this->open('profile/change-password','POST',$payload,$session,null,false,null,[],null,$mode));
    }
    /** Also used by the registration regression's custom multipart finisher. */
    public function trackResponseHeaders(string $headers): void {
        preg_match_all('/^Set-Cookie:\s*oroconnect_func_session=([^;\r\n]*)/mi',$headers,$cookies);
        foreach ($cookies[1] as $issued) {
            if ($issued!=='' && preg_match('/^[a-zA-Z0-9,-]+$/D',$issued)) $this->sessionFiles[$this->sessionDir.'/sess_'.$issued]=true;
        }
    }
    public function cleanup(bool $preserveReceipt=false): void {
        AcceptanceExecutionGate::requireLegacy('cgi');
        $this->assertQuiescent();
        foreach ($this->sessionFiles as $file=>$_) {
            if (dirname($file)!==$this->sessionDir || is_link($file)) throw new RuntimeException('Unknown session evidence; cleanup refused.');
            if (is_file($file) && !unlink($file)) throw new RuntimeException('Owned session cleanup incomplete.');
        }
        $remaining=array_values(array_diff(scandir($this->sessionDir)?:[],['.','..']));
        if ($preserveReceipt && $remaining===['registration-cleanup.jsonl'] && !is_link($this->sessionDir.'/registration-cleanup.jsonl')) return;
        if ($remaining!==[] || !rmdir($this->sessionDir)) throw new RuntimeException('Unknown session evidence retained; cleanup incomplete.');
    }
    /** Never guess that a failed/unfinished child did not commit. Does not kill it. */
    public function assertQuiescent(): void {
        if ($this->children!==[] || $this->uncertainChildren) {
            throw new RuntimeException('CGI child outcome uncertain; preserve sessions, receipts and database fixtures.');
        }
    }
}

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/../services/RegistrationEmailOtpService.php';
require_once __DIR__ . '/support/SyntheticIdentityImage.php';
require_once __DIR__ . '/support/RegistrationFixtureCleanup.php';

$pdo = oc05FunctionalDatabase();
$nonce = bin2hex(random_bytes(8));
$ip = '127.0.0.1';
$_SERVER['REMOTE_ADDR'] = $ip;
$budget=$pdo->prepare("SELECT COUNT(*) FROM rate_limit_events WHERE scope='registration_submit' AND subject_key=:ip AND created_at>=DATE_SUB(NOW(),INTERVAL 3600 SECOND)");
$budget->execute(['ip'=>RegistrationEmailOtpService::clientIpKey()]);
if ((int)$budget->fetchColumn()+RegistrationFixtureCleanup::requiredIpBudget()>RegistrationEmailOtpService::RATE_IP_MAX_PER_HOUR) {
    throw new RuntimeException('Natural loopback throttle budget is insufficient; wait for expiry. No fixture or history reset.');
}
$csrfClient=new FunctionalCgiClient($ip);
$config=oroconnect_func_load_config();
$cleanup=new RegistrationFixtureCleanup($pdo,$csrfClient->sessionDir,$config['upload_root']);
$emails = [];
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    $checks++; echo 'PASS: ' . $label . PHP_EOL;
};
$fixture = static function () use ($pdo, $nonce, &$emails, $cleanup): array {
    $email = 'oc04-cgi-' . count($emails) . '-' . $nonce . '@example.invalid'; $emails[] = $email;
    $cleanup->reserve($email);
    $cleanup->reserve('different-'.$email);
    $code = '';
    $pdo->beginTransaction();
    $issued = RegistrationEmailOtpService::requestOtp($pdo, $email, static function (string $to, string $value) use (&$code): bool { $code=$value; return true; });
    if (!$issued['ok']) { throw new RuntimeException('Synthetic challenge issue failed.'); }
    if (!$pdo->commit()) throw new RuntimeException('Synthetic challenge commit unconfirmed; preserve evidence.');
    $cleanup->challenge($email,$issued['registration_challenge_id']);
    return [$email, $code, array_intersect_key($issued, array_flip(['registration_challenge_id','registration_attempt_id']))];
};
$open = static function (string $route, array $payload, bool $images = false, string $cookie = '') use ($ip, $nonce, $csrfClient, $cleanup): array {
    preg_match('/oroconnect_func_session=([a-zA-Z0-9,-]+)/',$cookie,$cookieMatch);
    $session=$cookieMatch[1]??'';
    $proof=$csrfClient->call('csrf-token','GET',[],$session);
    $token=$proof['json']['data']['csrf_token']??null;
    if ($proof['status']!==200 || !is_string($token)) throw new RuntimeException('Synthetic CSRF bootstrap failed.');
    $cookie='oroconnect_func_session='.($proof['session']?:$session);
    $boundary = 'Oc04Boundary' . bin2hex(random_bytes(12));
    if ($images) {
        $body = '';
        foreach ($payload as $key=>$value) { $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n"; }
        $png = syntheticIdentityPng();
        foreach (['selfie','government_id'] as $field) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$field\"; filename=\"synthetic.png\"\r\nContent-Type: image/png\r\n\r\n$png\r\n";
        }
        $body .= "--$boundary--\r\n";
        $type = 'multipart/form-data; boundary=' . $boundary;
    } else { $body = json_encode($payload, JSON_THROW_ON_ERROR); $type='application/json'; }
    $entry = dirname(__DIR__) . '/func_test.php';
    $env = array_merge(getenv(), ['REDIRECT_STATUS'=>'200','REQUEST_METHOD'=>'POST','SCRIPT_FILENAME'=>$entry,
        'SCRIPT_NAME'=>'/oroconnect/backend/func_test.php','REQUEST_URI'=>'/oroconnect/backend/func_test.php/' . $route,
        'PATH_INFO'=>'/' . $route,'CONTENT_TYPE'=>$type,'CONTENT_LENGTH'=>(string)strlen($body),'REMOTE_ADDR'=>$ip,
        'HTTP_COOKIE'=>$cookie,'HTTP_X_CSRF_TOKEN'=>$token,'OROCONNECT_ENV'=>'testing',
        'OROCONNECT_AUTO_APPROVAL_TEST_FLAG'=>__DIR__ . '/nonexistent-oc04-' . $nonce]);
    // No external delivery is possible, including the post-registration welcome
    // notifications. PDO uses its own driver and stays on the guarded local DB.
    $cmd = [dirname(PHP_BINARY) . '/php-cgi.exe','-n','-d','extension_dir=C:/xampp/php/ext',
        '-d','extension=pdo_mysql','-d','extension=mbstring','-d','extension=fileinfo','-d','allow_url_fopen=0',
        '-d','disable_functions=stream_socket_client,fsockopen,pfsockopen,mail,curl_exec',
        '-d','display_errors=0','-d','session.save_path='.$csrfClient->sessionDir,'-f',$entry];
    $request=$route==='register'?$cleanup->start($payload['email']):null;
    $process = proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    if (!is_resource($process)) { throw new RuntimeException('Could not open CGI test request.'); }
    fwrite($pipes[0],$body); fclose($pipes[0]);
    return [$process,$pipes,$request];
};
$finish = static function (array $child) use ($cleanup,$csrfClient): array {
    [$process,$pipes,$request] = $child;
    $output=stream_get_contents($pipes[1]); $diagnostics=stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit=proc_close($process);
    if ($exit !== 0 || !preg_match('/\A(.*?)\r?\n\r?\n(.*)\z/s',$output,$parts)) {
        throw new RuntimeException('CGI test failed; diagnostics suppressed.');
    }
    $csrfClient->trackResponseHeaders($parts[1]);
    preg_match('/^Status:\s*(\d+)/mi',$parts[1],$status);
    $response=['status'=>(int)($status[1]??200),'json'=>json_decode($parts[2],true,512,JSON_THROW_ON_ERROR)];
    if ($request!==null) $cleanup->finish($request,$response);
    return $response;
};
$call = static fn(string $route,array $payload,bool $images=false,string $cookie=''): array => $finish($open($route,$payload,$images,$cookie));
$payload = static fn(string $email,array $binding): array => array_merge([
    'first_name'=>'OC04 Synthetic','middle_name'=>'Regression','last_name'=>'Fixture','suffix'=>'',
    'name'=>'OC04 Synthetic Regression Fixture','email'=>$email,'phone_number'=>'09000000000',
    'password'=>bin2hex(random_bytes(12)),'id_type'=>'national_id','ocr_data'=>'{}',
],$binding);
$children = [];
$testPassed=false;
try {
    [$email,$code,$binding] = $fixture();
    $verified = $call('register/email-otp/verify',array_merge(['email'=>$email,'otp'=>$code],$binding));
    $check($verified['status']===200 && $verified['json']['success'], 'real verification endpoint accepts attempt owner');
    $foreign = array_replace($binding,['registration_attempt_id'=>bin2hex(random_bytes(32))]);
    $check($call('register',$payload($email,$foreign))['status']===422,'client B registration cannot steal client A proof');
    $check($call('register',$payload('different-' . $email,$binding))['status']===422,'registration endpoint rejects proof for another email');
    $check($call('register',$payload($email,[]),false,'oroconnect_func_session=restoredsyntheticcookie')['status']===422,'restored cookie without attempt cannot register');
    $invalid = array_replace($payload($email,$binding),['password'=>'short']);
    $check($call('register',$invalid)['status']===422,'invalid account input rejected before consumption');
    $check($call('register',$payload($email,$binding))['status']!==200,'missing identity evidence rejects registration');
    $proof = $pdo->prepare('SELECT consumed_at FROM registration_email_otps WHERE id=:id');
    $proof->execute(['id'=>$binding['registration_challenge_id']]);
    $check($proof->fetchColumn()===null,'failed evidence validation rolls back proof consumption');
    $ok = $call('register',$payload($email,$binding),true);
    $check($ok['status']===200 && ($ok['json']['data']['user']['verification_status']??'')==='pending','legitimate multipart registration succeeds and awaits manual review; status=' . $ok['status']);
    $check(in_array($call('register',$payload($email,$binding),true)['status'],[422,429],true),'successful registration proof cannot be replayed');

    [$raceEmail,$raceCode,$raceBinding] = $fixture();
    $check($call('register/email-otp/verify',array_merge(['email'=>$raceEmail,'otp'=>$raceCode],$raceBinding))['status']===200,'concurrent fixture verification succeeds');
    $data = $payload($raceEmail,$raceBinding);
    $children[]=$open('register',$data,true); $children[]=$open('register',$data,true);
    $results=[];
    while ($children) { $results[]=$finish(array_shift($children))['status']; }
    sort($results);
    $check($results===[200,422],'parallel registration requests produce exactly one success');
    $count=$pdo->prepare('SELECT COUNT(*) FROM users WHERE email=:email'); $count->execute(['email'=>$raceEmail]);
    $check((int)$count->fetchColumn()===1,'parallel requests create exactly one user');
    $testPassed=true;
} finally {
    $drained=true;
    foreach ($children as $child) { try { $finish($child); } catch (Throwable $e) { $drained=false; } }
    if (!$drained) throw new RuntimeException('A child outcome is uncertain; preserve the private ownership journal.');
    if ($pdo->inTransaction() && !$pdo->rollBack()) throw new RuntimeException('Rollback unconfirmed; cleanup stopped.');
    try { $cleanup->cleanup(); }
    catch (Throwable $e) { $csrfClient->cleanup(true); throw $e; }
    if ($testPassed) $cleanup->removeCompletedJournal();
    $csrfClient->cleanup(!$testPassed);
}
echo "$checks controller checks passed; synthetic fixtures removed; no external delivery.\n";

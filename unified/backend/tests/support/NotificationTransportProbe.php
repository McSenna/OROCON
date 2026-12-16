<?php
declare(strict_types=1);
namespace PHPMailer\PHPMailer {
    class PHPMailer {
        public const ENCRYPTION_STARTTLS = 'tls';
        public static bool $fail = false;
        public static int $calls = 0;
        public static ?self $last = null;
        public string $Host='', $Username='', $Password='', $SMTPSecure='', $Subject='', $Body='', $ErrorInfo='';
        public int $Port=0;
        public bool $SMTPAuth=false;
        private ?\stdClass $smtp=null;
        public function __construct(bool $exceptions=true) { self::$last=$this; }
        public function isSMTP(): void {}
        public function getSMTPInstance(): \stdClass {return $this->smtp??= (object)['Timelimit'=>300];}
        public function setFrom(string $email,string $name): void {}
        public function addAddress(string $email): void {}
        public function isHTML(bool $html): void {}
        public function send(): bool {
            self::$calls++;
            if (self::$fail) { $this->ErrorInfo=$this->Password . ' ' . $GLOBALS['probeOtp']; throw new \RuntimeException($this->ErrorInfo); }
            return true;
        }
    }
}
namespace {
    if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
    // This process intentionally has no network extension or PDO driver. All
    // transport symbols and audit writes are inert implementations below.
    if (extension_loaded('curl') || extension_loaded('pdo_mysql')) { throw new \RuntimeException('Inert probe environment refused.'); }
    class NotificationLogService {
        public static array $rows=[];
        public static function log(...$row): void { self::$rows[]=$row; }
    }
    foreach (['CURLOPT_URL','CURLOPT_POST','CURLOPT_RETURNTRANSFER','CURLOPT_TIMEOUT','CURLOPT_CONNECTTIMEOUT',
        'CURLOPT_HTTPHEADER','CURLOPT_POSTFIELDS','CURLINFO_HTTP_CODE'] as $i=>$constant) { define($constant,$i+1); }
    $smsCalls=0; $smsMode='success'; $smsOptions=[];
    function curl_init() { return new \stdClass(); }
    function curl_setopt_array($handle,array $options): bool { $GLOBALS['smsOptions']=$options; return true; }
    function curl_exec($handle) {
        $GLOBALS['smsCalls']++;
        if ($GLOBALS['smsMode']==='exception') { throw new \RuntimeException($GLOBALS['probeSecret'] . $GLOBALS['probeOtp']); }
        if ($GLOBALS['smsMode']==='curl') { return false; }
        if ($GLOBALS['smsMode']==='malformed') return '<html>synthetic gateway failure</html>';
        if ($GLOBALS['smsMode']==='empty') return '';
        if ($GLOBALS['smsMode']==='unknown') return '{}';
        if ($GLOBALS['smsMode']==='negative') return '{"data":{"success":false}}';
        if ($GLOBALS['smsMode']==='conflicting') return '{"success":false,"data":{"success":true}}';
        if ($GLOBALS['smsMode']==='legacy') return '{"success":true}';
        return json_encode(['echo'=>$GLOBALS['probeSecret'] . $GLOBALS['probeOtp'],
            'data'=>['success'=>$GLOBALS['smsMode']!=='api']]
            + ($GLOBALS['smsMode']==='api'?['error'=>'synthetic']:[]));
    }
    function curl_errno($handle): int { return 7; }
    function curl_error($handle): string { return $GLOBALS['probeSecret'] . $GLOBALS['probeOtp']; }
    function curl_getinfo($handle,$option): int { return $GLOBALS['smsMode']==='http'?401:200; }
    function curl_close($handle): void {}

    $base=$argv[1]??'';
    if (!str_starts_with(basename($base),'oc5c_config_') || !is_dir($base)) { throw new \RuntimeException('Probe directory refused.'); }
    $probeSecret='s' . bin2hex(random_bytes(24)); $probeOtp=bin2hex(random_bytes(10));
    $log=$base . '/probe.log'; ini_set('error_log',$log); ini_set('log_errors','1'); ini_set('display_errors','0');
    $values=['OROCONNECT_SMTP_HOST'=>'smtp.testing.invalid','OROCONNECT_SMTP_PORT'=>'587',
        'OROCONNECT_SMTP_USERNAME'=>'synthetic-user','OROCONNECT_SMTP_PASSWORD'=>$probeSecret,
        'OROCONNECT_SMTP_FROM_EMAIL'=>'synthetic@testing.invalid','OROCONNECT_SMTP_FROM_NAME'=>'Synthetic',
        'OROCONNECT_SMS_API_KEY'=>$probeSecret,'OROCONNECT_SMS_DEVICE_ID'=>'synthetic-device'];
    foreach ($values as $key=>$value) { putenv($key); }
    file_put_contents($base . '/config/notifications.local.php','<?php return ' . var_export($values,true) . ';');
    require $base . '/helpers/NotificationConfig.php';
    $checks=0;
    $assert=static function(bool $ok,string $label) use (&$checks): void {
        if (!$ok) { throw new \RuntimeException('Notification assertion failed: ' . $label); } $checks++;
    };
    $mail=require $base . '/config/mail.php'; $sms=require $base . '/config/sms.php';
    $assert(array_keys($mail)===['host','port','username','password','from_email','from_name'] && $mail['port']===587,'mail contract');
    $assert(array_keys($sms)===['api_key','device_id'] && $sms['api_key']===$probeSecret,'SMS contract/local load');
    putenv('OROCONNECT_SMTP_PASSWORD=override-value');
    $assert(\NotificationConfig::mail()['password']==='override-value','environment precedence');
    putenv('OROCONNECT_SMTP_PASSWORD=');
    try { \NotificationConfig::mail(); $assert(false,'empty override bypass'); }
    catch (\RuntimeException $e) { $assert(!str_contains($e->getMessage(),$probeSecret),'empty override fails safely'); }
    foreach ($values as $key=>$value) { putenv($key . '=' . $value); }
    foreach ($values as $key=>$value) {
        putenv($key . '=');
        try { str_contains($key,'_SMS_')?\NotificationConfig::sms():\NotificationConfig::mail(); $assert(false,'missing required'); }
        catch (\RuntimeException $e) { $assert(!str_contains($e->getMessage(),$probeSecret),'missing field safe'); }
        putenv($key . '=' . $value);
    }
    foreach (['replace-me','placeholder','your-password',"bad\r\nvalue"] as $invalid) {
        putenv('OROCONNECT_SMTP_PASSWORD=' . $invalid); putenv('OROCONNECT_SMS_API_KEY=' . $invalid);
        foreach (['mail','sms'] as $method) {
            try { \NotificationConfig::$method(); $assert(false,'placeholder accepted'); }
            catch (\RuntimeException $e) { $assert(true,'placeholder/control rejected'); }
        }
    }
    foreach ($values as $key=>$value) { putenv($key . '=' . $value); }
    require $base . '/services/MailService.php'; require $base . '/services/SMSService.php';
    $assert(\MailService::sendWelcomeEmail('synthetic@testing.invalid','Synthetic'),'inert mail success');
    $last=\PHPMailer\PHPMailer\PHPMailer::$last;
    $assert($last->SMTPSecure==='tls' && $last->SMTPAuth && $last->Port===587,'STARTTLS/auth preserved');
    \PHPMailer\PHPMailer\PHPMailer::$fail=true;
    $assert(!\MailService::sendAdminLoginOtp('synthetic@testing.invalid',$probeOtp),'mail transport exception false');
    $combined=json_encode(\NotificationLogService::$rows) . (is_file($log)?file_get_contents($log):'');
    $assert(!str_contains($combined,$probeSecret) && !str_contains($combined,$probeOtp),'mail diagnostics redact secrets/OTP');
    putenv('OROCONNECT_SMTP_PASSWORD='); $calls=\PHPMailer\PHPMailer\PHPMailer::$calls;
    $assert(!\MailService::send('synthetic@testing.invalid','Synthetic','Body') && \PHPMailer\PHPMailer\PHPMailer::$calls===$calls,'missing mail no transport');
    putenv('OROCONNECT_SMTP_PASSWORD=replace-me');
    $assert(!\MailService::send('synthetic@testing.invalid','Synthetic','Body') && \PHPMailer\PHPMailer\PHPMailer::$calls===$calls,'placeholder mail no transport');
    foreach (['success','legacy','http','api','curl','exception','malformed','empty','unknown','negative','conflicting'] as $mode) {
        $smsMode=$mode;
        $assert(\SMSService::send('+639000000000','Synthetic body')===in_array($mode,['success','legacy'],true),'SMS inert outcome ' . $mode);
        $audit=\NotificationLogService::$rows[array_key_last(\NotificationLogService::$rows)];
        $assert($audit[4]===(in_array($mode,['success','legacy'],true)?'success':'failed'),'SMS audit outcome ' . $mode);
        $combined=json_encode(\NotificationLogService::$rows) . (is_file($log)?file_get_contents($log):'');
        $assert(!str_contains($combined,$probeSecret) && !str_contains($combined,$probeOtp),'SMS diagnostics safe ' . $mode);
    }
    $assert(str_starts_with($smsOptions[CURLOPT_URL],'https://api.textbee.dev/'),'HTTPS preserved');
    foreach (['letters','+63badnumber','123','+0000000000','+1234567890123456'] as $invalid) {
        $calls=$smsCalls;
        $assert(!\SMSService::send($invalid,'Synthetic body') && $calls===$smsCalls,'invalid number no transport');
    }
    foreach (['','replace-me'] as $invalid) {
        putenv('OROCONNECT_SMS_API_KEY=' . $invalid); $calls=$smsCalls;
        $assert(!\SMSService::send('+639000000000','Synthetic body') && $smsCalls===$calls,'unconfigured SMS no transport');
    }
    echo "$checks notification configuration/transport checks passed.\n";
}

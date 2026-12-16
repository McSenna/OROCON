<?php
declare(strict_types=1);
namespace {
    if (!defined('OROCONNECT_PHASE6B_INERT_BOOT') || !($GLOBALS['phase6b_runtime']??null) instanceof Phase6bRuntime
        || extension_loaded('curl') || class_exists('PHPMailer\\PHPMailer\\PHPMailer',false)) { http_response_code(403); exit; }
}
namespace PHPMailer\PHPMailer {
    /** No network code; shadows only this isolated process's mail dependency. */
    if (!class_exists(PHPMailer::class,false)) {
    final class PHPMailer {
        public const ENCRYPTION_STARTTLS='tls';
        public string $Host='', $Username='', $Password='', $SMTPSecure='', $Subject='', $Body='', $ErrorInfo='';
        public int $Port=0;public bool $SMTPAuth=false;private ?string $recipient=null;
        public function __construct(bool $exceptions=true) {}
        public function isSMTP(): void {}
        public function setFrom(string $email,string $name=''): void { if ($email!=='no-reply@phase6b.test') throw new \RuntimeException('Inert sender required.'); }
        public function addAddress(string $email): void {
            if ($this->recipient!==null || !preg_match('/^[a-zA-Z0-9_.+-]+@(?:[a-zA-Z0-9-]+\.)*(?:invalid|test)$/D',$email)) throw new \RuntimeException('Synthetic recipient required.');
            $this->recipient=$email;
        }
        public function isHTML(bool $html): void {}
        public function send(): bool {
            if ($this->Host!=='localhost' || $this->Port!==2525 || $this->Username!=='local-inert-only' || $this->Password!=='local-inert-only' || $this->recipient===null) throw new \RuntimeException('Inert configuration required.');
            return $GLOBALS['phase6b_runtime']->captureMail($this->recipient,$this->Subject,$this->Body);
        }
    }
    }
}
namespace {
    foreach (['CURLOPT_URL','CURLOPT_POST','CURLOPT_RETURNTRANSFER','CURLOPT_TIMEOUT','CURLOPT_CONNECTTIMEOUT','CURLOPT_HTTPHEADER','CURLOPT_POSTFIELDS','CURLINFO_HTTP_CODE'] as $i=>$constant) define($constant,$i+1);
    if (!function_exists('curl_init')) {
    function curl_init() { return (object)['options'=>[]]; }
    function curl_setopt_array($handle,array $options): bool { $handle->options=$options;return true; }
    function curl_exec($handle) {
        $options=$handle->options;
        if (($options[CURLOPT_URL]??null)!=='https://api.textbee.dev/api/v1/gateway/devices/local-inert-device/send-sms') throw new RuntimeException('Inert SMS target required.');
        $payload=json_decode($options[CURLOPT_POSTFIELDS]??'',true,512,JSON_THROW_ON_ERROR);
        if (($payload['recipients']??null)!==['+639000000000']) throw new RuntimeException('Synthetic phone required.');
        return '{"synthetic":true}';
    }
    function curl_getinfo($handle,$option): int { return 200; }
    function curl_errno($handle): int { return 0; }
    function curl_error($handle): string { return ''; }
    function curl_close($handle): void {}
    }
}

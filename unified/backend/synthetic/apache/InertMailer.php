<?php
declare(strict_types=1);
namespace {
    if(!defined('OROCONNECT_LOCAL_APACHE_ACTIVE') || OROCONNECT_LOCAL_APACHE_ACTIVE!==true
        || !isset($GLOBALS['oroconnect_local_apache_capture']) || class_exists('PHPMailer\\PHPMailer\\PHPMailer',false))throw new \RuntimeException('Inert bootstrap required');
}
namespace PHPMailer\PHPMailer {
    if(!class_exists(PHPMailer::class,false)) {
    /** Contains no SMTP, socket, HTTP, native mail or external process calls. */
    final class PHPMailer {
        public const LOCAL_INERT_TRANSPORT=true;
        public const ENCRYPTION_STARTTLS='tls';
        public string $Host='', $Username='', $Password='', $SMTPSecure='', $Subject='', $Body='', $ErrorInfo='';
        public int $Port=0;
        public bool $SMTPAuth=false;
        private ?string $recipient=null;
        public function __construct(bool $exceptions=true){}
        public function isSMTP():void{}
        public function isHTML(bool $html):void{}
        public function setFrom(string $email,string $name=''):void{if($email!=='no-reply@local.test')throw new \RuntimeException('Inert sender required');}
        public function addAddress(string $email):void{if($this->recipient!==null)throw new \RuntimeException('One synthetic recipient required');$this->recipient=$email;}
        public function send():bool{
            if($this->Host!=='local-inert.invalid'||$this->Port!==2525||$this->Username!=='local-inert'||$this->Password!=='local-inert'||$this->recipient===null)throw new \RuntimeException('Inert transport required');
            \LocalApacheEnvironment::captureAt($GLOBALS['oroconnect_local_apache_capture'],$this->recipient,$this->Subject,$this->Body);
            return true;
        }
    }
    }
}

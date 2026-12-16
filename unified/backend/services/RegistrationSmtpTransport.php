<?php
declare(strict_types=1);
require_once __DIR__.'/kyc/RegistrationRuntimeConfiguration.php';

/** Existing email channel; PHPMailer transport, no new OTP challenge system.
 * Called only by the existing single-use issuer. No messages/secrets are logged.
 */
final class RegistrationSmtpTransport
{
    public function __construct(private readonly array $configuration,private readonly Closure $permit,
        private readonly ?Closure $mailerFactory=null){}
    public static function validate(array $c):void
    {
        if(($c['enabled']??null)!==true||!is_string($c['host']??null)
            ||!preg_match('/^(?:[a-zA-Z0-9-]+\.)+[a-zA-Z]{2,}$/D',$c['host'])
            ||!in_array([$c['port']??null,$c['encryption']??null],[[465,'smtps'],[587,'starttls']],true)
            ||!filter_var($c['from']??null,FILTER_VALIDATE_EMAIL)||!is_string($c['username']??null)||$c['username']===''
            ||!is_string($c['password_file']??null)||!is_string($c['authorization_sha256']??null)
            ||!preg_match('/^[a-f0-9]{64}$/D',$c['authorization_sha256']))
            throw new RuntimeException('REGISTRATION_SMTP_CONFIGURATION_REQUIRED');
    }
    public function deliver(#[SensitiveParameter] string $to,#[SensitiveParameter] string $code):bool
    {
        try{
            self::validate($this->configuration);$c=$this->configuration;
            if(!filter_var($to,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$to)||!preg_match('/^[0-9]{6}$/D',$code))return false;
            $password=RegistrationRuntimeConfiguration::privateBytes($c['password_file'],4096);
            if($password===''||str_contains($password,"\0"))return false;
            ($this->permit)(); // Durable reservation BEFORE the external dispatch.
            if($this->mailerFactory)$mail=($this->mailerFactory)();
            else{
                if(!class_exists('PHPMailer\\PHPMailer\\PHPMailer'))require_once __DIR__.'/../vendor/autoload.php';
                $class='PHPMailer\\PHPMailer\\PHPMailer';$mail=new $class(true);
            }
            $mail->isSMTP();$mail->Host=$c['host'];$mail->Port=$c['port'];$mail->SMTPAuth=true;
            $mail->Username=$c['username'];$mail->Password=$password;
            $mail->SMTPSecure=$c['encryption']==='smtps'?'ssl':'tls';$mail->SMTPAutoTLS=true;
            $mail->SMTPOptions=['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false]];
            $mail->SMTPDebug=0;$mail->Timeout=10;$mail->Timelimit=10;$mail->CharSet='UTF-8';
            $mail->setFrom($c['from'],'OroConnect');$mail->addAddress($to);$mail->isHTML(false);
            $mail->Subject='OroConnect email verification';$mail->Body='Your OroConnect verification code is '.$code.'.';
            return $mail->send()===true;
        }catch(Throwable){return false;}
        finally{unset($password,$mail);}
    }
}

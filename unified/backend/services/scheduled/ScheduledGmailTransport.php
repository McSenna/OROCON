<?php
declare(strict_types=1);
require_once __DIR__.'/ScheduledEmailQueue.php';
require_once __DIR__.'/../DemoAccountPolicy.php';
require_once __DIR__.'/../../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

/**
 * One Gmail STARTTLS handoff. The caller must supply a reviewed private-runtime
 * configuration resolver; no environment, legacy file or automatic fallback.
 * The queue owns durable status/audit writes; this adapter sends no retry.
 */
final class ScheduledGmailTransport implements ScheduledEmailTransport
{
    public function __construct(private Closure $admittedConfiguration,private ?Closure $mailerFactory=null) {}
    public function send(string $recipient,string $subject,string $html): string
    {
        if (strlen($recipient)>255 || filter_var($recipient,FILTER_VALIDATE_EMAIL)===false
            || preg_match('/[\x00-\x20\x7f]/',$recipient) || DemoAccountPolicy::reserved($recipient)
            || preg_match('/@[^@]*\.invalid$/i',$recipient)
            || $subject==='' || strlen($subject)>998 || preg_match('/[\r\n\x00\x7f]/',$subject)
            // htmlspecialchars + nl2br can expand each validated input byte
            // by up to seven bytes. Admit every valid saved-record message.
            || strlen($html)>7*65535) return 'rejected';
        $mail=null;
        try {
            $c=($this->admittedConfiguration)();
            if (!is_array($c) || ($c['host']??null)!=='smtp.gmail.com' || ($c['port']??null)!==587) return 'rejected';
            foreach (['username','password','from_email','from_name'] as $name) {
                if (!is_string($c[$name]??null) || trim($c[$name])==='' || preg_match('/[\x00-\x1f\x7f]/',$c[$name])) return 'rejected';
            }
            if (!filter_var($c['username'],FILTER_VALIDATE_EMAIL) || !filter_var($c['from_email'],FILTER_VALIDATE_EMAIL)) return 'rejected';
            $mail=$this->mailerFactory===null?new PHPMailer(true):($this->mailerFactory)();
            if (!$mail instanceof PHPMailer) return 'rejected';
            $mail->clearAllRecipients();$mail->clearAttachments();$mail->clearCustomHeaders();
            $mail->isSMTP();$mail->Host=$c['host'];$mail->Port=$c['port'];$mail->SMTPAuth=true;
            $mail->Username=$c['username'];$mail->Password=$c['password'];
            $mail->SMTPSecure=PHPMailer::ENCRYPTION_STARTTLS;$mail->SMTPAutoTLS=true;
            $mail->SMTPOptions=['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false]];
            $mail->SMTPDebug=0;$mail->SMTPKeepAlive=false;$mail->Timeout=10;
            $mail->getSMTPInstance()->Timelimit=10;
            $mail->CharSet='UTF-8';$mail->setFrom($c['from_email'],$c['from_name']);$mail->addAddress($recipient);
            $mail->isHTML(true);$mail->Subject=$subject;$mail->Body=$html;$mail->AltBody=html_entity_decode(strip_tags($html),ENT_QUOTES,'UTF-8');
            // False/exception can occur after SMTP DATA. Preserve uncertainty;
            // never reinterpret it as proof that no message was accepted.
            return $mail->send()===true?'accepted':'unknown';
        } catch (Throwable) {
            return 'unknown';
        } finally {
            if ($mail instanceof PHPMailer) {try{$mail->smtpClose();}catch(Throwable){}}
        }
    }
}

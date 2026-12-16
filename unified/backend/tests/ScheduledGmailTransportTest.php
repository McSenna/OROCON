<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[]) exit(2);
require_once __DIR__.'/../services/scheduled/ScheduledGmailTransport.php';
use PHPMailer\PHPMailer\PHPMailer;
final class InertScheduledMailer extends PHPMailer
{
    public int $calls=0,$closes=0;public bool $throws=false,$result=true;
    public function send(): bool {++$this->calls;if($this->throws)throw new RuntimeException('SYNTHETIC_SMTP_UNCERTAINTY');return $this->result;}
    public function smtpClose(): void {++$this->closes;}
}
$checks=0;
$check=static function(bool $value,string $label)use(&$checks):void{if(!$value)throw new RuntimeException('FAIL: '.$label);++$checks;};
// These strings are fictional and stay in an inert PHPMailer subclass. No DNS,
// SMTP socket, private configuration resolver, actual credential or DB is used.
$config=['host'=>'smtp.gmail.com','port'=>587,'username'=>'fixture@example.org','password'=>'SYNTHETIC-NOT-A-CREDENTIAL','from_email'=>'fixture@example.org','from_name'=>'SYNTHETIC OroConnect'];
$mailer=new InertScheduledMailer(true);$reads=0;
$adapter=new ScheduledGmailTransport(static function()use(&$reads,$config):array{++$reads;return $config;},static fn()=>$mailer);
$check($adapter->send('recipient@example.org','SYNTHETIC','<p>SYNTHETIC body</p>')==='accepted','actual adapter reports injected SMTP acceptance');
$check($reads===1&&$mailer->calls===1&&$mailer->closes===1,'one configuration resolution, one inert send, socket closure');
$check($mailer->Host==='smtp.gmail.com'&&$mailer->Port===587&&$mailer->SMTPSecure===PHPMailer::ENCRYPTION_STARTTLS&&$mailer->SMTPAuth,'Gmail authenticated STARTTLS binding');
$check($mailer->SMTPOptions===['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false]],'certificate verification preserved');
$check($mailer->Timeout===10&&$mailer->getSMTPInstance()->Timelimit===10&&$mailer->SMTPDebug===0&&!$mailer->SMTPKeepAlive,'actual SMTP command limit set without an unused dynamic mailer property');
$check(!property_exists($mailer,'Timelimit'),'no false dynamic PHPMailer deadline property');
$check($mailer->CharSet==='UTF-8'&&$mailer->Subject==='SYNTHETIC'&&$mailer->Body==='<p>SYNTHETIC body</p>'&&$mailer->AltBody==='SYNTHETIC body','exact UTF-8 payload and plain alternative');
$expanded=nl2br(htmlspecialchars(str_repeat("\n",65535),ENT_QUOTES,'UTF-8'));
$check($adapter->send('recipient@example.org','SYNTHETIC',$expanded)==='accepted','maximum valid escaped message fits transport byte limit');
$before=$mailer->calls;$check($adapter->send('recipient@example.org','SYNTHETIC',str_repeat('x',7*65535+1))==='rejected'&&$mailer->calls===$before,'oversized HTML refused before transport');
$adapter->send('second@example.org','SYNTHETIC','second');$check(count($mailer->getAllRecipientAddresses())===1&&isset($mailer->getAllRecipientAddresses()['second@example.org']),'reused fixture mailer cannot accumulate previous recipients');
foreach (['invalid','fictional@example.invalid',"recipient@example.org\r\nBcc: other@example.org"]as $to) {
    $before=$mailer->calls;$check($adapter->send($to,'SYNTHETIC','SYNTHETIC')==='rejected'&&$mailer->calls===$before,'invalid or testing-only recipient never reaches SMTP');
}
$before=$mailer->calls;$check($adapter->send('recipient@example.org',"SYNTHETIC\nInjected",'SYNTHETIC')==='rejected'&&$mailer->calls===$before,'header control characters refused');
foreach ([['host'=>'other.invalid'],['port'=>25],['password'=>''],['from_email'=>'invalid'],['username'=>"fixture@example.org\n"]]as $bad) {
    $before=$mailer->calls;$invalid=new ScheduledGmailTransport(static fn()=>array_replace($config,$bad),static fn()=>$mailer);
    $check($invalid->send('recipient@example.org','SYNTHETIC','body')==='rejected'&&$mailer->calls===$before,'unreviewed/invalid SMTP configuration refused');
}
$mailer->result=false;$before=$mailer->calls;$check($adapter->send('recipient@example.org','SYNTHETIC','body')==='unknown'&&$mailer->calls===$before+1,'false send result is uncertain and not retried');
$mailer->throws=true;$before=$mailer->calls;$check($adapter->send('recipient@example.org','SYNTHETIC','body')==='unknown'&&$mailer->calls===$before+1,'exception is uncertain and not retried');
$bad=new ScheduledGmailTransport(static function(){throw new RuntimeException('SYNTHETIC_ADMISSION_DENIED');},static fn()=>$mailer);
$before=$mailer->calls;$check($bad->send('recipient@example.org','SYNTHETIC','body')==='unknown'&&$mailer->calls===$before,'resolver failure cannot reach SMTP or expose diagnostics');
echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'ACTUAL_GMAIL_ADAPTER_WITH_INERT_PHPMAILER','real_smtp_calls'=>0,'private_configurations_read'=>0,'database_connections'=>0,'worker_enabled'=>false]),PHP_EOL;

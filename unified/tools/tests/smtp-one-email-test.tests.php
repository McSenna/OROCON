<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
require_once __DIR__ . '/../smtp-one-email-test.php';
$checks=0;
$check=static function(bool $ok) use (&$checks): void { ++$checks; if (!$ok) throw new RuntimeException('SYNTHETIC_SMTP_TEST_FAILED'); };
$refused=static function(callable $f) use ($check): void { $denied=false;try{$f();}catch(Throwable){$denied=true;}$check($denied); };
$check(oroSmtpMain(['test'])===78);
$check(oroSmtpMain(['test','--unapproved-mode',str_repeat('0',64)])===78);
$observer=new OroSmtpObservation();
$check($observer->summary(false)['smtp_authentication_confirmed']===false);
$check($observer->summary(false)['inbox_receipt']==='NOT_OBSERVED');
$check($observer->summary(false)['registration_otp_verification']==='NOT_RUN');
$check($observer->summary(false)['retry_permitted']===false);
$refused(static fn()=>$observer->connect('other.invalid',587,10));
$check($observer->connections===1);
$refused(static fn()=>$observer->connect('smtp.gmail.com',587,10)); // no retry after first refused connection
$refused(static fn()=>(new OroSmtpObservation())->authenticate(ORO_SMTP_ADDRESS,'FICTIONAL','LOGIN'));
$refused(static fn()=>(new OroSmtpObservation())->data('FICTIONAL'));
$observer=new OroSmtpObservation();
$observer->connections=1;$observer->authAttempts=1;$observer->dataAttempts=1;
$observer->tlsConfirmed=true;$observer->authConfirmed=true;$observer->dataAccepted=true;
$check($observer->summary(true)['status']==='SMTP_ACCEPTED_NOT_INBOX_CONFIRMED');
$check($observer->summary(false)['status']==='STOP_UNCONFIRMED_DO_NOT_RETRY');
$observer->dataAccepted=false;
$check($observer->summary(false)['data_outcome_uncertain']===true);
$observer->authConfirmed=false;
$check($observer->summary(false)['smtp_authentication_confirmed']===false);
$observer->connections=2;$observer->dataAccepted=true;$observer->authConfirmed=true;
$check($observer->summary(true)['status']==='STOP_UNCONFIRMED_DO_NOT_RETRY');

class OroSyntheticSmtp extends OroSmtpObservation
{
    private bool $live=false;
    public bool $fakeAuth=true;
    public bool $fakeData=true;
    public function connected(){return $this->live;}
    public function connect($host,$port=null,$timeout=30,$options=[]){++$this->connections;$this->live=true;return true;}
    public function hello($host=''){return true;}
    public function getServerExt($name){return $name==='STARTTLS'?true:($name==='AUTH'?['LOGIN']:false);}
    public function startTLS(){$this->tlsConfirmed=true;return true;}
    public function authenticate($username,#[SensitiveParameter] $password,$authtype=null,$OAuth=null){++$this->authAttempts;$this->authConfirmed=$this->fakeAuth;return $this->fakeAuth;}
    public function mail($from){return true;}
    public function recipient($address,$dsn=''){return true;}
    public function data(#[SensitiveParameter] $body){++$this->dataAttempts;$this->dataAccepted=$this->fakeData;return $this->fakeData;}
    public function quit($close_on_error=true){$this->live=false;return true;}
    public function close(){$this->live=false;}
}
$directory=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-smtp-offline-'.bin2hex(random_bytes(8));
if (!mkdir($directory,0700)) throw new RuntimeException('SYNTHETIC_DIRECTORY_FAILED');
$password=$directory.DIRECTORY_SEPARATOR.'fictional-password.txt';
$f=fopen($password,'xb');fwrite($f,'TestOnly12345678');$check(fflush($f) && fsync($f));fclose($f);chmod($password,0600);
try {
    $c=['enabled'=>true,'host'=>'smtp.gmail.com','port'=>587,'encryption'=>'starttls','from'=>ORO_SMTP_ADDRESS,
        'username'=>ORO_SMTP_ADDRESS,'password_file'=>$password,'authorization_sha256'=>str_repeat('a',64)];
    $fake=new OroSyntheticSmtp();$mail=null;$permits=0;
    $transport=new RegistrationSmtpTransport($c,static function() use (&$permits):void{++$permits;},
        static function() use ($fake,&$mail){return $mail=new OroSmtpDiagnosticMail($fake,str_repeat('b',32));});
    $check($transport->deliver(ORO_SMTP_ADDRESS,'123456'));
    $check($permits===1 && $fake->connections===1 && $fake->authAttempts===1 && $fake->dataAttempts===1);
    $check($fake->summary(true)['status']==='SMTP_ACCEPTED_NOT_INBOX_CONFIRMED');
    $check($mail->Host==='smtp.gmail.com' && $mail->Port===587 && $mail->AuthType==='LOGIN');
    $check($mail->SMTPOptions['ssl']===['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false,'cafile'=>ORO_SMTP_CA]);
    $check($mail->SMTPDebug===0 && !$mail->SMTPKeepAlive);
    $check($fake->Timelimit===10 && $mail->Timelimit===10);
    $check($mail->getToAddresses()===[[ORO_SMTP_ADDRESS,'']] && $mail->getCcAddresses()===[] && $mail->getBccAddresses()===[]);
    $check($mail->Subject==='OroConnect SMTP test - development only');
    $check(str_contains($mail->Body,'Delivery test only.') && str_contains($mail->Body,'cannot verify registration'));
    $check(!str_contains($mail->Body,'TestOnly12345678'));
    $check(!str_contains(json_encode($fake->summary(true)),'123456'));
    $refused(static fn()=>$mail->send());
    $check($fake->dataAttempts===1);
    $bad=new OroSmtpDiagnosticMail(new OroSyntheticSmtp(),str_repeat('c',32));
    $refused(static fn()=>$bad->send());
    $denied=new OroSyntheticSmtp();$denied->fakeAuth=false;
    $transport=new RegistrationSmtpTransport($c,static function():void{},static fn()=>new OroSmtpDiagnosticMail($denied,str_repeat('d',32)));
    $check(!$transport->deliver(ORO_SMTP_ADDRESS,'123456'));
    $check(!$denied->authConfirmed && $denied->dataAttempts===0);
    $uncertain=new OroSyntheticSmtp();$uncertain->fakeData=false;
    $transport=new RegistrationSmtpTransport($c,static function():void{},static fn()=>new OroSmtpDiagnosticMail($uncertain,str_repeat('e',32)));
    $check(!$transport->deliver(ORO_SMTP_ADDRESS,'123456'));
    $check($uncertain->authConfirmed && $uncertain->summary(false)['data_outcome_uncertain']);
    $noDispatch=new OroSyntheticSmtp();
    $transport=new RegistrationSmtpTransport($c,static function():void{throw new RuntimeException('FICTIONAL_PRIVATE_ERROR');},static fn()=>new OroSmtpDiagnosticMail($noDispatch,str_repeat('f',32)));
    $check(!$transport->deliver(ORO_SMTP_ADDRESS,'123456'));
    $check($noDispatch->connections===0 && $noDispatch->dataAttempts===0);
} finally { unlink($password);rmdir($directory); }
echo json_encode(['status'=>'PASS','checks'=>$checks,'actual_credentials_read'=>false,'actual_smtp_connections'=>0,
    'database_connections'=>0,'provider_calls'=>0,'real_delivery'=>'NOT_TESTED']),PHP_EOL;

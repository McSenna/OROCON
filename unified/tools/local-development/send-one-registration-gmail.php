<?php
declare(strict_types=1);
// CLI only,one protected pending-registration code,one exact existing Gmail mailbox.
if(PHP_SAPI!=='cli'||count($argv)!==3)exit(78);
$B=dirname(__DIR__,2);require_once $B.'/backend/services/RegistrationMailAcceptance.php';
$observer=null;$attempt=false;$policy=null;
try{
 if(PDO::getAvailableDrivers()!==[]||!extension_loaded('openssl')||!preg_match('/^[a-f0-9]{64}$/D',$argv[2]))throw new RuntimeException();
 $raw=RegistrationRuntimeConfiguration::privateBytes($argv[1],16384);if(!hash_equals(hash('sha256',$raw),$argv[2]))throw new RuntimeException();
 $policy=json_decode($raw,true,12,JSON_THROW_ON_ERROR);RegistrationMailAcceptance::validate($policy,time());
 if(!hash_equals(hash_file('sha256',__FILE__),$policy['sender_source_sha256'])||!hash_equals(hash_file('sha256',$B.'/tools/smtp-one-email-test.php'),$policy['smtp_helper_sha256']))throw new RuntimeException();
 require_once $B.'/tools/smtp-one-email-test.php'; // Definitions only: consumed old diagnostic main is NOT called.
 if(!hash_equals($policy['mailbox_sha256'],hash('sha256',strtolower(ORO_SMTP_ADDRESS))))throw new RuntimeException();
 $dir=realpath($policy['private_directory']);if(!$dir||is_link($policy['private_directory'])||basename($dir)!=='genuine-registration-mail-r1'||dirname($argv[1])!==$dir)throw new RuntimeException();
 $input=json_decode(RegistrationRuntimeConfiguration::privateBytes($dir.'/DISPATCH-INPUT.PRIVATE.json',4096),true,8,JSON_THROW_ON_ERROR);
 if(($input['reference']??null)!==$policy['reference']||strtolower($input['email']??'')!==strtolower(ORO_SMTP_ADDRESS)||!preg_match('/^[0-9]{6}$/D',$input['code']??''))throw new RuntimeException();
 oroSmtpCredentialMetadata();$f=fopen($dir.'/ATTEMPT.json','xb');if(!$f)throw new RuntimeException();
 try{$b=json_encode(['status'=>'ONE_REGISTRATION_GMAIL_ATTEMPT_RESERVED','reference'=>$policy['reference'],'issued_at'=>gmdate('c'),'max_messages'=>1,'automatic_retry'=>false]);if(fwrite($f,$b)!==strlen($b)||!fflush($f)||!fsync($f))throw new RuntimeException();}finally{fclose($f);}$attempt=true;
 $observer=new OroSmtpObservation();$permits=0;
 $mail=new class(true) extends \PHPMailer\PHPMailer\PHPMailer {
  public string $reference='';public function send(){
   if($this->Subject!=='OroConnect email verification'||$this->getToAddresses()!==[[ORO_SMTP_ADDRESS,'']]||!preg_match('/^Your OroConnect verification code is [0-9]{6}\.$/D',$this->Body))throw new RuntimeException();
   $this->SMTPOptions['ssl']['cafile']=ORO_SMTP_CA;$this->addCustomHeader('X-OroConnect-Registration-Test-ID',$this->reference);return parent::send();
  }
 };
 $mail->reference=$policy['reference'];$mail->AuthType='LOGIN';$mail->setSMTPInstance($observer);
 $transport=new RegistrationSmtpTransport(['enabled'=>true,'host'=>'smtp.gmail.com','port'=>587,'encryption'=>'starttls','from'=>ORO_SMTP_ADDRESS,'username'=>ORO_SMTP_ADDRESS,
  'password_file'=>ORO_SMTP_PRIVATE.'/smtp-app-password.txt','authorization_sha256'=>$policy['authorization_sha256']],static function()use(&$permits):void{if(++$permits!==1)throw new RuntimeException();},static fn()=>$mail);
 $sent=$transport->deliver(ORO_SMTP_ADDRESS,$input['code']);$seen=$observer->summary($sent);$accepted=$seen['status']==='SMTP_ACCEPTED_NOT_INBOX_CONFIRMED';
 $result=['status'=>$accepted?'REGISTRATION_GMAIL_SMTP_ACCEPTED_INBOX_PENDING':'REGISTRATION_GMAIL_STOP_PRESERVE_NO_RETRY','reference'=>$policy['reference'],'tls_confirmed'=>$seen['tls_confirmed'],'smtp_authentication_confirmed'=>$seen['smtp_authentication_confirmed'],'smtp_data_acceptance_confirmed'=>$seen['smtp_data_acceptance_confirmed'],
  'message_attempts'=>$seen['message_data_attempts'],'actual_inbox_receipt'=>'OWNER_CONFIRMATION_PENDING','database_connections'=>0,'automatic_retry'=>false];
 $f=fopen($dir.'/SMTP-RESULT.json','xb');if(!$f)throw new RuntimeException();try{fwrite($f,json_encode($result,JSON_THROW_ON_ERROR));fflush($f);fsync($f);}finally{fclose($f);}echo json_encode($result),PHP_EOL;exit($accepted?0:1);
}catch(Throwable){echo json_encode(['status'=>'REGISTRATION_GMAIL_STOP_PRESERVE_NO_RETRY','attempt_reserved'=>$attempt,'automatic_retry'=>false]),PHP_EOL;exit(1);}

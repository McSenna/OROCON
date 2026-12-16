<?php
declare(strict_types=1);
require_once __DIR__.'/kyc/RegistrationRuntimeConfiguration.php';

/** One owner-authorized Gmail registration acceptance,never general SMTP activation. */
final class RegistrationMailAcceptance
{
    public static function policy(array $c,bool $current=true):array
    {
        if(($c['environment']??null)!=='isolated-development'||($c['production_enabled']??null)!==false||($c['provider_dispatch_enabled']??null)!==false
            ||($c['mail_transport']??null)!=='fake'||($c['db_host']??null)!=='127.0.0.1'||($c['db_port']??null)!==33975)throw new RuntimeException('REGISTRATION_MAIL_ACCEPTANCE_LOCAL_ONLY');
        $ref=$c['registration_mail_acceptance']??null;
        if(!is_array($ref)||!is_string($ref['path']??null)||!preg_match('/^[a-f0-9]{64}$/D',$ref['sha256']??''))throw new RuntimeException('REGISTRATION_MAIL_ACCEPTANCE_NOT_ADMITTED');
        $raw=RegistrationRuntimeConfiguration::privateBytes($ref['path'],16384);
        if(!hash_equals($ref['sha256'],hash('sha256',$raw)))throw new RuntimeException('REGISTRATION_MAIL_ACCEPTANCE_POLICY_CHANGED');
        $p=json_decode($raw,true,12,JSON_THROW_ON_ERROR);self::validate($p,$current?time():null);
        $root=realpath($c['private_root']);$dir=realpath($p['private_directory']);
        if(!$root||!$dir||is_link($p['private_directory'])||dirname($dir)!==$root||basename($dir)!=='genuine-registration-mail-r1')throw new RuntimeException('REGISTRATION_MAIL_ACCEPTANCE_PRIVATE_DIRECTORY');
        $child=realpath(__DIR__.'/../../tools/local-development/send-one-registration-gmail.php');
        if(!$child||!hash_equals($p['sender_source_sha256'],hash_file('sha256',$child)))throw new RuntimeException('REGISTRATION_MAIL_ACCEPTANCE_SENDER_CHANGED');
        return $p;
    }
    public static function validate(mixed $p,?int $now):void
    {
        if(!is_array($p)||($p['schema']??null)!=='oroconnect.registration-mail-acceptance.v1'||($p['authorized_test_mailbox']??null)!==true
            ||($p['synthetic_identity_only']??null)!==true||($p['max_messages']??null)!==1||($p['automatic_retry']??null)!==false
            ||!is_int($p['issued_at']??null)||!is_int($p['expires_at']??null)||$p['expires_at']<=$p['issued_at']||$p['expires_at']-$p['issued_at']>3600
            ||($now!==null&&($p['issued_at']>$now||$p['expires_at']<=$now)))throw new RuntimeException('REGISTRATION_MAIL_ACCEPTANCE_APPROVAL_REQUIRED');
        foreach(['mailbox_sha256','sender_source_sha256','smtp_helper_sha256','authorization_sha256']as $k)if(!preg_match('/^[a-f0-9]{64}$/D',$p[$k]??''))throw new RuntimeException('REGISTRATION_MAIL_ACCEPTANCE_PIN_REQUIRED');
        if(!preg_match('/^[a-f0-9]{32}$/D',$p['reference']??'')||!is_string($p['private_directory']??null))throw new RuntimeException('REGISTRATION_MAIL_ACCEPTANCE_BINDING_REQUIRED');
    }
    /** Historical test-account admission is retained after mail expiry;dispatch is not. */
    public static function historicalMailboxHash(array $c):?string
    {return isset($c['registration_mail_acceptance'])?self::policy($c,false)['mailbox_sha256']:null;}
    /** Only a resident using the one approved mailbox may supplement fixtures. */
    public static function foreignUserCount(PDO $db,?string $mailbox):int
    {
        if($mailbox===null)return (int)$db->query("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@fixture.invalid' OR role NOT IN ('admin','resident')")->fetchColumn();
        if(!preg_match('/^[a-f0-9]{64}$/D',$mailbox))throw new RuntimeException('REGISTRATION_MAILBOX_BINDING_REQUIRED');
        $q=$db->prepare("SELECT COUNT(*) FROM users WHERE role NOT IN ('admin','resident') OR (email NOT LIKE '%@fixture.invalid' AND (role<>'resident' OR SHA2(LOWER(email),256)<>?))");$q->execute([$mailbox]);return (int)$q->fetchColumn();
    }
    public static function deliver(array $c,#[SensitiveParameter]string $email,#[SensitiveParameter]string $code):bool
    {
        $child=null;$pipes=[];$request=null;
        try{
            $p=self::policy($c);if(!filter_var($email,FILTER_VALIDATE_EMAIL)||!hash_equals($p['mailbox_sha256'],hash('sha256',strtolower($email)))||!preg_match('/^[0-9]{6}$/D',$code))return false;
            $request=$p['private_directory'].'/DISPATCH-INPUT.PRIVATE.json';
            // Reserve before handoff/child startup. Even a startup failure or
            // uncertain outcome cannot silently consume another mail attempt.
            if(is_file($p['private_directory'].'/ATTEMPT.json')||is_file($request))return false;
            $reservation=fopen($p['private_directory'].'/DISPATCH-RESERVED.json','xb');if(!$reservation)return false;
            try{$b=json_encode(['reference'=>$p['reference'],'automatic_retry'=>false,'reserved_at'=>gmdate('c')],JSON_THROW_ON_ERROR);if(fwrite($reservation,$b)!==strlen($b)||!fflush($reservation)||!fsync($reservation))return false;}finally{fclose($reservation);}
            $f=fopen($request,'xb');if(!$f)return false;
            try{$bytes=json_encode(['email'=>$email,'code'=>$code,'reference'=>$p['reference']],JSON_THROW_ON_ERROR);if(fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))return false;}finally{fclose($f);}
            $command=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=openssl','-d','display_errors=0','-d','log_errors=0','-d','zend.exception_ignore_args=1',
                '-d','disable_functions=mail,curl_exec,curl_multi_exec,exec,shell_exec,system,passthru,popen,proc_open',__DIR__.'/../../tools/local-development/send-one-registration-gmail.php',$c['registration_mail_acceptance']['path'],$c['registration_mail_acceptance']['sha256']];
            $child=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__,['SystemRoot'=>getenv('SystemRoot')?:'C:/Windows'],['bypass_shell'=>true,'create_new_console'=>false]);
            if(!is_resource($child))return false;
            fclose($pipes[0]);unset($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$out='';$start=microtime(true);
            do{$out.=stream_get_contents($pipes[1],8193-strlen($out));stream_get_contents($pipes[2],8192);$status=proc_get_status($child);if(strlen($out)>8192||microtime(true)-$start>25){proc_terminate($child);return false;}if($status['running'])usleep(50000);}while($status['running']);
            $out.=stream_get_contents($pipes[1],8193-strlen($out));if(strlen($out)>8192)return false;$r=json_decode($out,true,12,JSON_THROW_ON_ERROR);
            return ($r['status']??null)==='REGISTRATION_GMAIL_SMTP_ACCEPTED_INBOX_PENDING'&&($r['reference']??null)===$p['reference']&&($r['message_attempts']??null)===1;
        }catch(Throwable){return false;}
        finally{
            foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);
            if(is_resource($child))proc_close($child);
            // No OTP remains in the dispatch handoff after the child exits.
            if(is_string($request)&&is_file($request))@unlink($request);
        }
    }
}

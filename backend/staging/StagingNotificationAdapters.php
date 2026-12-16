<?php
declare(strict_types=1);

require_once __DIR__.'/StagingCaptureRetention.php';

final class StagingNotificationAdapters
{
    public static function email(string $to,string $subject,string $body):bool
    {
        if(!self::active() || trim($subject)==='' || strlen($subject)>256
            || preg_match('/[\r\n\x00]/',$subject)===1 || strlen($body)>65536)return false;
        try {
            $config=StagingBootstrap::notificationConfig();
            if(!self::validEmail($to,$config['capture_manifest'],time()))return false;
            $capture=['transport'=>'staging-private-capture','channel'=>'email','recipient'=>$to,'subject'=>$subject,'body'=>$body,'captured_at'=>gmdate('c')];
            return self::write($config['mail_capture_root'],$capture);
        } catch(Throwable $e) { return false; }
    }

    public static function sms(string $recipient,string $message):bool
    {
        if(!self::active() || trim($message)==='' || strlen($message)>8192)return false;
        try {
            $config=StagingBootstrap::notificationConfig();
            $manifest=StagingCaptureRetention::validateManifest($config['capture_manifest']);
            $now=time();
            if($now<$manifest['not_before'] || $now>=$manifest['expires_at'])return false;
            if(!self::isAllowedSmsRecipient($recipient,$config['synthetic_sms_recipients']))return false;
            $capture=['transport'=>'staging-private-capture','channel'=>'sms','recipient'=>$recipient,'message'=>$message,'captured_at'=>gmdate('c')];
            return self::write($config['sms_capture_root'],$capture);
        } catch(Throwable $e) { return false; }
    }

    public static function validEmail(string $email,array $manifest=[],?int $now=null):bool
    {
        return $now!==null && StagingCaptureRetention::allowsEmail($email,$manifest,$now);
    }

    public static function isAllowedSmsRecipient(string $recipient,array $allowlist):bool
    {
        // The one fixed dummy phone also passes public-registration validation.
        // It is capture-only and still requires an explicit private allowlist.
        return preg_match('/^(?:STAGING-SMS-[A-Z0-9_-]{1,48}|09000000000)$/D',$recipient)===1 && in_array($recipient,$allowlist,true);
    }

    private static function active():bool
    {
        return defined('OROCONNECT_STAGING_ACTIVE') && OROCONNECT_STAGING_ACTIVE===true
            && class_exists(StagingBootstrap::class,false);
    }

    private static function write(string $directory,array $capture):bool
    {
        // P1-08: no verified runtime identity/storage/retention implementation.
        // Unconditional refusal precedes every legacy native filesystem action.
        StagingCaptureRetention::requireRuntime();
        StagingBootstrap::assertPrivateDirectory($directory);
        $bytes=json_encode($capture,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        if(strlen($bytes)>70000)return false;
        $name=bin2hex(random_bytes(16)).'.json';
        $path=rtrim($directory,'\\/').DIRECTORY_SEPARATOR.$name;
        if(is_link($path) || file_exists($path))return false;
        $handle=@fopen($path,'x+b');if($handle===false)return false;
        $written=0;$complete=false;
        try {
            while($written<strlen($bytes)){$n=fwrite($handle,substr($bytes,$written));if($n===false || $n===0)break;$written+=$n;}
            $complete=$written===strlen($bytes) && fflush($handle) && (!function_exists('fsync') || fsync($handle));
        } finally { fclose($handle); }
        if(!$complete){@unlink($path);return false;}
        @chmod($path,0600);
        return true;
    }
}

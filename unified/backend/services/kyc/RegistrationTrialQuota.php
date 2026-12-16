<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationRuntimeConfiguration.php';

/** Private, flock-serialized BEFORE-dispatch reservations. No automatic refunds:
 * a lost response/rollback still consumes the grant. Corrupt/empty state denies.
 * Not billing metering; AWS billing controls remain an institutional prerequisite.
 */
final class RegistrationTrialQuota
{
    public function __construct(private readonly string $directory,private readonly array $artifacts){}
    public function reserve(string $kind,string $operation):void
    {
        if(!in_array($kind,['provider','otp'],true)||!preg_match('/^[A-Za-z][A-Za-z0-9]{0,63}$/D',$operation))throw new RegistrationKycException('KYC_DISPATCH_REFUSED',503);
        $a=$this->artifacts;RegistrationRuntimeConfiguration::validate($a,time());
        $dir=realpath($this->directory);
        if(!$dir||is_link($this->directory)||str_contains(strtolower(str_replace('\\','/',$dir)),'/htdocs/'))throw new RegistrationKycException('KYC_QUOTA_STORAGE_REQUIRED',503);
        $pin=$a['pins']['trial'];$path=$dir.DIRECTORY_SEPARATOR.$pin.'.json';
        if(is_link($path))throw new RegistrationKycException('KYC_QUOTA_STORAGE_REQUIRED',503);
        $new=false;$f=@fopen($path,'x+b');
        if($f){$new=true;if(PHP_OS_FAMILY!=='Windows'&&!chmod($path,0600)){fclose($f);throw new RegistrationKycException('KYC_QUOTA_STORAGE_REQUIRED',503);}}
        else $f=@fopen($path,'r+b');
        if(!$f)throw new RegistrationKycException('KYC_QUOTA_STORAGE_REQUIRED',503);
        try{
            if(!flock($f,LOCK_EX|LOCK_NB))throw new RegistrationKycException('KYC_DISPATCH_BUSY',503);
            $stat=fstat($f);$pathstat=lstat($path);
            if(!$stat||!$pathstat||$stat['ino']!==$pathstat['ino']||$stat['dev']!==$pathstat['dev']||$stat['nlink']!==1)throw new RegistrationKycException('KYC_QUOTA_STORAGE_CHANGED',503);
            if($new)$v=['trial_sha256'=>$pin,'provider'=>0,'otp'=>0,'reservations'=>[]];
            else{$raw=stream_get_contents($f,262145);if(!is_string($raw)||strlen($raw)>262144)throw new RuntimeException();$v=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}
            if(($v['trial_sha256']??null)!==$pin||!is_int($v['provider']??null)||!is_int($v['otp']??null)||$v['provider']<0||$v['otp']<0
                ||!is_array($v['reservations']??null)||count($v['reservations'])!==$v['provider']+$v['otp'])throw new RegistrationKycException('KYC_QUOTA_STATE_UNCERTAIN',503);
            $max=$a['trial'][$kind==='provider'?'max_provider_operations':'max_otp_deliveries'];
            if($v[$kind]>=$max)throw new RegistrationKycException('KYC_TRIAL_LIMIT_REACHED',503);
            $v[$kind]++;$v['reservations'][]=['kind'=>$kind,'operation'=>$operation,'at'=>time(),'id'=>bin2hex(random_bytes(16))];
            $body=json_encode($v,JSON_THROW_ON_ERROR);
            rewind($f);if(fwrite($f,$body)!==strlen($body)||!ftruncate($f,strlen($body))||!fflush($f)||(function_exists('fsync')&&!fsync($f)))throw new RegistrationKycException('KYC_QUOTA_STATE_UNCERTAIN',503);
        }catch(RegistrationKycException $e){throw $e;}
        catch(Throwable){throw new RegistrationKycException('KYC_QUOTA_STATE_UNCERTAIN',503);}
        finally{flock($f,LOCK_UN);fclose($f);}
    }
}

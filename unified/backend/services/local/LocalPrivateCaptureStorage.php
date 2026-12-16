<?php
declare(strict_types=1);
require_once __DIR__.'/../kyc/RegistrationKycEvidenceEnvelope.php';

/** Concrete private writer/reader for the existing local capture ports.
 * resolveOwned MUST reauthorize the current pending attempt, consent, retention
 * and reserved capture through the existing server store. Never a request callback.
 * No directory/key creation, database, deletion policy or public file route here.
 */
final class LocalPrivateCaptureStorage
{
    public function __construct(private readonly string $directory,
        private readonly RegistrationKycEvidenceEnvelope $codec,private readonly Closure $resolveOwned,
        private readonly ?Closure $windowsCustody=null,private readonly ?int $ownerUid=null){}

    private function root():void
    {
        clearstatcache(true,$this->directory);$s=@lstat($this->directory);
        $normalized=strtolower(str_replace('\\','/',$this->directory));
        $web=$_SERVER['DOCUMENT_ROOT']??'';
        $web=is_string($web)&&$web!==''?realpath($web):false;
        if(!$s||realpath($this->directory)!==$this->directory||is_link($this->directory)
            ||($s['mode']&0170000)!==0040000||str_contains($normalized,'/htdocs/')
            ||($web!==false&&($normalized===strtolower(str_replace('\\','/',$web))
                ||str_starts_with($normalized,rtrim(strtolower(str_replace('\\','/',$web)),'/').'/'))))
            throw new RegistrationKycException('LOCAL_CAPTURE_PRIVATE_STORAGE_REQUIRED',503);
        if(PHP_OS_FAMILY==='Windows'){
            if($this->windowsCustody===null||($this->windowsCustody)($this->directory)!==true)
                throw new RegistrationKycException('LOCAL_CAPTURE_STORAGE_CUSTODY',503);
        }elseif(($s['mode']&0777)!==0700||$this->ownerUid===null||$this->ownerUid<0||$s['uid']!==$this->ownerUid)
            throw new RegistrationKycException('LOCAL_CAPTURE_STORAGE_CUSTODY',503);
    }

    private function owned(int $user,string $attempt,string $evidence):array
    {
        if($user<1)throw new RegistrationKycException('LOCAL_CAPTURE_OWNERSHIP',403);
        foreach([$attempt,$evidence]as $id)RegistrationIntakePersistenceData::hex($id,32);
        $v=($this->resolveOwned)($user,$attempt,$evidence);
        if(!is_array($v)||array_keys($v)!==['binding','capture']||!is_array($v['binding'])||!is_array($v['capture']))
            throw new RegistrationKycException('LOCAL_CAPTURE_OWNERSHIP',403);
        $b=$v['binding'];$c=$v['capture'];
        RegistrationIntakePersistenceData::keys($b,['user_id','intake_id','revision','attempt_id','evidence_id','purpose']);
        RegistrationIntakePersistenceData::hex($b['intake_id']??null,32);
        RegistrationIntakePersistenceData::hex($c['sha256']??null,64);
        if(($b['user_id']??null)!==$user||($b['attempt_id']??null)!==$attempt||($b['evidence_id']??null)!==$evidence
            ||($b['purpose']??null)!=='liveness_reference'||!is_int($b['revision']??null)||$b['revision']<1
            ||($c['user_id']??null)!==$user||($c['attempt_id']??null)!==$attempt||($c['evidence_id']??null)!==$evidence
            ||!is_int($c['byte_count']??null)||$c['byte_count']<1||$c['byte_count']>4000000
            ||!in_array($c['mime']??null,['image/jpeg','image/png'],true)||!is_bool($c['synthetic_only']??null))
            throw new RegistrationKycException('LOCAL_CAPTURE_OWNERSHIP',403);
        return $v;
    }

    private function path(int $user,string $attempt,string $evidence):string
    {return $this->directory.DIRECTORY_SEPARATOR.hash('sha256','oroconnect.local-capture.v1:'.$user.':'.$attempt.':'.$evidence).'.gcm';}

    private function same(array|false $a,array|false $b):bool
    {
        if(!$a||!$b||($a['mode']&0170000)!==0100000||$a['nlink']!==1)return false;
        foreach(['dev','ino','uid','gid','mode','nlink','size','mtime','ctime']as $k)if($a[$k]!==$b[$k])return false;
        return PHP_OS_FAMILY==='Windows'||(($a['mode']&0777)===0600&&$a['uid']===$this->ownerUid);
    }

    private function authenticate(#[SensitiveParameter]string $envelope,array $owned):void
    {
        $bytes=$this->codec->open($envelope,$owned['binding']);$capture=$owned['capture'];
        if(strlen($bytes)!==$capture['byte_count']||!hash_equals($capture['sha256'],hash('sha256',$bytes)))
            throw new RegistrationKycException('LOCAL_CAPTURE_DIGEST',403);
    }

    public function persist(#[SensitiveParameter]string $envelope,array $binding,array $capture):void
    {
        $this->root();$owned=$this->owned($binding['user_id']??0,$binding['attempt_id']??'',$binding['evidence_id']??'');
        if($owned['binding']!==$binding||$owned['capture']!==$capture)throw new RegistrationKycException('LOCAL_CAPTURE_OWNERSHIP',403);
        $this->authenticate($envelope,$owned);
        $path=$this->path($binding['user_id'],$binding['attempt_id'],$binding['evidence_id']);
        $stream=@fopen($path,'x+b'); // Exclusive: preserve any existing/partial state.
        if(!$stream)throw new RegistrationKycException('LOCAL_CAPTURE_STORAGE_UNCONFIRMED',503);
        try{
            if(!chmod($path,0600))throw new RuntimeException();
            $offset=0;$size=strlen($envelope);
            while($offset<$size){$written=fwrite($stream,substr($envelope,$offset));if($written===false||$written===0)throw new RuntimeException();$offset+=$written;}
            if(!fflush($stream)||!fsync($stream))throw new RuntimeException();
            clearstatcache(true,$path);$s=fstat($stream);
            if(!$this->same($s,lstat($path))||$s['size']!==$size)throw new RuntimeException();
        }catch(Throwable){throw new RegistrationKycException('LOCAL_CAPTURE_STORAGE_UNCONFIRMED',503);}
        finally{fclose($stream);}
    }

    public function read(int $user,string $attempt,string $evidence):string
    {
        $this->root();$owned=$this->owned($user,$attempt,$evidence);$path=$this->path($user,$attempt,$evidence);
        clearstatcache(true,$path);$before=@lstat($path);
        if(!$this->same($before,$before)||$before['size']<1||$before['size']>5340000)
            throw new RegistrationKycException('LOCAL_CAPTURE_STORAGE_UNCONFIRMED',503);
        $stream=@fopen($path,'rb');if(!$stream)throw new RegistrationKycException('LOCAL_CAPTURE_STORAGE_UNCONFIRMED',503);
        try{
            if(!$this->same($before,fstat($stream)))throw new RuntimeException();
            $raw=stream_get_contents($stream,5340001);clearstatcache(true,$path);
            if(!$this->same($before,fstat($stream))||!$this->same($before,lstat($path))||!is_string($raw)||strlen($raw)!==$before['size'])throw new RuntimeException();
        }catch(Throwable){throw new RegistrationKycException('LOCAL_CAPTURE_STORAGE_UNCONFIRMED',503);}
        finally{fclose($stream);}
        $this->authenticate($raw,$owned);return $raw;
    }
}

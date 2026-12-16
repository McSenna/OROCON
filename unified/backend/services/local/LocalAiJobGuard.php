<?php
declare(strict_types=1);

/** One OS lock shared by local vision and text inference. No cloud fallback.
 * Private path/custody/probes are server composition, never HTTP parameters. */
final class LocalAiJobGuard
{
    public function __construct(private readonly string $directory,
        private readonly ?Closure $memoryProbe=null,private readonly ?Closure $windowsCustody=null){}
    public function run(int $requiredMiB,callable $work):mixed
    {
        if($requiredMiB<512)throw new RuntimeException('LOCAL_AI_MEMORY_POLICY');
        $dir=realpath($this->directory);
        if(!$dir||strcasecmp($dir,$this->directory)!==0||is_link($dir)||!is_dir($dir)
            ||str_contains(strtolower(str_replace('\\','/',$dir)),'/htdocs/'))throw new RuntimeException('LOCAL_AI_PRIVATE_LOCK_REQUIRED');
        if(PHP_OS_FAMILY==='Windows'){
            if($this->windowsCustody===null||($this->windowsCustody)($dir)!==true)throw new RuntimeException('LOCAL_AI_CUSTODY_REQUIRED');
        }elseif((fileperms($dir)&0077)!==0)throw new RuntimeException('LOCAL_AI_CUSTODY_REQUIRED');
        $path=$dir.DIRECTORY_SEPARATOR.'local-ai.job.lock';
        if(is_link($path))throw new RuntimeException('LOCAL_AI_LOCK_CHANGED');
        $f=@fopen($path,'x+b');if($f)chmod($path,0600);else $f=@fopen($path,'r+b');
        if(!$f)throw new RuntimeException('LOCAL_AI_LOCK_UNAVAILABLE');
        $locked=false;
        try{
            $s=fstat($f);clearstatcache(true,$path);$l=lstat($path);
            if(!$s||!$l||$s['nlink']!==1||$s['dev']!==$l['dev']||$s['ino']!==$l['ino']
                ||($s['mode']&0170000)!==0100000)throw new RuntimeException('LOCAL_AI_LOCK_CHANGED');
            if(!flock($f,LOCK_EX|LOCK_NB))throw new RuntimeException('LOCAL_AI_BUSY');$locked=true;
            $free=$this->memoryProbe===null?self::availableMiB():($this->memoryProbe)();
            if(!is_int($free)||$free<$requiredMiB)throw new RuntimeException('LOCAL_AI_INSUFFICIENT_MEMORY');
            return $work();
        }finally{if($locked)flock($f,LOCK_UN);fclose($f);}
    }
    public static function availableMiB():int
    {
        if(PHP_OS_FAMILY!=='Linux')return 0; // A reviewed Windows probe must be supplied.
        $raw=@file_get_contents('/proc/meminfo');
        return is_string($raw)&&preg_match('/^MemAvailable:\s+(\d+) kB$/m',$raw,$m)?intdiv((int)$m[1],1024):0;
    }
}

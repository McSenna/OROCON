<?php
declare(strict_types=1);
/** Shared deterministic serialization for private, signed institutional facts.
 * Canonical form rejects duplicate/unknown JSON shape; never logs raw evidence.
 */
final class TrustedFactEnvelope
{
    public static function json(array $v):string{return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
    public static function object(string $raw,int $depth=12):array
    {
        $v=json_decode($raw,true,$depth,JSON_THROW_ON_ERROR);
        if(!is_array($v)||array_is_list($v)||self::json($v)!==$raw)throw new RuntimeException('TRUSTED_FACT_CANONICAL_OBJECT_REQUIRED');
        return $v;
    }
    public static function directory(string $path):string
    {
        $root=realpath($path);$norm=fn($s)=>strtolower(str_replace('\\','/',$s));
        if(!$root||!is_dir($root)||$norm($root)!==$norm($path)||is_link($path)||str_contains($norm($root),'/htdocs/')
            ||(PHP_OS_FAMILY!=='Windows'&&(fileperms($root)&0077)!==0))throw new RuntimeException('TRUSTED_FACT_PRIVATE_DIRECTORY_REQUIRED');
        return $root;
    }
    public static function exclusiveRequest(string $path,array $v):void
    {
        $f=@fopen($path,'xb');if(!$f)throw new RuntimeException('TRUSTED_FACT_DISPATCH_UNCERTAIN');
        try{
            if(PHP_OS_FAMILY!=='Windows'&&!chmod($path,0600))throw new RuntimeException('TRUSTED_FACT_PERMISSIONS');
            $body=self::json($v);
            if(fwrite($f,$body)!==strlen($body)||!fflush($f)||(function_exists('fsync')&&!fsync($f)))throw new RuntimeException('TRUSTED_FACT_DISPATCH_UNCERTAIN');
        }finally{fclose($f);} // Partial/uncertain request is preserved; never overwrite/retry.
    }
}

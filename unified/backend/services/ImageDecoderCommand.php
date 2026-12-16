<?php
declare(strict_types=1);

/** Fixed decoder command construction. No shell lookup or execution here. */
final class ImageDecoderCommand
{
    private static function absolute(string $path): string
    {
        $path=str_replace('\\','/',$path);
        if ($path==='' || preg_match('/[\x00-\x1f]/',$path) || str_contains($path,'..')
            || (!str_starts_with($path,'/') && !preg_match('#^[A-Za-z]:/#D',$path))) {
            throw new InvalidArgumentException('Decoder runtime path unavailable.');
        }
        return rtrim($path,'/');
    }

    public static function executableCandidate(string $os,string $extensionDir,string $binaryDir): string
    {
        $extensionDir=self::absolute($extensionDir);
        if ($os==='Windows') return dirname($extensionDir).'/php.exe';
        if ($os==='Linux') return self::absolute($binaryDir).'/php';
        throw new InvalidArgumentException('Decoder runtime unavailable.');
    }

    public static function arguments(string $binary,string $extensionDir,string $mode=''): array
    {
        if (!in_array($mode,['','--identity-original','--profile-original','--document-quality'],true)) {
            throw new InvalidArgumentException('Decoder mode unavailable.');
        }
        $command=[self::absolute($binary),'-n','-d','extension_dir='.self::absolute($extensionDir),
            '-d','extension=gd','-d','memory_limit=192M','-d','max_execution_time=10',
            '-d','allow_url_fopen=0','-d','allow_url_include=0','-d','display_errors=0',
            '-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec,exec,shell_exec,system,passthru,proc_open,popen',
            __DIR__.'/ComplaintImageDecoder.php'];
        if ($mode!=='') $command[]=$mode;
        return $command;
    }

    /** Resolve trusted installed paths only; PHP_BINARY may be Apache under mod_php. */
    public static function forRuntime(string $mode=''): ?array
    {
        if (!function_exists('proc_open')) return null;
        $extensionDir=realpath((string)ini_get('extension_dir'));
        if ($extensionDir===false) return null;
        try {
            $binary=realpath(self::executableCandidate(PHP_OS_FAMILY,$extensionDir,PHP_BINDIR));
            if ($binary===false || !is_file($binary) || !is_executable($binary)) return null;
            return self::arguments($binary,$extensionDir,$mode);
        } catch (InvalidArgumentException) { return null; }
    }
}

<?php
declare(strict_types=1);

/** Operator-owned, non-secret policy. Never read request headers or environment flags. */
final class SusRegistrationPolicy
{
    public const FILE = '/etc/oroconnect/sus-registration.json';
    public const NORMAL_IP_LIMIT = 10;
    public const SUS_IP_LIMIT = 120;
    public const SUS_GLOBAL_LIMIT = 240;
    public const MAX_WINDOW_SECONDS = 7200;

    public static function evaluate(mixed $config, int $now): array
    {
        $off = ['active'=>false,'ip_limit'=>self::NORMAL_IP_LIMIT,'window_id'=>null,'ends_at'=>null];
        if (!is_array($config) || array_keys($config) !== ['enabled','window_id','starts_at','ends_at']
            || $config['enabled'] !== true || !is_string($config['window_id'])
            || !preg_match('/^[a-f0-9]{32}$/D', $config['window_id'])) return $off;
        $times = [];
        foreach (['starts_at','ends_at'] as $field) {
            $raw = $config[$field];
            if (!is_string($raw) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$raw)) return $off;
            $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$raw,new DateTimeZone('UTC'));
            if (!$date || $date->format('Y-m-d\TH:i:s\Z') !== $raw) return $off;
            $times[$field]=$date->getTimestamp();
        }
        $duration=$times['ends_at']-$times['starts_at'];
        if ($duration<1 || $duration>self::MAX_WINDOW_SECONDS || $now<$times['starts_at'] || $now>=$times['ends_at']) return $off;
        return ['active'=>true,'ip_limit'=>self::SUS_IP_LIMIT,'window_id'=>$config['window_id'],'ends_at'=>$config['ends_at']];
    }

    private static function read(): mixed
    {
        // Root-owned real files/directories only; no group/world write, no
        // environment-selected path, symlink, executable config or OPcache state.
        if (PHP_OS_FAMILY !== 'Linux') return null;
        clearstatcache(true,self::FILE);
        foreach (['/etc','/etc/oroconnect',self::FILE] as $path) {
            $stat=@lstat($path);
            if (!$stat || is_link($path) || $stat['uid']!==0 || ($stat['mode'] & 0022)!==0) return null;
        }
        $stat=@lstat(self::FILE);
        if (($stat['mode'] & 0170000)!==0100000 || ($stat['mode'] & 0007)!==0 || $stat['size']>1024) return null;
        $handle=@fopen(self::FILE,'rb');
        if (!$handle) return null;
        try {
            $opened=fstat($handle);
            if (!$opened || $opened['ino']!==$stat['ino'] || $opened['dev']!==$stat['dev']) return null;
            $raw=stream_get_contents($handle,1025);
            return is_string($raw) && strlen($raw)<=1024 ? json_decode($raw,true,8,JSON_THROW_ON_ERROR) : null;
        } finally { fclose($handle); }
    }

    public static function status(): array
    {
        try { return self::evaluate(self::read(),time()); }
        catch (Throwable) { return self::evaluate(null,time()); }
    }
}

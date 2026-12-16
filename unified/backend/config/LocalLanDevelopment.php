<?php
declare(strict_types=1);

/** Explicit, expiring RFC1918 synthetic-development admission only. */
final class LocalLanDevelopment
{
    public static function privateAddress(mixed $value): bool
    {
        if (!is_string($value) || filter_var($value,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)===false) return false;
        $p=array_map('intval',explode('.',$value));
        return $p[0]===10 || ($p[0]===172 && $p[1]>=16 && $p[1]<=31) || ($p[0]===192 && $p[1]===168);
    }
    public static function profile(array $c,int $now,string|false $enabled): ?array
    {
        if ($enabled!=='1' || ($c['environment']??null)!=='isolated-development'
            || ($c['production_enabled']??null)!==false || ($c['provider_dispatch_enabled']??null)!==false
            || ($c['mail_transport']??null)!=='fake') return null;
        $p=$c['lan_development']??null;
        if (!is_array($p) || ($p['enabled']??null)!==true || ($p['fictional_only']??null)!==true
            || !self::privateAddress($p['host']??null) || !is_int($p['prefix']??null) || $p['prefix']<24 || $p['prefix']>30
            || ($p['api_port']??null)!==33939 || !is_int($p['expires_at']??null)
            || $p['expires_at']<=$now || $p['expires_at']>$now+86400) return null;
        return $p;
    }
    public static function admitted(array $p,array $server): bool
    {
        $remote=$server['REMOTE_ADDR']??null;
        if (!self::privateAddress($remote) || ($server['HTTP_HOST']??null)!==$p['host'].':33939'
            || (string)($server['SERVER_PORT']??'')!=='33939') return false;
        $mask=(0xffffffff << (32-$p['prefix'])) & 0xffffffff;
        return (ip2long($remote)&$mask)===(ip2long($p['host'])&$mask);
    }
}

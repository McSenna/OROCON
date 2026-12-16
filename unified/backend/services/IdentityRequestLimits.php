<?php
declare(strict_types=1);

/** Declaration-only multipart envelope policy; no configuration or database access. */
final class IdentityRequestLimits
{
    public const MAX_MULTIPART_BYTES = 8_388_608;
    public static function iniBytes(string $value): int
    {
        if (!preg_match('/^\s*([0-9]+)\s*([KMG]?)\s*$/iD', $value, $match)) return 0;
        $factor = match (strtoupper($match[2])) { 'K' => 1024, 'M' => 1048576, 'G' => 1073741824, default => 1 };
        return (int) min(PHP_INT_MAX, (float) $match[1] * $factor);
    }
    public static function exceeded(array $server, string $postMaxSize): bool
    {
        $length = $server['CONTENT_LENGTH'] ?? null;
        if (!is_scalar($length) || !preg_match('/^[0-9]+$/D', (string) $length)) return false;
        $configured = self::iniBytes($postMaxSize);
        $limit = $configured > 0 ? min($configured, self::MAX_MULTIPART_BYTES) : self::MAX_MULTIPART_BYTES;
        return (float) $length > $limit;
    }
}

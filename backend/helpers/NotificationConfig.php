<?php
declare(strict_types=1);

/** Fixed local path, explicit process-environment precedence, no legacy fallback. */
final class NotificationConfig
{
    private static function values(array $names): array
    {
        $local = null; $values = [];
        foreach ($names as $name) {
            $value = getenv($name);
            if ($value === false) {
                if ($local === null) {
                    $file = __DIR__ . '/../config/notifications.local.php';
                    $local = is_file($file) ? require $file : [];
                    if (!is_array($local)) { throw new RuntimeException('Notification configuration unavailable.'); }
                }
                $value = $local[$name] ?? '';
            }
            $values[$name] = is_string($value) ? $value : '';
        }
        return $values;
    }

    private static function required(string $value): bool
    {
        return trim($value) !== '' && !preg_match('/[\x00-\x1f\x7f]/', $value)
            && !preg_match('/change[-_ ]?me|placeholder|replace[-_ ]?me|your[-_]|example\.(com|invalid)|<[^>]*>/i', $value);
    }

    public static function mail(): array
    {
        $linuxProfile=getenv('OROCONNECT_LINUX_ACCEPTANCE_PROFILE');
        if (($linuxProfile!==false && $linuxProfile!=='') || defined('OROCONNECT_LINUX_ACCEPTANCE_ACTIVE')) {
            throw new RuntimeException('Linux acceptance provider configuration unavailable.');
        }
        if (defined('OROCONNECT_STAGING_ACTIVE') && OROCONNECT_STAGING_ACTIVE === true) throw new RuntimeException('Provider configuration unavailable in staging.');
        $map = ['host'=>'HOST','port'=>'PORT','username'=>'USERNAME','password'=>'PASSWORD',
            'from_email'=>'FROM_EMAIL','from_name'=>'FROM_NAME'];
        $raw = self::values(array_map(static fn(string $key): string=>'OROCONNECT_SMTP_' . $key,array_values($map)));
        $config = [];
        foreach ($map as $key=>$suffix) { $config[$key] = $raw['OROCONNECT_SMTP_' . $suffix]; }
        foreach ($config as $value) {
            if (!self::required($value)) { throw new RuntimeException('SMTP configuration unavailable.'); }
        }
        if (!preg_match('/\A[a-zA-Z0-9.-]+\z/', $config['host'])
            || !preg_match('/\A[0-9]+\z/', $config['port']) || (int)$config['port']<1 || (int)$config['port']>65535
            || !filter_var($config['from_email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('SMTP configuration unavailable.');
        }
        $config['port'] = (int)$config['port'];
        return $config;
    }

    public static function sms(): array
    {
        $linuxProfile=getenv('OROCONNECT_LINUX_ACCEPTANCE_PROFILE');
        if (($linuxProfile!==false && $linuxProfile!=='') || defined('OROCONNECT_LINUX_ACCEPTANCE_ACTIVE')) {
            throw new RuntimeException('Linux acceptance provider configuration unavailable.');
        }
        if (defined('OROCONNECT_STAGING_ACTIVE') && OROCONNECT_STAGING_ACTIVE === true) throw new RuntimeException('Provider configuration unavailable in staging.');
        $raw = self::values(['OROCONNECT_SMS_API_KEY','OROCONNECT_SMS_DEVICE_ID']);
        $config = ['api_key'=>$raw['OROCONNECT_SMS_API_KEY'],'device_id'=>$raw['OROCONNECT_SMS_DEVICE_ID']];
        foreach ($config as $value) {
            if (!self::required($value)) { throw new RuntimeException('SMS configuration unavailable.'); }
        }
        return $config;
    }
}

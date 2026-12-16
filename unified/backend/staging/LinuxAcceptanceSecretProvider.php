<?php
declare(strict_types=1);
require_once __DIR__.'/LinuxAcceptanceProfile.php';

/** POSIX service-credential metadata only; no DPAPI or secret/file reader. */
final class LinuxAcceptanceSecretProvider
{
    public static function assertMetadata(array $config,array $observed): void
    {
        LinuxAcceptanceProfile::validate($config);
        LinuxAcceptanceProfile::keys($observed,['path','realpath','uid','gid','mode','symlink','size','read_only']);
        if ($observed['path']!==$config['credential_file'] || $observed['realpath']!==$config['credential_file']
            || $observed['uid']!==$config['app_uid'] || $observed['gid']!==$config['app_gid']
            || $observed['mode']!==0400 || $observed['symlink']!==false || $observed['size']!==43
            || $observed['read_only']!==true) throw new RuntimeException('Linux acceptance credential metadata refused.');
    }

    public static function read(#[SensitiveParameter] array $claims=[]): never
    {
        throw new RuntimeException('Linux acceptance protected credential runtime unavailable.');
    }
}

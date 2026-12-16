<?php
declare(strict_types=1);
require_once __DIR__.'/LinuxAcceptanceProfile.php';
require_once __DIR__.'/LinuxAcceptancePdoProvider.php';
require_once __DIR__.'/LinuxAcceptanceSecretProvider.php';

/** Explicit Linux lane. There is no native activation/installation API. */
final class LinuxAcceptanceBootstrap
{
    public static function requireRuntime(#[SensitiveParameter] array $claims=[]): never
    {
        throw new RuntimeException('Independent Linux acceptance runtime and protected storage are unavailable.');
    }

    public static function boot(): void
    {
        if (PHP_OS_FAMILY!=='Linux' || PHP_SAPI!=='apache2handler') {
            throw new RuntimeException('Linux acceptance process unavailable.');
        }
        self::requireRuntime(); // Before env, config, credentials, PDO or sessions.
    }

    public static function database(): PDO { self::requireRuntime(); }
    public static function uploadsRoot(): string { self::requireRuntime(); }
    public static function email(string $to,string $subject,#[SensitiveParameter] string $body): bool { return false; }
    public static function sms(string $recipient,#[SensitiveParameter] string $message): bool { return false; }
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/StagingProcessRunner.php';

/** Reads one DPAPI CurrentUser-protected staging password into PHP memory. */
final class WindowsDpapiSecretProvider
{
    private const GENERIC_FAILURE = 'Staging credential unavailable.';
    private const MAX_OUTPUT_BYTES = 128;
    private const TIMEOUT_SECONDS = 5.0;
    private const EXPECTED_WINDOWS_ROOT = 'c:/windows';
    private const HELPER_SHA256 = 'f053735cb421fdd1cf13445a5a159c4c72fa2e7ff9275c5d2f917703ff601b06';

    public static function read(string $protectedFile): string
    {
        if (PHP_OS_FAMILY !== 'Windows' || !function_exists('proc_open')) {
            self::fail();
        }

        $canonicalProtectedFile = self::canonicalRegularFile($protectedFile);
        $helper = __DIR__ . DIRECTORY_SEPARATOR . 'Read-StagingDbSecret.ps1';
        $canonicalHelper = self::canonicalRegularFile($helper);
        if ($canonicalProtectedFile === null || $canonicalHelper === null) {
            self::fail();
        }
        self::assertHelperIntegrity($canonicalHelper, $helper, self::HELPER_SHA256);

        $windowsRoot = getenv('SystemRoot');
        if (!is_string($windowsRoot) || $windowsRoot === '') {
            self::fail();
        }
        $canonicalWindowsRoot = realpath($windowsRoot);
        if ($canonicalWindowsRoot === false
            || self::normalizePath($canonicalWindowsRoot) !== self::normalizePath($windowsRoot)
            || self::normalizePath($canonicalWindowsRoot) !== self::EXPECTED_WINDOWS_ROOT
        ) {
            self::fail();
        }

        $powershellPath = rtrim($canonicalWindowsRoot, '\\/')
            . DIRECTORY_SEPARATOR . 'System32'
            . DIRECTORY_SEPARATOR . 'WindowsPowerShell'
            . DIRECTORY_SEPARATOR . 'v1.0'
            . DIRECTORY_SEPARATOR . 'powershell.exe';
        $canonicalPowerShell = self::canonicalRegularFile($powershellPath);
        if ($canonicalPowerShell === null) {
            self::fail();
        }

        $output = StagingProcessRunner::run(
            [$canonicalPowerShell, '-NoLogo', '-NoProfile', '-NonInteractive', '-File', $canonicalHelper, $canonicalProtectedFile],
            ['SystemRoot' => $canonicalWindowsRoot, 'WINDIR' => $canonicalWindowsRoot],
            dirname($canonicalHelper),
            self::TIMEOUT_SECONDS,
            self::MAX_OUTPUT_BYTES
        );

        if (!self::isValidSecretOutput($output)) {
            if ($output !== '') {
                if (function_exists('sodium_memzero')) {
                    try {
                        sodium_memzero($output);
                    } catch (Throwable) {
                        // Best effort only; do not replace the generic failure.
                    }
                }
                unset($output);
            }
            self::fail();
        }
        return $output;
    }

    private static function isValidSecretOutput(string $output): bool
    {
        return strlen($output) === 43 && preg_match('/^[A-Za-z0-9_-]{43}$/D', $output) === 1;
    }

    /** Testable integrity gate; paths are compared after canonicalization. */
    public static function assertHelperIntegrity(string $candidate, string $expectedPath, string $expectedSha256): void
    {
        $canonicalCandidate = self::canonicalRegularFile($candidate);
        $canonicalExpected = self::canonicalRegularFile($expectedPath);
        if ($canonicalCandidate === null || $canonicalExpected === null
            || self::normalizePath($canonicalCandidate) !== self::normalizePath($canonicalExpected)
            || preg_match('/^[a-f0-9]{64}$/D', $expectedSha256) !== 1
        ) {
            self::fail();
        }
        $actualHash = @hash_file('sha256', $canonicalCandidate);
        if (!is_string($actualHash) || !hash_equals($expectedSha256, strtolower($actualHash))) {
            self::fail();
        }
    }

    private static function canonicalRegularFile(string $path): ?string
    {
        $canonical = realpath($path);
        if ($canonical === false || !is_file($canonical) || is_link($path)
            || self::normalizePath($canonical) !== self::normalizePath($path)
        ) {
            return null;
        }
        return $canonical;
    }

    private static function fail(): never
    {
        throw new RuntimeException(self::GENERIC_FAILURE);
    }

    private static function normalizePath(string $path): string
    {
        return strtolower(rtrim(str_replace('\\', '/', $path), '/'));
    }
}

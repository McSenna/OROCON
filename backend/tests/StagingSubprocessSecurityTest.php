<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

require_once __DIR__ . '/../staging/StagingProcessRunner.php';
require_once __DIR__ . '/../staging/WindowsDpapiSecretProvider.php';

$helperPath = realpath(__DIR__ . '/../staging/Read-StagingDbSecret.ps1');
if (!is_string($helperPath)) {
    throw new RuntimeException('FAIL: trusted helper fixture path was not canonical');
}
WindowsDpapiSecretProvider::assertHelperIntegrity(
    $helperPath,
    $helperPath,
    'f053735cb421fdd1cf13445a5a159c4c72fa2e7ff9275c5d2f917703ff601b06'
);

$tempFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'oroconnect-helper-integrity-' . bin2hex(random_bytes(8)) . '.ps1';
file_put_contents($tempFile, 'synthetic tampered helper');
try {
    try {
        WindowsDpapiSecretProvider::assertHelperIntegrity($tempFile, $tempFile, str_repeat('0', 64));
        throw new RuntimeException('FAIL: helper hash mismatch was accepted');
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'Staging credential unavailable.') {
            throw $error;
        }
    }
} finally {
    if (is_file($tempFile)) {
        unlink($tempFile);
    }
}

$systemRoot = getenv('SystemRoot');
$powershell = is_string($systemRoot)
    ? rtrim($systemRoot, '\\/') . '\\System32\\WindowsPowerShell\\v1.0\\powershell.exe'
    : '';
if (PHP_OS_FAMILY === 'Windows' && is_file($powershell)) {
    $started = microtime(true);
    try {
        StagingProcessRunner::run(
            [$powershell, '-NoLogo', '-NoProfile', '-NonInteractive', '-Command', 'Start-Sleep -Seconds 5'],
            ['SystemRoot' => $systemRoot, 'WINDIR' => $systemRoot],
            dirname($powershell),
            0.25,
            128
        );
        throw new RuntimeException('FAIL: timed out process returned successfully');
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'Staging credential unavailable.') {
            throw $error;
        }
    }
    if (microtime(true) - $started > 4.0) {
        throw new RuntimeException('FAIL: bounded subprocess timeout exceeded the test ceiling');
    }

    try {
        StagingProcessRunner::run(
            [$powershell, '-NoLogo', '-NoProfile', '-NonInteractive', '-Command', "Write-Output ('X' * 1024)"],
            ['SystemRoot' => $systemRoot, 'WINDIR' => $systemRoot],
            dirname($powershell),
            3.0,
            128
        );
        throw new RuntimeException('FAIL: oversized subprocess output was accepted');
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'Staging credential unavailable.') {
            throw $error;
        }
    }
    echo "PASS: subprocess timeout and helper-integrity checks\n";
} else {
    echo "SKIP: PowerShell subprocess timeout; Windows PowerShell is unavailable\n";
}

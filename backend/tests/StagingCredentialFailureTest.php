<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

require_once __DIR__ . '/../staging/WindowsDpapiSecretProvider.php';

$tempRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'oroconnect-dpapi-failure-' . bin2hex(random_bytes(8));
if (!mkdir($tempRoot, 0700)) {
    throw new RuntimeException('FAIL: isolated temporary fixture could not be created');
}

$checks = 0;
$expectGenericFailure = static function (string $path, string $label) use (&$checks): void {
    try {
        WindowsDpapiSecretProvider::read($path);
        throw new RuntimeException('FAIL: accepted ' . $label);
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'Staging credential unavailable.') {
            throw $error;
        }
        $checks++;
    }
};

try {
    $malformed = $tempRoot . DIRECTORY_SEPARATOR . 'malformed.dpapi';
    file_put_contents($malformed, 'not-a-DPAPI-blob');
    $undecryptable = $tempRoot . DIRECTORY_SEPARATOR . 'undecryptable.dpapi';
    file_put_contents($undecryptable, '01000000' . str_repeat('A', 64));

    $expectGenericFailure($tempRoot . DIRECTORY_SEPARATOR . 'missing.dpapi', 'a missing credential file');
    $expectGenericFailure($malformed, 'a corrupt credential file');
    $expectGenericFailure($undecryptable, 'an undecryptable DPAPI-shaped fixture');
} finally {
    foreach (glob($tempRoot . DIRECTORY_SEPARATOR . '*') ?: [] as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    rmdir($tempRoot);
}

echo 'PASS: ' . $checks . ' generic DPAPI credential failure checks' . PHP_EOL;

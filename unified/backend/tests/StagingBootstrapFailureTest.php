<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

$entry = realpath(__DIR__ . '/../staging/index.php');
if (!is_string($entry)) {
    throw new RuntimeException('FAIL: staging entrypoint not found');
}
$php = PHP_BINARY;
$code = '$_SERVER=[]; require ' . var_export($entry, true) . '; echo "ROUTER_REACHED";';
$pipes = [];
$process = proc_open(
    [$php, '-d', 'display_errors=0', '-r', $code],
    [0 => ['file', 'NUL', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes,
    dirname($entry),
    ['OROCONNECT_STAGING_PROFILE' => 'staging-v1'],
    ['bypass_shell' => true]
);
if (!is_resource($process)) {
    throw new RuntimeException('FAIL: isolated bootstrap child could not start');
}
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
proc_close($process);

$body = is_string($stdout) ? $stdout : '';
if (!str_contains($body, 'Staging API is not ready.') || str_contains($body, 'ROUTER_REACHED')) {
    throw new RuntimeException('FAIL: bootstrap failure was not generic or dispatch continued');
}
if (str_contains((string) $stderr, 'DPAPI') || str_contains((string) $stderr, 'password')) {
    throw new RuntimeException('FAIL: bootstrap failure leaked provider details');
}

echo "PASS: generic staging bootstrap failure stops before router dispatch\n";

<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

require_once __DIR__ . '/../staging/StagingProcessRunner.php';
require_once __DIR__ . '/../staging/WindowsDpapiSecretProvider.php';

$checks = 0;
$skips = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $checks++;
};
$skip = static function (string $message) use (&$skips): void {
    $skips++;
    echo 'SKIP: ' . $message . PHP_EOL;
};
$expectGenericFailure = static function (callable $operation, string $message) use ($check): void {
    try {
        $operation();
        $check(false, $message . ' returned successfully');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'Staging credential unavailable.', $message . ' exposes only a generic error');
    }
};

$method = new ReflectionMethod(WindowsDpapiSecretProvider::class, 'isValidSecretOutput');
$method->setAccessible(true);
$validator = static fn (string $value): bool => $method->invoke(null, $value);
$check($validator(str_repeat('A', 43)), 'accepts a well-formed helper secret');
foreach(['', str_repeat('A', 42), str_repeat('A', 44), str_repeat('!', 43), str_repeat('A', 42) . '!'] as $invalid) {
    $check(!$validator($invalid), 'rejects malformed helper output');
}

if (PHP_OS_FAMILY !== 'Windows') {
    $skip('Windows subprocess failure-path checks require Windows PowerShell.');
    echo 'PASS: ' . $checks . ' checks; SKIP: ' . $skips . PHP_EOL;
    exit(0);
}

$systemRoot = getenv('SystemRoot');
$powershell = is_string($systemRoot)
    ? rtrim($systemRoot, '\\/') . DIRECTORY_SEPARATOR . 'System32' . DIRECTORY_SEPARATOR
        . 'WindowsPowerShell' . DIRECTORY_SEPARATOR . 'v1.0' . DIRECTORY_SEPARATOR . 'powershell.exe'
    : '';
if (!is_string($systemRoot) || $systemRoot === '' || !is_file($powershell)) {
    $skip('Windows PowerShell executable is unavailable.');
    echo 'PASS: ' . $checks . ' checks; SKIP: ' . $skips . PHP_EOL;
    exit(0);
}

$environment = ['SystemRoot' => $systemRoot, 'WINDIR' => $systemRoot];
$workingDirectory = dirname($powershell);
$failureCommand = [$powershell, '-NoLogo', '-NoProfile', '-NonInteractive', '-Command',
    "[Console]::Out.Write('synthetic-secret-marker'); exit 9"];

$expectGenericFailure(
    static fn (): string => StagingProcessRunner::run($failureCommand, $environment, $workingDirectory, 3.0, 128),
    'nonempty output from a failed child'
);
$check(!str_contains('Staging credential unavailable.', 'synthetic-secret-marker'), 'generic exception does not disclose child output');

if (function_exists('sodium_memzero')) {
    $expectGenericFailure(
        static fn (): string => StagingProcessRunner::run($failureCommand, $environment, $workingDirectory, 3.0, 128),
        'failure path with sodium available'
    );
} else {
    $skip('Sodium-available failure path: sodium_memzero is not loaded in this PHP process.');
}

$runnerPath = realpath(__DIR__ . '/../staging/StagingProcessRunner.php');
$phpPath = realpath(PHP_BINARY);
$check(is_string($runnerPath) && is_string($phpPath), 'PHP and runner paths are canonical for disabled-sodium test');
$childCode = 'if(function_exists("sodium_memzero")){exit(5);}'
    . 'require ' . var_export($runnerPath, true) . ';'
    . '$systemRoot=getenv("SystemRoot");$ps=rtrim($systemRoot,"\\/")."\\System32\\WindowsPowerShell\\v1.0\\powershell.exe";'
    . 'try{StagingProcessRunner::run([$ps,"-NoLogo","-NoProfile","-NonInteractive","-Command",'
    . '"[Console]::Out.Write(\'synthetic-secret-marker\'); exit 9"],'
    . '["SystemRoot"=>$systemRoot,"WINDIR"=>$systemRoot],dirname($ps),3.0,128);exit(3);}'
    . 'catch(RuntimeException $e){if($e->getMessage()==="Staging credential unavailable."){echo "GENERIC";exit(0);}echo "NON_GENERIC";exit(4);}';
$pipes = [];
$child = @proc_open(
    [$phpPath, '-n', '-d', 'disable_functions=sodium_memzero', '-r', $childCode],
    [0 => ['file', 'NUL', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes,
    $workingDirectory,
    null,
    ['bypass_shell' => true]
);
$check(is_resource($child), 'starts isolated PHP process with sodium disabled');
$childStdout = stream_get_contents($pipes[1]);
$childStderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$childExit = proc_close($child);
$check($childExit === 0 && $childStdout === 'GENERIC', 'sodium-unavailable failure path returns a generic error (exit=' . $childExit
    . ', stdout-bytes=' . strlen((string) $childStdout) . ', stderr-bytes=' . strlen((string) $childStderr)
    . ', generic=' . (str_contains((string) $childStdout, 'GENERIC') ? 'yes' : 'no')
    . ', undefined-function=' . (str_contains((string) $childStderr, 'undefined function') ? 'yes' : 'no') . ')');
$check(!str_contains((string) $childStdout . (string) $childStderr, 'synthetic-secret-marker'), 'sodium-unavailable path does not disclose child output');
$check(!str_contains((string) $childStderr, 'undefined function'), 'sodium-unavailable path does not raise an undefined-function error');

$tempFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'oroconnect-stage2f-' . bin2hex(random_bytes(8)) . '.txt';
try {
    $started = microtime(true);
    $expectGenericFailure(
        static fn (): string => StagingProcessRunner::run(
            [$powershell, '-NoLogo', '-NoProfile', '-NonInteractive', '-Command', 'Start-Sleep -Seconds 5'],
            $environment,
            $workingDirectory,
            0.25,
            128
        ),
        'timed-out child'
    );
    $check(microtime(true) - $started < 4.0, 'timeout returns within the bounded test ceiling');

    $escapedPath = str_replace("'", "''", $tempFile);
    $timeoutCommand = "Start-Sleep -Milliseconds 1200; [System.IO.File]::WriteAllText('$escapedPath','late')";
    $expectGenericFailure(
        static fn (): string => StagingProcessRunner::run(
            [$powershell, '-NoLogo', '-NoProfile', '-NonInteractive', '-Command', $timeoutCommand],
            $environment,
            $workingDirectory,
            0.2,
            128
        ),
        'child used to verify termination'
    );
    usleep(1500000);
    $check(!file_exists($tempFile), 'timed-out child was terminated before its delayed side effect');
} finally {
    if (is_file($tempFile)) {
        unlink($tempFile);
    }
}

$expectGenericFailure(
    static fn (): string => StagingProcessRunner::run(
        [$powershell, '-NoLogo', '-NoProfile', '-NonInteractive', '-Command', "[Console]::Out.Write('X' * 1024)"],
        $environment,
        $workingDirectory,
        3.0,
        128
    ),
    'oversized helper output'
);

echo 'PASS: ' . $checks . ' checks; SKIP: ' . $skips . PHP_EOL;

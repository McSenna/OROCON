<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

// Subprocesses use -n: no php.ini, PDO driver, application bootstrap or real credentials.
// Only guarded rejection/help/config-validation paths may execute.
$root = dirname(__DIR__);
$cgi = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'php-cgi.exe';
if (!is_file($cgi)) {
    fwrite(STDERR, "php-cgi.exe is required for the independent HTTP guard checks.\n");
    exit(1);
}
$scripts = glob($root . '/scripts/*.php');
$scripts = array_values(array_filter($scripts, static fn(string $file): bool => !str_starts_with(basename($file), '__oc01_')));
$retired = ['e2e_setup_test_database.php', 'e2e_seed_synthetic_fixtures.php', 'e2e_verify_isolation.php',
    'plan_dev_test_cleanup.php', 'execute_approved_dev_cleanup.php'];
$approved = array_merge($retired, ['debug_document_create.php', 'migrate_ocr_logs.php',
    'import_official_masterlist.php', 'test_document_payloads.php']);
foreach ($scripts as $script) {
    if (!in_array(basename($script), $approved, true)) {
        fwrite(STDERR, "Unreviewed utility found; inspect its side effects before adding entry tests.\n");
        exit(1);
    }
}
$environment = getenv();
foreach (array_keys($environment) as $key) {
    if (str_starts_with($key, 'OROCONNECT_') || $key === 'MYSQL_PWD') {
        unset($environment[$key]);
    }
}
$valid = array_merge($environment, [
    'OROCONNECT_TEST_DB_HOST' => '127.0.0.1', 'OROCONNECT_TEST_DB_PORT' => '3307',
    'OROCONNECT_TEST_DB_NAME' => 'oroconnect_func_test',
    'OROCONNECT_TEST_DB_USER' => 'synthetic_test_only',
    'OROCONNECT_TEST_DB_PASS' => 'placeholder-not-a-real-credential',
    'OROCONNECT_MAINTENANCE_ALLOW_WRITES' => '1',
]);
$checks = 0;
$run = static function (array $command, array $env, int $expected, string $marker) use (&$checks): void {
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($process)) { throw new RuntimeException('Could not run safety check.'); }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    $checks++;
    if ($exit !== $expected || !str_contains($output, $marker)
        || str_contains($output, 'Fatal error') || str_contains($output, 'Stack trace')
    ) {
        throw new RuntimeException('Entry check failed for ' . basename($command[2] ?? '') . '; exit=' . $exit);
    }
};
try {
    foreach ($scripts as $script) {
        $run([PHP_BINARY, '-n', $script], $environment, 1,
            in_array(basename($script), $retired, true) ? 'legacy utility is disabled' : 'Explicit maintenance database configuration is required');
        $code = '$_SERVER["SCRIPT_FILENAME"] = "not-a-maintenance-entry"; '
            . '$_SERVER["REQUEST_METHOD"] = "UNCHANGED"; require ' . var_export($script, true) . '; '
            . 'if ($_SERVER["REQUEST_METHOD"] !== "UNCHANGED") { exit(1); } echo "INCLUSION-SAFE";';
        $run([PHP_BINARY, '-n', '-r', $code], $valid, 0, 'INCLUSION-SAFE');
        $cgiEnv = array_merge($valid, ['REDIRECT_STATUS' => '200', 'REQUEST_METHOD' => 'GET', 'SCRIPT_FILENAME' => $script]);
        $run([$cgi, '-n', '-f', $script], $cgiEnv, 0, "Status: 403 Forbidden");
        if (in_array(basename($script), $retired, true)) {
            $run([PHP_BINARY, '-n', $script, '--check-safety'], $valid, 1, 'legacy utility is disabled');
            continue;
        }
        $run([PHP_BINARY, '-n', $script, '--help'], $environment, 0, 'CLI only.');
        $run([PHP_BINARY, '-n', $script, '--check-safety'], $valid, 0, 'no connection or utility execution');
        foreach ([['NAME', 'oroconnect_db'], ['NAME', 'oroconnect_restore_test'], ['PORT', '3306']] as [$key, $value]) {
            $invalid = $valid;
            $invalid['OROCONNECT_TEST_DB_' . $key] = $value;
            $run([PHP_BINARY, '-n', $script, '--check-safety'], $invalid, 1, 'Maintenance target refused');
        }
        if (in_array(basename($script), ['migrate_ocr_logs.php', 'test_document_payloads.php', 'import_official_masterlist.php'], true)) {
            $noWriteOptIn = $valid;
            unset($noWriteOptIn['OROCONNECT_MAINTENANCE_ALLOW_WRITES']);
            $arguments = [PHP_BINARY, '-n', $script, '--check-safety'];
            if (basename($script) === 'import_official_masterlist.php') { $arguments[] = '--apply'; }
            $run($arguments, $noWriteOptIn, 1, 'Maintenance writes require explicit');
        }
    }
    foreach (['MaintenanceScriptSafetyTest.php', 'MaintenanceScriptEntryTest.php', 'MaintenanceScriptHttpTest.php'] as $name) {
        $file = __DIR__ . '/' . $name;
        $run([$cgi, '-n', '-f', $file], array_merge($environment, [
            'REDIRECT_STATUS' => '200', 'REQUEST_METHOD' => 'GET', 'SCRIPT_FILENAME' => $file,
        ]), 0, 'Status: 403 Forbidden');
    }
    echo "PASS: $checks entry checks across " . count($scripts) . " utilities; no database access.\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}

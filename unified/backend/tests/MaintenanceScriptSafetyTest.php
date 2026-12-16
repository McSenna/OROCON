<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

// Pure policy tests: no database connections, application bootstrap or writes.
$helper = __DIR__ . '/../helpers/MaintenanceScript.php';
if (!is_file($helper)) {
    fwrite(STDERR, "FAIL: maintenance safety policy is missing.\n");
    exit(1);
}
require_once $helper;
$valid = [
    'OROCONNECT_TEST_DB_HOST' => '127.0.0.1',
    'OROCONNECT_TEST_DB_PORT' => '3307',
    'OROCONNECT_TEST_DB_NAME' => 'oroconnect_func_test',
    'OROCONNECT_TEST_DB_USER' => 'synthetic_test_only',
    'OROCONNECT_TEST_DB_PASS' => 'placeholder-not-a-real-credential',
];
$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
};
$target = MaintenanceScript::target($valid);
$check($target['port'] === '3307' && $target['name'] === 'oroconnect_func_test', 'explicit synthetic target');
foreach (array_keys($valid) as $key) {
    $case = $valid;
    unset($case[$key]);
    try {
        MaintenanceScript::target($case);
        $check(false, 'missing configuration must be rejected');
    } catch (RuntimeException $e) {
        $check(!str_contains($e->getMessage(), $valid['OROCONNECT_TEST_DB_PASS']), 'safe missing-config error');
    }
}
foreach ([
    ['HOST', 'localhost'], ['HOST', 'remote.invalid'], ['PORT', '3306'], ['PORT', ''],
    ['PORT', '3307;dbname=oroconnect_db'], ['NAME', 'oroconnect_db'],
    ['NAME', 'oroconnect_restore_test'], ['NAME', 'oroconnect_e2e_test'],
    ['NAME', 'oroconnect_func_test;port=3306'], ['USER', 'root'], ['USER', ''], ['PASS', ''],
] as [$key, $value]) {
    $case = $valid;
    $case['OROCONNECT_TEST_DB_' . $key] = $value;
    try {
        MaintenanceScript::target($case);
        $check(false, 'unsafe target must be rejected');
    } catch (RuntimeException $e) {
        $check(!str_contains($e->getMessage(), $valid['OROCONNECT_TEST_DB_PASS']), 'safe invalid-config error');
    }
}
$check(MaintenanceScript::enter(__FILE__ . '.not-the-entry-point') === false, 'including scripts does not execute them');
echo "PASS: $checks maintenance policy checks (no database access).\n";

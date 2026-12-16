<?php

declare(strict_types=1);

/**
 * OROCONNECT DB-RECOVERY-9C - isolated functional-test guard (fail-closed).
 *
 * Mirrors the Phase 2D.2A E2E guard pattern for the recovery functional tests
 * against `oroconnect_func_test` on port 3307. Refuses to proceed unless EVERY
 * safeguard passes:
 *   - database name is exactly `oroconnect_func_test`
 *   - database port is exactly `3307` (never the stopped original 3306)
 *   - database host is local only (127.0.0.1 / localhost / ::1)
 *   - database user is the dedicated test account (never root/dev)
 *   - database password is set (never empty)
 *   - upload root is the isolated func directory (never backend/uploads)
 *   - session cookie name is the func-only name
 *   - E2E mode is not active in this process
 *
 * Configuration comes ONLY from the machine-local file outside Git and outside
 * the web root (see oroconnect_func_local_config_path()). It NEVER falls back
 * to the normal backend credentials: a missing/invalid config throws before
 * any controller runs. HTTP callers receive a generic 500 JSON response.
 */

const OROCONNECT_FUNC_TEST_DB = 'oroconnect_func_test';
const OROCONNECT_FUNC_TEST_PORT = '3307';
const OROCONNECT_FUNC_TEST_USER = 'oroconnect_func';
const OROCONNECT_FUNC_TEST_SESSION = 'oroconnect_func_session';

/** @return string Absolute path of the machine-local func config (outside Git + web root). */
function oroconnect_func_local_config_path(): string
{
    $override = trim((string) getenv('OROCONNECT_FUNC_CONFIG_PATH'));
    if ($override !== '') {
        return $override;
    }

    return 'C:/Users/USER/Documents/oroconnect_recovery_isolated_3307/func_test.local.php';
}

/**
 * Load the functional-test config. Fail-closed: missing/invalid file throws.
 *
 * @return array{db_host:string,db_port:string,db_name:string,db_user:string,db_pass:string,upload_root:string,session_name:string}
 * @throws RuntimeException When safeguards cannot be satisfied.
 */
function oroconnect_func_load_config(): array
{
    $path = oroconnect_func_local_config_path();
    if (!is_file($path)) {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }
    $loaded = require $path;
    if (!is_array($loaded)) {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }

    $config = [
        'db_host' => trim((string) ($loaded['db_host'] ?? '')),
        'db_port' => trim((string) ($loaded['db_port'] ?? '')),
        'db_name' => trim((string) ($loaded['db_name'] ?? '')),
        'db_user' => trim((string) ($loaded['db_user'] ?? '')),
        'db_pass' => (string) ($loaded['db_pass'] ?? ''),
        'upload_root' => trim((string) ($loaded['upload_root'] ?? '')),
        'session_name' => trim((string) ($loaded['session_name'] ?? '')),
    ];

    return $config;
}

/**
 * Validate the functional-test config. Fail-closed: any violation throws.
 *
 * @param array<string,string> $config
 * @throws RuntimeException On the first safeguard violation (message is generic).
 */
function oroconnect_func_assert_config(array $config): void
{
    if (getenv('OROCONNECT_E2E_MODE') === '1') {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }

    if (($config['db_name'] ?? '') !== OROCONNECT_FUNC_TEST_DB) {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }

    if ((string) ($config['db_port'] ?? '') !== OROCONNECT_FUNC_TEST_PORT) {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }

    $localHosts = ['127.0.0.1', 'localhost', '::1'];
    if (!in_array(strtolower($config['db_host'] ?? ''), $localHosts, true)) {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }

    if (($config['db_user'] ?? '') !== OROCONNECT_FUNC_TEST_USER) {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }
    if (($config['db_pass'] ?? '') === '') {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }

    $expectedRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads_func_test';
    $normalized = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) ($config['upload_root'] ?? '')), DIRECTORY_SEPARATOR);
    if ($normalized === '' || $normalized !== $expectedRoot) {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }
    $productionRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    if ($normalized === $productionRoot) {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }

    if (($config['session_name'] ?? '') !== OROCONNECT_FUNC_TEST_SESSION) {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }
}

/**
 * Boot the isolated functional-test backend for the current process: load,
 * validate, then publish the values through the existing OROCONNECT_TEST_*
 * overrides (request-scoped only; Apache's normal configuration is untouched).
 *
 * @return array<string,string> The validated test config (password included).
 * @throws RuntimeException When any safeguard fails.
 */
function oroconnect_func_boot(): array
{
    $config = oroconnect_func_load_config();
    oroconnect_func_assert_config($config);

    putenv('OROCONNECT_TEST_DB_HOST=' . $config['db_host']);
    putenv('OROCONNECT_TEST_DB_PORT=' . $config['db_port']);
    putenv('OROCONNECT_TEST_DB_NAME=' . $config['db_name']);
    putenv('OROCONNECT_TEST_DB_USER=' . $config['db_user']);
    putenv('OROCONNECT_TEST_DB_PASS=' . $config['db_pass']);
    putenv('OROCONNECT_TEST_UPLOAD_ROOT=' . $config['upload_root']);
    putenv('OROCONNECT_TEST_SESSION_NAME=' . $config['session_name']);

    // DB-RECOVERY-9D: never rely on putenv() alone. Under some SAPIs (notably
    // mod_php with Apache SetEnv), putenv() cannot override server-provided
    // values. Fail closed unless the EFFECTIVE values match the dedicated
    // functional-test configuration.
    $effective = [
        'db_host' => (string) getenv('OROCONNECT_TEST_DB_HOST'),
        'db_port' => (string) getenv('OROCONNECT_TEST_DB_PORT'),
        'db_name' => (string) getenv('OROCONNECT_TEST_DB_NAME'),
        'db_user' => (string) getenv('OROCONNECT_TEST_DB_USER'),
    ];
    if ($effective['db_host'] !== $config['db_host']
        || $effective['db_port'] !== OROCONNECT_FUNC_TEST_PORT
        || $effective['db_name'] !== OROCONNECT_FUNC_TEST_DB
        || $effective['db_user'] !== OROCONNECT_FUNC_TEST_USER
    ) {
        throw new RuntimeException('Functional-test backend misconfigured: refusing to run.');
    }

    return $config;
}

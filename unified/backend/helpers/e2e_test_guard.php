<?php

declare(strict_types=1);

/**
 * OROCONNECT Phase 2D.2A - isolated E2E test guard (fail-closed).
 *
 * Loads the disposable test backend configuration and refuses to proceed
 * unless EVERY safeguard passes:
 *   - database name is exactly `oroconnect_e2e_test`
 *   - database host is local only (127.0.0.1 / localhost / ::1)
 *   - database user is the dedicated test account (never root)
 *   - database password is set (never empty)
 *   - upload root is the isolated test directory (never backend/uploads)
 *   - session cookie name is the test-only name
 *
 * HTTP callers receive a generic 500 JSON response. CLI callers receive a
 * RuntimeException. No production defaults are changed by this file.
 */

const OROCONNECT_E2E_TEST_DB = 'oroconnect_e2e_test';
const OROCONNECT_E2E_TEST_SESSION = 'oroconnect_e2e_session';
const OROCONNECT_E2E_TEST_USER = 'oroconnect_e2e';

/** @return string Absolute path of the machine-local test config (gitignored). */
function oroconnect_e2e_local_config_path(): string
{
    return __DIR__ . '/../config/e2e_test.local.php';
}

/**
 * Load raw test config from the local PHP file and/or OS environment.
 * OS environment values win over the local file. Nothing is published yet.
 *
 * @return array{db_host:string,db_port:string,db_name:string,db_user:string,db_pass:string,upload_root:string,session_name:string}
 * @throws RuntimeException When the config file is present but unreadable.
 */
function oroconnect_e2e_load_config(): array
{
    $config = [
        'db_host' => '127.0.0.1',
        'db_port' => '3306',
        'db_name' => OROCONNECT_E2E_TEST_DB,
        'db_user' => OROCONNECT_E2E_TEST_USER,
        'db_pass' => '',
        'upload_root' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads_e2e_test',
        'session_name' => OROCONNECT_E2E_TEST_SESSION,
    ];

    $path = oroconnect_e2e_local_config_path();
    if (is_file($path)) {
        $loaded = require $path;
        if (!is_array($loaded)) {
            throw new RuntimeException('Isolated test config is invalid.');
        }
        foreach (array_keys($config) as $key) {
            if (array_key_exists($key, $loaded) && is_scalar($loaded[$key])) {
                $config[$key] = trim((string) $loaded[$key]);
            }
        }
    }

    $envMap = [
        'db_host' => 'OROCONNECT_TEST_DB_HOST',
        'db_port' => 'OROCONNECT_TEST_DB_PORT',
        'db_name' => 'OROCONNECT_TEST_DB_NAME',
        'db_user' => 'OROCONNECT_TEST_DB_USER',
        'db_pass' => 'OROCONNECT_TEST_DB_PASS',
        'upload_root' => 'OROCONNECT_TEST_UPLOAD_ROOT',
        'session_name' => 'OROCONNECT_TEST_SESSION_NAME',
    ];
    foreach ($envMap as $key => $envName) {
        $value = getenv($envName);
        if ($value !== false && trim((string) $value) !== '') {
            $config[$key] = trim((string) $value);
        }
    }

    return $config;
}

/**
 * Validate the test config. Fail-closed: any violation throws.
 *
 * @param array<string,string> $config
 * @throws RuntimeException On the first safeguard violation (message is generic).
 */
function oroconnect_e2e_assert_config(array $config): void
{
    if (($config['db_name'] ?? '') !== OROCONNECT_E2E_TEST_DB) {
        throw new RuntimeException('Isolated test backend misconfigured: refusing to run.');
    }

    $localHosts = ['127.0.0.1', 'localhost', '::1'];
    if (!in_array(strtolower($config['db_host'] ?? ''), $localHosts, true)) {
        throw new RuntimeException('Isolated test backend misconfigured: refusing to run.');
    }

    if (!preg_match('/^\d{1,5}$/', (string) ($config['db_port'] ?? ''))) {
        throw new RuntimeException('Isolated test backend misconfigured: refusing to run.');
    }

    // The shared root account has write access to the protected main database,
    // so the isolated backend must never run as root. An empty password is
    // likewise rejected: the dedicated test account always has one.
    if (($config['db_user'] ?? '') !== OROCONNECT_E2E_TEST_USER) {
        throw new RuntimeException('Isolated test backend misconfigured: refusing to run.');
    }
    if (($config['db_pass'] ?? '') === '') {
        throw new RuntimeException('Isolated test backend misconfigured: refusing to run.');
    }

    $expectedRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads_e2e_test';
    $normalized = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) ($config['upload_root'] ?? '')), DIRECTORY_SEPARATOR);
    if ($normalized === '' || $normalized !== $expectedRoot) {
        throw new RuntimeException('Isolated test backend misconfigured: refusing to run.');
    }
    $productionRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    if ($normalized === $productionRoot) {
        throw new RuntimeException('Isolated test backend misconfigured: refusing to run.');
    }

    if (($config['session_name'] ?? '') !== OROCONNECT_E2E_TEST_SESSION) {
        throw new RuntimeException('Isolated test backend misconfigured: refusing to run.');
    }
}

/**
 * Boot the isolated test backend for the current process: load, validate,
 * then publish the values through the existing OROCONNECT_TEST_* overrides.
 *
 * @return array<string,string> The validated test config (password included).
 * @throws RuntimeException When any safeguard fails.
 */
function oroconnect_e2e_boot(): array
{
    $config = oroconnect_e2e_load_config();
    oroconnect_e2e_assert_config($config);

    putenv('OROCONNECT_E2E_MODE=1');
    putenv('OROCONNECT_TEST_DB_HOST=' . $config['db_host']);
    putenv('OROCONNECT_TEST_DB_PORT=' . $config['db_port']);
    putenv('OROCONNECT_TEST_DB_NAME=' . $config['db_name']);
    putenv('OROCONNECT_TEST_DB_USER=' . $config['db_user']);
    putenv('OROCONNECT_TEST_DB_PASS=' . $config['db_pass']);
    putenv('OROCONNECT_TEST_UPLOAD_ROOT=' . $config['upload_root']);
    putenv('OROCONNECT_TEST_SESSION_NAME=' . $config['session_name']);

    return $config;
}

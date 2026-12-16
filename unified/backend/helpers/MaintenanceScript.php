<?php
declare(strict_types=1);

/** OC-01: maintenance entry points must fail before loading application code. */
final class MaintenanceScript
{
    /** Pure validation; never opens a connection. No application/root defaults. */
    public static function target(array $environment): array
    {
        $values = [];
        foreach (['HOST', 'PORT', 'NAME', 'USER', 'PASS'] as $key) {
            $value = $environment['OROCONNECT_TEST_DB_' . $key] ?? null;
            if (!is_string($value) || $value === '') {
                throw new RuntimeException('Explicit maintenance database configuration is required.');
            }
            $values[strtolower($key)] = $value;
        }
        // Only the existing synthetic database is a maintenance target. Neither
        // the official database nor either historical recovery target is allowed.
        if ($values['host'] !== '127.0.0.1'
            || $values['port'] !== '3307'
            || $values['name'] !== 'oroconnect_func_test'
            || strcasecmp($values['user'], 'root') === 0
            || !preg_match('/\A[a-zA-Z0-9_]+\z/', $values['user'])
        ) {
            throw new RuntimeException('Maintenance target refused: use the dedicated synthetic account on 127.0.0.1:3307.');
        }
        return $values;
    }

    /** Return false on CLI inclusion; only a direct CLI entry may proceed. */
    public static function enter(string $file, bool $writes = false, bool $retired = false): bool
    {
        if (PHP_SAPI !== 'cli') {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Forbidden.');
        }
        $entry = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
        if ($entry === false || $entry !== realpath($file)) {
            return false;
        }
        if ($retired) {
            fwrite(STDERR, "This legacy utility is disabled: its historical database/filesystem assumptions are unsafe.\n");
            exit(1);
        }
        $arguments = $_SERVER['argv'] ?? [];
        if (in_array('--help', $arguments, true)) {
            echo "CLI only. Requires explicit OROCONNECT_TEST_DB_HOST/PORT/NAME/USER/PASS for\n"
                . "127.0.0.1:3307/oroconnect_func_test and a dedicated non-root account.\n"
                . "Writes also require OROCONNECT_MAINTENANCE_ALLOW_WRITES=1.\n"
                . "--check-safety validates configuration only; it never connects or executes the utility.\n";
            exit(0);
        }
        try {
            self::target(self::environment());
            if ($writes && getenv('OROCONNECT_MAINTENANCE_ALLOW_WRITES') !== '1') {
                throw new RuntimeException('Maintenance writes require explicit OROCONNECT_MAINTENANCE_ALLOW_WRITES=1.');
            }
        } catch (RuntimeException $e) {
            fwrite(STDERR, $e->getMessage() . PHP_EOL);
            exit(1);
        }
        if (in_array('--check-safety', $arguments, true)) {
            echo "Safety configuration accepted; no connection or utility execution performed.\n";
            exit(0);
        }
        return true;
    }

    public static function environment(): array
    {
        $environment = [];
        foreach (['HOST', 'PORT', 'NAME', 'USER', 'PASS'] as $key) {
            $name = 'OROCONNECT_TEST_DB_' . $key;
            $environment[$name] = getenv($name);
        }
        return $environment;
    }

    public static function database(): PDO
    {
        $target = self::target(self::environment());
        try {
            $pdo = new PDO(
                'mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
                $target['user'],
                $target['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                 PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                 PDO::ATTR_EMULATE_PREPARES => false]
            );
            $identity = $pdo->query('SELECT @@port AS port, DATABASE() AS db')->fetch();
            if ((int) $identity['port'] !== 3307 || $identity['db'] !== 'oroconnect_func_test') {
                throw new RuntimeException('Unexpected maintenance server identity.');
            }
            return $pdo;
        } catch (Throwable $e) {
            // Do not echo driver errors, credentials or connection configuration.
            throw new RuntimeException('Maintenance connection refused or could not be verified.');
        }
    }
}

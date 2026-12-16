<?php
declare(strict_types=1);

/**
 * Owns the staging-only PDO connection. The credential is passed directly to
 * PDO and is never copied into an environment variable or shared DB config.
 */
final class StagingPdoProvider
{
    private const HOST = '127.0.0.1';
    private const PORT = '3317';
    private const DATABASE = 'oroconnect_acceptance_local';
    private const USER = 'oroconnect_acceptance_app';
    private const FAILURE = 'Staging database connection failed.';

    private static ?PDO $connection = null;

    /**
     * Connects only to the fixed staging identity. The factory parameter exists
     * for database-free tests; production callers omit it.
     *
     * @param callable(string, string, string, array): PDO|null $factory
     */
    public static function connect(array $config, string $password, ?callable $factory = null): PDO
    {
        if (($config['db_host'] ?? null) !== self::HOST
            || (string) ($config['db_port'] ?? '') !== self::PORT
            || ($config['db_name'] ?? null) !== self::DATABASE
            || ($config['db_user'] ?? null) !== self::USER
            || preg_match('/^[A-Za-z0-9_-]{43}$/D', $password) !== 1) {
            throw new RuntimeException(self::FAILURE);
        }

        $dsn = 'mysql:host=' . self::HOST
            . ';port=' . self::PORT
            . ';dbname=' . self::DATABASE
            . ';charset=utf8mb4';
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
        ];

        try {
            $pdo = $factory === null
                ? new PDO($dsn, self::USER, $password, $options)
                : $factory($dsn, self::USER, $password, $options);
        } catch (Throwable) {
            throw new RuntimeException(self::FAILURE);
        }

        if (!$pdo instanceof PDO) {
            throw new RuntimeException(self::FAILURE);
        }
        return $pdo;
    }

    public static function install(PDO $pdo): void
    {
        if (self::$connection !== null && self::$connection !== $pdo) {
            throw new RuntimeException(self::FAILURE);
        }
        self::$connection = $pdo;
    }

    public static function getDatabase(): PDO
    {
        if (self::$connection === null) {
            throw new RuntimeException(self::FAILURE);
        }
        return self::$connection;
    }
}

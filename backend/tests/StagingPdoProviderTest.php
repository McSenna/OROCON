<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

require_once __DIR__ . '/../staging/StagingPdoProvider.php';

final class StagingPdoProviderFakePdo extends PDO
{
    public function __construct() {}
}

$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    $checks++;
};

$config = [
    'db_host' => '127.0.0.1',
    'db_port' => '3317',
    'db_name' => 'oroconnect_acceptance_local',
    'db_user' => 'oroconnect_acceptance_app',
];
$syntheticSecret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$environmentBefore = getenv('OROCONNECT_TEST_DB_PASS');
$factoryArguments = null;
$factory = static function (string $dsn, string $username, string $password, array $options) use (&$factoryArguments): PDO {
    $factoryArguments = [$dsn, $username, $password, $options];
    return new StagingPdoProviderFakePdo();
};

$pdo = StagingPdoProvider::connect($config, $syntheticSecret, $factory);
$check($pdo instanceof StagingPdoProviderFakePdo, 'uses the injected PDO factory without opening a connection');
$check($factoryArguments[0] === 'mysql:host=127.0.0.1;port=3317;dbname=oroconnect_acceptance_local;charset=utf8mb4', 'uses the fixed staging-only DSN');
$check($factoryArguments[1] === 'oroconnect_acceptance_app', 'uses the fixed staging account');
$check($factoryArguments[2] === $syntheticSecret, 'passes the synthetic secret directly to the PDO factory');
$check($factoryArguments[3][PDO::ATTR_ERRMODE] === PDO::ERRMODE_EXCEPTION, 'uses PDO exception mode');
$check($factoryArguments[3][PDO::ATTR_DEFAULT_FETCH_MODE] === PDO::FETCH_ASSOC, 'uses associative PDO fetches');
$check($factoryArguments[3][PDO::ATTR_EMULATE_PREPARES] === false, 'disables emulated prepares');
$check($factoryArguments[3][PDO::ATTR_PERSISTENT] === false, 'disables persistent connections');
$check(getenv('OROCONNECT_TEST_DB_PASS') === $environmentBefore, 'does not change the database password environment variable');

foreach ([
    ['db_host' => 'localhost'],
    ['db_port' => '3306'],
    ['db_name' => 'oroconnect_db'],
    ['db_user' => 'root'],
] as $override) {
    $badConfig = array_replace($config, $override);
    $factoryCalled = false;
    try {
        StagingPdoProvider::connect($badConfig, $syntheticSecret, static function () use (&$factoryCalled): PDO {
            $factoryCalled = true;
            return new StagingPdoProviderFakePdo();
        });
        $check(false, 'rejects a staging identity override');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'Staging database connection failed.', 'returns a generic identity failure');
    }
    $check(!$factoryCalled, 'rejects identity overrides before invoking PDO');
}

$factoryCalled = false;
try {
    StagingPdoProvider::connect($config, 'invalid', static function () use (&$factoryCalled): PDO {
        $factoryCalled = true;
        return new StagingPdoProviderFakePdo();
    });
    $check(false, 'rejects malformed credential before invoking PDO');
} catch (RuntimeException $error) {
    $check($error->getMessage() === 'Staging database connection failed.', 'malformed credential error is generic');
}
$check(!$factoryCalled, 'malformed credential never reaches the PDO factory');

try {
    StagingPdoProvider::connect($config, $syntheticSecret, static function () use ($syntheticSecret): PDO {
        throw new RuntimeException('driver diagnostic included ' . $syntheticSecret);
    });
    $check(false, 'PDO failure should be converted to a generic provider error');
} catch (RuntimeException $error) {
    $check($error->getMessage() === 'Staging database connection failed.', 'PDO failure does not disclose the credential');
    $check(!str_contains($error->getMessage(), $syntheticSecret), 'PDO failure message excludes the synthetic secret');
}

echo 'PASS: ' . $checks . ' synthetic staging PDO provider checks' . PHP_EOL;

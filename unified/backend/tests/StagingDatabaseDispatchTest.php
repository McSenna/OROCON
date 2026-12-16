<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

require_once __DIR__ . '/../staging/StagingPdoProvider.php';

final class StagingDatabaseDispatchFakePdo extends PDO
{
    public function __construct() {}
}

$expected = new StagingDatabaseDispatchFakePdo();
StagingPdoProvider::install($expected);
putenv('OROCONNECT_STAGING_PROFILE=staging-v1');
define('OROCONNECT_STAGING_ACTIVE', true);
require_once __DIR__ . '/../config/database.php';

if (getDatabase() !== $expected) {
    throw new RuntimeException('Staging dispatch did not return the verified in-memory PDO.');
}

echo "PASS: staging dispatch returns the installed PDO without opening a database connection\n";

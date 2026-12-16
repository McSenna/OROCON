<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

putenv('OROCONNECT_STAGING_PROFILE=staging-v1');
require_once __DIR__ . '/../config/database.php';
try {
    getDatabase();
    throw new RuntimeException('FAIL: selected staging profile fell through without an active staging PDO');
} catch (PDOException $error) {
    if ($error->getMessage() !== 'Staging database connection unavailable.') {
        throw new RuntimeException('FAIL: staging dispatch did not fail with a generic error');
    }
}

echo "PASS: selected but inactive staging profile fails before normal DB configuration\n";

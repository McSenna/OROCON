<?php
declare(strict_types=1);
namespace OroConnectOcrRateTest {
    function getDatabase(): \PDO { throw new \RuntimeException('PRIVATE database details'); }
    function error_log(string $message): bool { return true; }
}
namespace {
    if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
    $source = file_get_contents(__DIR__.'/../helpers/rate_limit.php');
    eval('namespace OroConnectOcrRateTest; use RuntimeException; '.substr($source, strpos($source,'function oroconnect_rate_limit_allow')));
    $thrown = false;
    try { OroConnectOcrRateTest\oroconnect_rate_limit_allow('registration_ocr','synthetic',6,60,true,true); }
    catch (RuntimeException $e) { $thrown = true; }
    if (!$thrown) throw new RuntimeException('FAIL: OCR outage must be distinguishable from quota exhaustion.');
    if (OroConnectOcrRateTest\oroconnect_rate_limit_allow('legacy','synthetic',6,60,true) !== false) throw new RuntimeException('Existing fail-closed caller changed.');
    if (OroConnectOcrRateTest\oroconnect_rate_limit_allow('legacy','synthetic',6,60) !== true) throw new RuntimeException('Existing default caller changed.');
    echo "3 database-free OCR rate storage-failure checks passed.\n";
}

<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) { exit(1); }
require_once __DIR__ . '/support/LocalApacheTestTempRoot.php';

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $message); }
    ++$checks;
};

$attempted = [];
$root = LocalApacheTestTempRoot::resolve(
    ['aliased-or-inaccessible', 'canonical-private-temp'],
    static function (string $candidate) use (&$attempted): void {
        $attempted[] = $candidate;
        if ($candidate === 'aliased-or-inaccessible') {
            throw new RuntimeException('Storage alias refused');
        }
    }
);
$check($root === 'canonical-private-temp', 'selects the next validated fixture root after an inaccessible alias');
$check($attempted === ['aliased-or-inaccessible', 'canonical-private-temp'], 'validates candidates in order and stops at the first safe root');

$failedClosed = false;
try {
    LocalApacheTestTempRoot::resolve(['bad-one', 'bad-two'], static function (): void {
        throw new RuntimeException('Storage alias refused');
    });
} catch (RuntimeException $error) {
    $failedClosed = $error->getMessage() === 'No canonical private test temp root is available';
}
$check($failedClosed, 'fails closed when no candidate passes the unchanged storage guard');

echo 'PASS: ' . $checks . ' database-free test temp-root checks' . PHP_EOL;

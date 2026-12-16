<?php
declare(strict_types=1);
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/../services/NotificationRetryService.php';
$pdo=oc05FunctionalDatabase();
$invoked=false; $refused=false;
try { NotificationRetryService::run($pdo,1,static function() use (&$invoked): bool { $invoked=true; return true; }); }
catch (NotificationRetryException $e) { $refused=str_contains($e->getMessage(),'ledger'); }
if (!$refused || $invoked) { fwrite(STDERR,"FAIL: legacy manual dispatch does not refuse ledger-enabled target.\n"); exit(1); }
echo "1 legacy manual ledger gate behavioral check passed.\n";

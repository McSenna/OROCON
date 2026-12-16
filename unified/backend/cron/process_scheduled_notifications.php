<?php
declare(strict_types=1);

// Retained entry-point authorization checks, but legacy dispatch is retired.
// It cannot fall back to boolean transports when the ledger is absent/broken.
require_once __DIR__ . '/../helpers/NotificationScript.php';
if (!NotificationScript::enter(__FILE__, true)) { return; }
fwrite(STDERR,"Legacy worker refused ledger-enabled synthetic database; use the inert ledger dispatcher.\n");
exit(2);

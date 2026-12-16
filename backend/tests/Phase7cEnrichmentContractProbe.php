<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
// Compatibility entry: the original diagnostic reproduced P7C-01 before the
// fix. It now runs the behavioral regression, rather than expecting the bug.
require __DIR__.'/RegistrationEnrichmentEligibilityTest.php';

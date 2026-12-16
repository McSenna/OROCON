<?php
declare(strict_types=1);
require_once __DIR__.'/support/KycHttpFixture.php';
try {
    kycFixtureConfig();
    oroconnect_security_config();
    echo "KYC_PRIVATE_FIXTURE_CONFIG_PASS_NO_CONNECTION\n";
} catch (Throwable $e) {
    echo json_encode(['type'=>get_class($e),'line'=>$e->getLine(),'file'=>basename($e->getFile())],JSON_THROW_ON_ERROR)."\n";
    exit(1);
}

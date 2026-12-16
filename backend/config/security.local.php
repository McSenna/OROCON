<?php
// Explicit loopback unit fixture only; the original acceptance-lab branch below
// remains guarded by its original profile. No production/default target exists.
if (getenv('OROCONNECT_ENV')==='testing' && getenv('OROCONNECT_KYC_HTTP_FIXTURE')!==false) {
    require_once __DIR__.'/../tests/support/KycHttpFixture.php';
    kycFixtureConfig();
    return ['environment'=>'testing','api_origin'=>'http://127.0.0.1:33961','cors_origins'=>[],'trusted_proxies'=>[]];
}
require_once __DIR__.'/../integration/Profile.php';
Module01AProfile::root();
return ['environment'=>'development','api_origin'=>Module01AProfile::ORIGIN,'cors_origins'=>[],'trusted_proxies'=>[]];

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' || count($argv)!==1 || PDO::getAvailableDrivers()!==[]) {
    fwrite(STDERR,"Use php -n with no arguments; native database drivers refused.\n");exit(2);
}
// Deliberately independent from FunctionalBootstrap/FunctionalDatabase and
// every historical live runner. No private evidence, leases or credentials.
$cases=[
    'RegistrationExactNamesTest.php','ResidentMatchingServiceTest.php','RegistrationApprovalSyntheticTest.php','RegistrationManualLinkSyntheticTest.php','RegistrationApprovalInterleavingTest.php',
    'RegistrationPublicRoleTest.php','RegistrationNotificationCaptureTest.php','RegistrationNameInputTest.php',
    'RegistrationAutoApprovalConfigurationTest.php','RegistrationAttemptContractTest.php',
    'RegistrationEnrichmentEligibilityTest.php','ServiceCapabilitiesTest.php','IdentityStorageValidationTest.php',
    'StagingBootstrapTest.php','StagingSchemaTest.php','StagingNotificationAdaptersTest.php',
    'StagingSecurityPolicyTest.php','StagingProviderConfigurationTest.php','StagingEntryGuardTest.php',
    'StagingDatabaseDispatchTest.php','StagingDatabaseDispatchFailureTest.php',
];
$failed=[];
foreach($cases as $case){
    $cmd=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','extension=fileinfo','-d','extension=gd',
        '-d','allow_url_fopen=0','-d','zend.exception_ignore_args=1',
        '-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec',__DIR__.'/'.$case];
    if($case==='ResidentMatchingServiceTest.php')$cmd[]='--pure';
    $p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if(!is_resource($p))throw new RuntimeException('Synthetic child failed to start.');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$diagnostics=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);
    $ok=$exit===0 && !preg_match('/(?:Fatal error|Warning):/',$output.$diagnostics);
    echo ($ok?'PASS: ':'FAIL: ').$case.PHP_EOL;
    if(!$ok)$failed[]=$case;
}
echo (count($cases)-count($failed)).'/'.count($cases)." database-free registration/staging suites passed.\n";
echo "No native database drivers. Concurrency is modeled; live MariaDB/device acceptance remains separate.\n";
exit($failed?1:0);

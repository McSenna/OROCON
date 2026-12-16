<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
oc05FunctionalDatabase();
$cases = [
    'RegistrationAttemptContractTest.php', 'RegistrationAttemptIsolationTest.php',
    'RegistrationAttemptSecurityTest.php', 'RegistrationEmailOtpTest.php', 'RegistrationOtpControllerTest.php', 'RegistrationOtpResendRaceTest.php',
    'RegistrationSubmissionPersistenceTest.php', 'RegistrationMasterlistMatchContextTest.php',
    'RegistrationAutoApprovalPolicyTest.php', 'ResidentMatchingServiceTest.php',
    'VerificationMasterlistApprovalTest.php', 'AutoApprovalRevocationTest.php',
    'MaintenanceScriptSafetyTest.php', 'MaintenanceScriptEntryTest.php',
    'ResidentUpdateValidationTest.php', 'ResidentUpdateDatabaseTest.php', 'ResidentUpdateControllerTest.php',
];
$failed = [];
foreach ($cases as $case) {
    // Stop the database suite on server unavailability; never start/restart it.
    getDatabase()->query('SELECT 1');
    $cmd=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql',
        '-d','extension=mbstring','-d','extension=fileinfo',
        '-d','auto_prepend_file=' . __DIR__ . '/support/FunctionalBootstrap.php',__DIR__ . '/' . $case];
    $process=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($process)) { throw new RuntimeException('Could not open suite case.'); }
    fclose($pipes[0]); $output=stream_get_contents($pipes[1]); $diagnostics=stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit=proc_close($process);
    echo ($exit===0?'PASS: ':'FAIL: ') . $case . PHP_EOL;
    if ($exit!==0) { $failed[]=$case; echo $output; /* Never echo raw diagnostics or payloads. */ }
    if (str_contains($output . $diagnostics,'[2002]') || str_contains($output . $diagnostics,'server has gone away')) {
        throw new RuntimeException('Database unavailable; testing stopped.');
    }
}
echo (count($cases)-count($failed)) . '/' . count($cases) . ' suite cases passed.' . PHP_EOL;
exit($failed ? 1 : 0);

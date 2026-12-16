<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
oc05FunctionalDatabase();
$cases=[
    'NotificationLedgerSchemaTest.php'=>true,
    'NotificationDeliveryLedgerTest.php'=>true,
    'NotificationLedgerCrashTest.php'=>true,
    'NotificationLedgerLegacyGateTest.php'=>true,
    'NotificationRetryIntegrityTest.php'=>true,
    'NotificationAuditAcknowledgementTest.php'=>false,
    'NotificationConfigSecurityTest.php'=>false,
    'NotificationEntrySecurityTest.php'=>false,
    'NotificationHttpSecurityTest.php'=>false,
    'NotificationAuthorizationTest.php'=>true,
    'NotificationWorkerSecurityTest.php'=>true,
    'AdminOtpSecurityTest.php'=>true,
    'LoginThrottleSecurityTest.php'=>true,
    'RegistrationEmailOtpTest.php'=>true,
    'RegistrationAttemptContractTest.php'=>false,
    'RegistrationAttemptIsolationTest.php'=>true,
    'RegistrationOtpResendRaceTest.php'=>true,
    'RegistrationOtpControllerTest.php'=>true,
    'RegistrationStatusSecurityTest.php'=>true,
    'ServiceCapabilitiesTest.php'=>false,
];
$failed=[];
foreach ($cases as $case=>$database) {
    try { getDatabase()->query('SELECT 1'); }
    catch (Throwable $e) { fwrite(STDERR,"Isolated database unavailable; all database testing stopped.\n"); exit(2); }
    $command=[PHP_BINARY,'-n','-d','zend.exception_ignore_args=1','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring',
        '-d','disable_functions=mail,curl_exec,stream_socket_client,fsockopen,pfsockopen'];
    if ($database) array_push($command,'-d','extension=pdo_mysql','-d','extension=fileinfo','-d','extension=gd','-d','auto_prepend_file=' . __DIR__ . '/support/FunctionalBootstrap.php');
    $command[]=__DIR__ . '/' . $case;
    // Explicit invalid overrides ensure accidentally reached delivery adapters
    // reject configuration before any real SMTP/SMS transport could start.
    $env=getenv();
    foreach (['SMTP_HOST','SMTP_PORT','SMTP_USERNAME','SMTP_PASSWORD','SMTP_FROM_EMAIL','SMTP_FROM_NAME','SMS_API_KEY','SMS_DEVICE_ID'] as $key) $env['OROCONNECT_' . $key]='placeholder';
    $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    if (!is_resource($process)) throw new RuntimeException('Cannot launch guarded regression.');
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $exit=proc_close($process);
    if (str_contains($out . $err,'[2002]') || str_contains($out . $err,'server has gone away') || str_contains($out . $err,'Database unavailable; testing stopped.')) {
        fwrite(STDERR,"Isolated database unavailable; all database testing stopped.\n"); exit(2);
    }
    echo ($exit===0?'PASS: ':'FAIL: ') . $case . PHP_EOL;
    if ($exit!==0) { $failed[]=$case; echo "Raw diagnostics suppressed.\n"; }
    elseif (preg_match('/(?:\d+ notification[^\r\n]*checks passed\.|Notification audit acknowledgement checks passed: \d+|\d+ administrator OTP behavioral checks passed\.|\d+ login throttle behavioral checks passed\.)/',$out,$summary)) echo $summary[0],PHP_EOL;
}
echo count($cases)-count($failed),'/',count($cases)," guarded Phase 5F regression files passed.\n";
exit($failed?1:0);

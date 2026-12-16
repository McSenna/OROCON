<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }

// Exercise copies of the real entries with a bootstrap tripwire. No transport,
// database driver or live configuration can be loaded by these subprocesses.
$root = dirname(__DIR__);
$sandbox = sys_get_temp_dir() . '/oc5c_entry_' . bin2hex(random_bytes(10));
$checks = 0;
$assert = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('Entry security assertion failed: ' . $label); }
    $checks++;
};
$run = static function (array $command, array $env): array {
    $p = proc_open($command, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, $env);
    if (!is_resource($p)) { throw new RuntimeException('Cannot launch inert entry check.'); }
    fclose($pipes[0]); $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); return [proc_close($p), $out];
};
$env = getenv();
foreach (array_keys($env) as $key) { if (str_starts_with($key, 'OROCONNECT_')) { unset($env[$key]); } }
$allowed = array_merge($env, ['OROCONNECT_NOTIFICATION_ALLOW_DELIVERY'=>'1',
    'OROCONNECT_NOTIFICATION_TEST_EMAIL'=>'synthetic@example.invalid',
    'OROCONNECT_NOTIFICATION_TEST_PHONE'=>'+639000000000',
    'OROCONNECT_TEST_DB_HOST'=>'127.0.0.1','OROCONNECT_TEST_DB_PORT'=>'3307',
    'OROCONNECT_TEST_DB_NAME'=>'oroconnect_func_test','OROCONNECT_TEST_DB_USER'=>'synthetic_only',
    'OROCONNECT_TEST_DB_PASS'=>'inert-value','OROCONNECT_MAINTENANCE_ALLOW_WRITES'=>'1']);
$cgi = dirname(PHP_BINARY) . '/php-cgi.exe';
try {
    foreach (['','/cron','/helpers','/services','/config'] as $dir) { mkdir($sandbox . $dir,0700); }
    foreach (glob($root . '/helpers/*.php') as $file) { copy($file,$sandbox . '/helpers/' . basename($file)); }
    foreach (['services/MailService.php','services/SMSService.php','config/database.php'] as $file) {
        file_put_contents($sandbox . '/' . $file,'<?php echo "BOOTSTRAP-REACHED"; exit(88);');
    }
    foreach (['test-email.php','test-sms.php','cron/process_scheduled_notifications.php'] as $relative) {
        $file = $sandbox . '/' . $relative; copy($root . '/' . $relative,$file);
        foreach (['GET','POST','HEAD'] as $method) {
            [$code,$out] = $run([$cgi,'-n','-f',$file],array_merge($allowed,[
                'REDIRECT_STATUS'=>'200','SCRIPT_FILENAME'=>$file,'REQUEST_METHOD'=>$method,
                'QUERY_STRING'=>'deliver=1','HTTP_OROCONNECT_NOTIFICATION_ALLOW_DELIVERY'=>'1']));
            $assert($code===0 && str_contains($out,'Status: 403 Forbidden')
                && !str_contains($out,'BOOTSTRAP-REACHED'),$relative . ' HTTP before bootstrap ' . $method);
        }
        [$code,$out] = $run([PHP_BINARY,'-n',$file],$env);
        $assert($code===1 && !str_contains($out,'BOOTSTRAP-REACHED'),$relative . ' unauthorized CLI');
        [$code,$out] = $run([PHP_BINARY,'-n',$file,'--deliver'],$env);
        $assert($code===1 && !str_contains($out,'BOOTSTRAP-REACHED'),$relative . ' flag alone');
        [$code,$out] = $run([PHP_BINARY,'-n',$file],$allowed);
        $assert($code===1 && !str_contains($out,'BOOTSTRAP-REACHED'),$relative . ' environment alone');
        foreach (['--help','--check-safety'] as $flag) {
            [$code,$out] = $run([PHP_BINARY,'-n',$file,$flag],$flag==='--help'?$env:$allowed);
            $assert($code===0 && !str_contains($out,'BOOTSTRAP-REACHED'),$relative . ' inert ' . $flag);
        }
        $include = 'require ' . var_export($file,true) . '; echo "INCLUSION-SAFE";';
        [$code,$out] = $run([PHP_BINARY,'-n','-r',$include],$allowed);
        $assert($code===0 && $out==='INCLUSION-SAFE',$relative . ' inclusion');
        [$code,$out] = $run([PHP_BINARY,'-n',$file,'--deliver'],$allowed);
        if (str_starts_with($relative,'cron/')) {
            $assert($code===2 && str_contains($out,'Legacy worker refused') && !str_contains($out,'BOOTSTRAP-REACHED'),$relative . ' retired worker refuses before provider bootstrap');
        } else {
            $assert($code===88 && $out==='BOOTSTRAP-REACHED',$relative . ' explicitly authorized bootstrap');
        }
        if (str_starts_with($relative,'cron/')) {
            foreach (['oroconnect_db','oroconnect_restore_test'] as $db) {
                [$code,$out] = $run([PHP_BINARY,'-n',$file,'--deliver'],array_merge($allowed,['OROCONNECT_TEST_DB_NAME'=>$db]));
                $assert($code===1 && !str_contains($out,'BOOTSTRAP-REACHED'),'protected worker target refused');
            }
        }
    }
    echo "$checks notification entry security checks passed.\n";
} finally {
    // Remove only this test's exclusive temporary tree.
    if (is_dir($sandbox)) {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandbox,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) { $item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname()); }
        rmdir($sandbox);
    }
}

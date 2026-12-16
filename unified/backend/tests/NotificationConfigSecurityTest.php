<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
$base=sys_get_temp_dir() . '/oc5c_config_' . bin2hex(random_bytes(10)); $root=dirname(__DIR__);
try {
    foreach (['','/config','/helpers','/services','/vendor'] as $dir) { mkdir($base . $dir,0700); }
    foreach (['helpers/NotificationConfig.php','config/mail.php','config/sms.php','services/MailService.php','services/SMSService.php','services/DemoAccountPolicy.php'] as $file) {
        copy($root . '/' . $file,$base . '/' . $file);
    }
    file_put_contents($base . '/vendor/autoload.php','<?php // inert transport classes supplied by probe');
    file_put_contents($base . '/services/NotificationLogService.php','<?php // inert audit class supplied by probe');
    $cmd=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring',
        '-d','zend.exception_ignore_args=1',__DIR__ . '/support/NotificationTransportProbe.php',$base];
    $p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($p)) { throw new RuntimeException('Cannot launch inert configuration probe.'); }
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($p);
    if ($code!==0 || !preg_match('/\A\d+ notification configuration\/transport checks passed\.\r?\n\z/',$out)) {
        $reason='';
        if (is_file($base . '/probe.log') && preg_match('/Notification assertion failed: ([a-zA-Z0-9 \/_-]+)/',file_get_contents($base . '/probe.log'),$m)) { $reason=' (' . $m[1] . ')'; }
        throw new RuntimeException('Inert configuration/transport probe failed' . $reason . '; raw diagnostics suppressed.');
    }
    echo $out;
} finally {
    if (is_dir($base)) {
        $items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) { $item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname()); }
        rmdir($base);
    }
}

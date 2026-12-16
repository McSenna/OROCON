<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
$pdo=oc05FunctionalDatabase(); $root=dirname(__DIR__); $ids=[];
$base=sys_get_temp_dir() . '/oc5c_worker_' . bin2hex(random_bytes(10));
try {
    if ((int)$pdo->query("SELECT COUNT(*) FROM scheduled_notifications WHERE status='pending' AND scheduled_for<=NOW()")->fetchColumn()!==0) {
        throw new RuntimeException('Existing due functional notifications found; worker test refused to process them.');
    }
    foreach (['','/cron','/helpers','/services','/config'] as $dir) { mkdir($base . $dir,0700); }
    foreach (['cron/process_scheduled_notifications.php','helpers/NotificationScript.php','helpers/MaintenanceScript.php','config/database.php'] as $file) {
        copy($root . '/' . $file,$base . '/' . $file);
    }
    // Real worker and database transactions, inert delivery classes only.
    file_put_contents($base . '/services/MailService.php', '<?php class MailService { public static function send($to,$subject,...$args): bool { file_put_contents(__DIR__ . "/../calls.txt","email\n",FILE_APPEND); return $subject==="Synthetic success"; } }');
    file_put_contents($base . '/services/SMSService.php', '<?php class SMSService { public static function send($to,$message,...$args): bool { file_put_contents(__DIR__ . "/../calls.txt","sms\n",FILE_APPEND); return $message==="Synthetic success"; } }');
    foreach ([['email',true,false],['email',false,false],['sms',true,false],['sms',false,false],['email',true,true]] as [$type,$ok,$future]) {
        $payload=['subject'=>$ok?'Synthetic success':'Synthetic failure','body'=>$ok?'Synthetic success':'Synthetic failure'];
        $s=$pdo->prepare('INSERT INTO scheduled_notifications(type,recipient,payload_json,scheduled_for) VALUES (?,?,?,DATE_ADD(NOW(),INTERVAL ' . ($future?'1 DAY':'-1 SECOND') . '))');
        $s->execute([$type,$type==='email'?'synthetic@testing.invalid':'+639000000000',json_encode($payload,JSON_THROW_ON_ERROR)]);
        $ids[]=(int)$pdo->lastInsertId();
    }
    $env=array_merge(getenv(),['OROCONNECT_NOTIFICATION_ALLOW_DELIVERY'=>'1','OROCONNECT_MAINTENANCE_ALLOW_WRITES'=>'1']);
    $cmd=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql',
        '-d','disable_functions=mail,curl_exec,stream_socket_client,fsockopen,pfsockopen',
        '-d','zend.exception_ignore_args=1',$base . '/cron/process_scheduled_notifications.php','--deliver'];
    $run=static function() use ($cmd,$env): string {
        $p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
        if (!is_resource($p)) { throw new RuntimeException('Cannot run inert worker.'); }
        fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($p);
        if (str_contains($out . $err,'[2002]') || str_contains($out . $err,'server has gone away')) { throw new RuntimeException('Database unavailable; testing stopped.'); }
        if ($code===2 && str_contains($err,'Legacy worker refused ledger-enabled synthetic database')) return 'ledger_refused';
        if ($code!==0) { throw new RuntimeException('Inert worker failed; diagnostics suppressed.'); }
        return $out;
    };
    $result=$run();
    if ($result==='ledger_refused') {
        $q=$pdo->prepare('SELECT status FROM scheduled_notifications WHERE id=?');
        foreach ($ids as $id) { $q->execute([$id]); if ($q->fetchColumn()!=='pending') throw new RuntimeException('Legacy job changed.'); }
        if (is_file($base . '/calls.txt')) throw new RuntimeException('Legacy worker bypassed ledger.');
        if ($run()!=='ledger_refused') throw new RuntimeException('Repeated legacy worker bypass.');
        echo "3 notification worker ledger refusal checks passed.\n";
        return;
    }
    if ($result!=="Processed scheduled notifications: 4\n") { throw new RuntimeException('Worker due count mismatch.'); }
    $q=$pdo->prepare('SELECT status FROM scheduled_notifications WHERE id=?'); $states=[];
    foreach ($ids as $id) { $q->execute([$id]); $states[]=$q->fetchColumn(); }
    if ($states!==['sent','failed','sent','failed','pending']) { throw new RuntimeException('Worker database outcomes mismatch.'); }
    if (file($base . '/calls.txt',FILE_IGNORE_NEW_LINES)!==['email','email','sms','sms']) { throw new RuntimeException('Worker transport call count mismatch.'); }
    if ($run()!=="Processed scheduled notifications: 0\n" || count(file($base . '/calls.txt'))!==4) { throw new RuntimeException('Worker repeated due delivery.'); }
    echo "5 notification worker database/transport checks passed.\n";
} finally {
    foreach ($ids as $id) { $pdo->prepare('DELETE FROM scheduled_notifications WHERE id=?')->execute([$id]); }
    if (is_dir($base)) {
        $items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) { $item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname()); }
        rmdir($base);
    }
}

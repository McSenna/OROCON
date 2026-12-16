<?php
declare(strict_types=1);
require_once __DIR__ . '/support/FunctionalDatabase.php';
$pdo = oc05FunctionalDatabase();
if (!is_file(__DIR__ . '/../synthetic/notifications/DeliveryLedger.php')) {
    fwrite(STDERR, "FAIL: durable synthetic claim implementation is unavailable.\n"); exit(1);
}
require_once __DIR__ . '/../synthetic/notifications/DeliveryLedger.php';
$checks = 0;
$check = static function(bool $ok, string $name) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
    $checks++;
};
$refused = static function(callable $action): bool {
    try { $action(); return false; } catch (LedgerRefusal $e) { return true; }
};
$ledger = new DeliveryLedger($pdo);
$users = []; $logs = []; $jobs = []; $attempts = [];
$fixture = 'ledger_' . bin2hex(random_bytes(10));
$history = static function() use ($pdo): string {
    return hash('sha256', serialize([
        $pdo->query('SELECT * FROM notification_logs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        $pdo->query('SELECT * FROM scheduled_notifications ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
    ]));
};
$before = $history();
try {
    $s = $pdo->prepare("INSERT INTO users(name,email,phone_number,password,role,verification_status) VALUES (?,?,?,?,'admin','verified')");
    $s->execute(['Synthetic ledger administrator', $fixture . '@testing.invalid', '+639000000000', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
    $actor = (int)$pdo->lastInsertId(); $users[] = $actor;
    $source = ['type'=>'email','recipient'=>$fixture . '@testing.invalid','payload'=>['subject'=>'Synthetic','body'=>'Synthetic'], 'template_type'=>'synthetic_ledger','max_retries'=>3];
    $seed = static function(array $overrides=[]) use ($ledger,$actor,$source,&$logs): int {
        $id = $ledger->seedFailure(array_replace($source,$overrides),$actor); $logs[]=$id; return $id;
    };
    $root = $seed(); $claim = $ledger->claimRetry($root,$actor);
    $attempts[] = $claim['id'];
    $check($claim['state']==='claimed' && !$pdo->inTransaction(), 'claim commits before delivery');
    $calls=0;
    $accepted = new SyntheticNotificationTransport('accepted', static function() use (&$calls,$pdo,$check): void { $check(!$pdo->inTransaction(),'no transaction at provider boundary'); $calls++; });
    $check($ledger->deliver($claim['id'],$claim['claim_token'],$accepted)==='accepted','accepted dispatch');
    $check($calls===1 && $refused(fn()=>$ledger->claimRetry($root,$actor)), 'acceptance suppresses repeated parent');
    $check($refused(fn()=>$ledger->deliver($claim['id'],$claim['claim_token'],$accepted)) && $calls===1,'accepted attempt cannot dispatch twice');
    $check($ledger->repair($claim['id']), 'audit repair is idempotent');
    $q=$pdo->prepare('SELECT COUNT(*) FROM notification_logs WHERE retry_of_id=?'); $q->execute([$root]);
    $check((int)$q->fetchColumn()===1 && $calls===1,'repair appends exactly one child without delivery');
    $check($refused(fn()=>$ledger->deliver($claim['id'],str_repeat('0',64),$accepted)),'invalid token rejected');
    $check($refused(fn()=>$ledger->complete($claim['id'],$claim['claim_token'],'rejected')),'stale completion rejected');

    $root=$seed(); $parent=$root;
    for ($i=1;$i<=3;$i++) {
        $c=$ledger->claimRetry($parent,$actor); $ledger->deliver($c['id'],$c['claim_token'],new SyntheticNotificationTransport('rejected'));
        $r=$ledger->attempt($c['id']); $check((int)$r['attempt_no']===$i && $r['suppression_key']===null,'rejected audit releases bounded retry suppression'); $parent=(int)$r['audit_log_id'];
    }
    $check($refused(fn()=>$ledger->claimRetry($parent,$actor)),'three retries exhausted');
    $check($refused(fn()=>$ledger->claimRetry($root,$actor)),'failed ancestor cannot branch');
    foreach (['admin_login_otp','registration_email_otp'] as $template) {
        $root=$seed(['template_type'=>$template]); $check($refused(fn()=>$ledger->claimRetry($root,$actor)),'OTP retry prohibited');
    }
    $root=$seed(['max_retries'=>1]); $c=$ledger->claimRetry($root,$actor); $ledger->deliver($c['id'],$c['claim_token'],new SyntheticNotificationTransport('rejected'));
    $check($refused(fn()=>$ledger->claimRetry((int)$ledger->attempt($c['id'])['audit_log_id'],$actor)),'stored lower ceiling retained');
    $root=$seed(); $c=$ledger->claimRetry($root,$actor);
    $check($ledger->deliver($c['id'],$c['claim_token'],new SyntheticNotificationTransport('timeout'))==='unknown','timeout becomes unknown');
    $check($ledger->attempt($c['id'])['suppression_key']!==null && !$ledger->repair($c['id']) && $refused(fn()=>$ledger->claimRetry($root,$actor)),'unknown retained without retry or invented audit');
    $root=$seed(); $c=$ledger->claimRetry($root,$actor); $ledger->recover($c['id'],$c['claim_token']);
    $check($ledger->attempt($c['id'])['state']==='unknown' && $refused(fn()=>$ledger->deliver($c['id'],$c['claim_token'],$accepted)),'unresolved committed claim quarantined without dispatch');
    $root=$seed(); $c=$ledger->claimRetry($root,$actor);
    $pdo->prepare('UPDATE notification_logs SET payload_json=? WHERE id=?')->execute(['{"body":"Synthetic altered"}',$root]);
    $check($refused(fn()=>$ledger->deliver($c['id'],$c['claim_token'],$accepted)),'changed source payload cannot dispatch');
    $check($refused(fn()=>$ledger->claimRetry($root,0)),'unauthorized actor refused');
    $schedule=$ledger->schedule($source,$actor,'2000-01-01 00:00:00'); $jobs[]=$schedule['source_id'];
    $check($ledger->deliver($schedule['id'],$schedule['claim_token'],$accepted)==='accepted','new enrolled schedule dispatches');
    $q=$pdo->prepare('SELECT status FROM scheduled_notifications WHERE id=?');$q->execute([$schedule['source_id']]);
    $check($q->fetchColumn()==='sent' && $refused(fn()=>$ledger->deliver($schedule['id'],$schedule['claim_token'],$accepted)),'scheduled job terminal and single dispatch');
    $future=$ledger->schedule($source,$actor,'2099-01-01 00:00:00'); $jobs[]=$future['source_id'];
    $check($refused(fn()=>$ledger->deliver($future['id'],$future['claim_token'],$accepted)) && $ledger->attempt($future['id'])['state']==='claimed','future schedule not dispatched');
    $root=$seed();
    $pdo->prepare('UPDATE notification_logs SET max_retries=9 WHERE id=?')->execute([$root]);
    $check($refused(fn()=>$ledger->claimRetry($root,$actor)),'changed enrollment ceiling cannot authorize additional retries');
    $root=$seed(); $c=$ledger->claimRetry($root,$actor); $ledger->deliver($c['id'],$c['claim_token'],new SyntheticNotificationTransport('rejected'));
    $leaf=(int)$ledger->attempt($c['id'])['audit_log_id'];
    $pdo->prepare('UPDATE notification_logs SET recipient=? WHERE id=?')->execute(['another@testing.invalid',$leaf]);
    $check($refused(fn()=>$ledger->claimRetry($leaf,$actor)),'substituted child recipient cannot acquire a claim');
    $root=$seed(); $c=$ledger->claimRetry($root,$actor);
    $duplicate=false;
    try { $pdo->prepare('INSERT INTO notification_delivery_attempts(source_kind,source_id,attempt_no,state,suppression_key,claim_token,payload_sha256,claimed_at,updated_at) VALUES (?,?,?,\'claimed\',?,?,?,NOW(6),NOW(6))')->execute(['retry',$root,2,'retry:'.$root,bin2hex(random_bytes(32)),str_repeat('0',64)]); }
    catch (PDOException $e) { $duplicate=$e->getCode()==='23000'; }
    $check($duplicate,'unique suppression key rejects an overlapping attempt in actual database');
    $legacy=$seed(); $pdo->prepare('DELETE FROM notification_delivery_attempts WHERE source_kind=\'retry\' AND source_id=?')->execute([$legacy]);
    $check($refused(fn()=>$ledger->claimRetry($legacy,$actor)),'unenrolled legacy history is never classified or dispatched');
    $bad=$seed(); $pdo->prepare('UPDATE notification_logs SET retry_of_id=? WHERE id=?')->execute([$bad,$bad]);
    $check($refused(fn()=>$ledger->claimRetry($bad,$actor)),'cyclic source identifiers cannot claim');
    $check($refused(fn()=>$ledger->deliver(0,str_repeat('0',64),$accepted)),'unknown attempt identifier refused');
    $root=$seed(['type'=>'sms','recipient'=>'+639000000000']);$c=$ledger->claimRetry($root,$actor);
    $check($ledger->deliver($c['id'],$c['claim_token'],$accepted)==='accepted' && $ledger->attempt($c['id'])['audit_log_id']!==null,'SMS uses the same claim and audit engine');
    $root=$seed();$c=$ledger->claimRetry($root,$actor);
    $cmd=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','zend.exception_ignore_args=1','-d','disable_functions=mail,curl_exec,stream_socket_client,fsockopen,pfsockopen',__DIR__.'/../synthetic/notifications/dispatch.php','--synthetic-dispatch'];
    $process=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot launch inert dispatcher.');
    fwrite($pipes[0],json_encode(['attempt_id'=>(int)$c['id'],'claim_token'=>$c['claim_token']],JSON_THROW_ON_ERROR));fclose($pipes[0]);
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    $check($exit===0 && json_decode($out,true)===['outcome'=>'accepted','synthetic'=>true] && $ledger->attempt($c['id'])['audit_log_id']!==null,'CLI inert dispatcher consumes committed claim and persists history');
    $root=$seed();$c=$ledger->claimRetry($root,$actor);$ledger->deliver($c['id'],$c['claim_token'],new SyntheticNotificationTransport('rejected'));
    $leaf=(int)$ledger->attempt($c['id'])['audit_log_id'];$c=$ledger->claimRetry($leaf,$actor);
    $pdo->prepare("UPDATE notification_logs SET status='success' WHERE id=?")->execute([$root]);$beforeCalls=$calls;
    $check($refused(fn()=>$ledger->deliver($c['id'],$c['claim_token'],$accepted)) && $calls===$beforeCalls,'changed successful ancestor after claim prevents dispatch');
    $root=$seed();$c=$ledger->claimRetry($root,$actor);
    $pdo->prepare("INSERT INTO notification_logs(user_id,retry_of_id,type,recipient,message,status,payload_json,template_type,retry_count,max_retries) SELECT user_id,id,type,recipient,message,'failed',payload_json,template_type,1,max_retries FROM notification_logs WHERE id=?")->execute([$root]);$beforeCalls=$calls;
    $check($refused(fn()=>$ledger->deliver($c['id'],$c['claim_token'],$accepted)) && $calls===$beforeCalls,'new child after claim prevents external dispatch');
    echo "$checks synthetic delivery ledger behavioral checks passed.\n";
} finally {
    foreach ($users as $id) {
        $pdo->prepare('DELETE FROM notification_delivery_attempts WHERE requested_by=?')->execute([$id]);
        $pdo->prepare('DELETE FROM notification_logs WHERE user_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM scheduled_notifications WHERE user_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    }
    if ($history()!==$before) throw new RuntimeException('Historical notification rows changed.');
}

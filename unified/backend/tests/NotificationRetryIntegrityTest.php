<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
$pdo=oc05FunctionalDatabase(); $root=dirname(__DIR__); $ids=[]; $users=[]; $checks=0;
if ((int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='notification_delivery_attempts'")->fetchColumn()!==0) {
    // The old adapter path is deliberately disabled after synthetic cutover.
    // Its former behavioral matrix is covered by NotificationDeliveryLedgerTest.
    require __DIR__ . '/NotificationLedgerLegacyGateTest.php';
    return;
}
$base=sys_get_temp_dir() . '/oc5f_retry_' . bin2hex(random_bytes(10));
$check=static function(bool $ok,string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); $checks++; };
$insert=static function(string $status='failed',int $count=0,int $max=3,?int $parent=null,string $type='email',string $template='synthetic',?int $user=null) use ($pdo,&$ids): int {
    $s=$pdo->prepare('INSERT INTO notification_logs(user_id,retry_of_id,type,recipient,message,status,payload_json,template_type,retry_count,max_retries) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $s->execute([$user,$parent,$type,$type==='email'?'synthetic@example.invalid':'+639000000000','Synthetic', $status,
        json_encode($type==='email'?['subject'=>'Synthetic','body_html'=>'Synthetic']:['body'=>'Synthetic'],JSON_THROW_ON_ERROR),$template,$count,$max]);
    $id=(int)$pdo->lastInsertId(); $ids[]=$id; return $id;
};
try {
    foreach (['','/controllers','/config','/helpers','/services','/sessions'] as $dir) mkdir($base . $dir,0700);
    copy($root . '/controllers/NotificationController.php',$base . '/controllers/NotificationController.php');
    if (is_file($root . '/services/NotificationRetryService.php')) copy($root . '/services/NotificationRetryService.php',$base . '/services/NotificationRetryService.php');
    foreach (['config/database.php','helpers/response.php','helpers/admin.php'] as $file) file_put_contents($base . '/' . $file,'<?php require_once ' . var_export($root . '/' . $file,true) . ';');
    $bootstrap=var_export($root . '/helpers/func_test_guard.php',true);
    file_put_contents($base . '/entry.php','<?php require_once ' . $bootstrap . '; oroconnect_func_boot(); require __DIR__ . "/controllers/NotificationController.php"; NotificationController::retry();');
    $delivery=<<<'PHP'
<?php
require_once __ROOT__ . '/services/NotificationLogService.php';
final class MailService {
    public static function send($recipient,$subject,$body,$user=null,$parent=null,$payload=null,$template=null,$count=0,$max=3): bool {
        $pdo=getDatabase(); if ($pdo->inTransaction()) throw new RuntimeException('Provider called inside transaction');
        file_put_contents(__DIR__ . '/../calls.txt',"call\n",FILE_APPEND|LOCK_EX);
        if (is_file(__DIR__ . '/../hold')) {
            file_put_contents(__DIR__ . '/../entered','ready');
        $deadline=microtime(true)+10;
        while (true) {
            clearstatcache(true,__DIR__ . '/../hold');
            if (!is_file(__DIR__ . '/../hold')) break;
            if (microtime(true)>$deadline) throw new RuntimeException('Synthetic barrier expired');
            usleep(10000);
        }
        }
        $ok=!is_file(__DIR__ . '/../fail');
        if (!is_file(__DIR__ . '/../drop_audit')) NotificationLogService::log($user,'email',$recipient,'Synthetic',$ok?'success':'failed',null,$payload,$template,$count,$max,$parent);
        return $ok;
    }
    public static function sendRetryFromStoredSummary($recipient,$message,$user,$parent,$count,$max): bool { return self::send($recipient,'Synthetic',$message,$user,$parent,null,null,$count,$max); }
}
PHP;
    file_put_contents($base . '/services/MailService.php',str_replace('__ROOT__',var_export($root,true),$delivery));
    file_put_contents($base . '/services/SMSService.php','<?php require_once __DIR__ . "/MailService.php"; class SMSService { public static function send($recipient,$body,$user=null,$parent=null,$payload=null,$template=null,$count=0,$max=3): bool { return MailService::send($recipient,"Synthetic",$body,$user,$parent,$payload,$template,$count,$max); } }');
    $admin=oc06User($pdo,'admin','verified'); $users[]=$admin;
    $resident=oc06User($pdo); $users[]=$resident;
    $makeSession=static function(int $user) use ($base): string { $sid=bin2hex(random_bytes(24)); file_put_contents($base . '/sessions/sess_' . $sid,'user_id|i:' . $user . ';'); return $sid; };
    $adminSession=$makeSession($admin); $residentSession=$makeSession($resident);
    $open=static function(int $id,string $sid) use ($base): array {
        $body=json_encode(['notification_id'=>$id],JSON_THROW_ON_ERROR);
        $env=array_merge(getenv(),['REDIRECT_STATUS'=>'200','REQUEST_METHOD'=>'POST','SCRIPT_FILENAME'=>$base . '/entry.php','SCRIPT_NAME'=>'/entry.php',
            'CONTENT_TYPE'=>'application/json','CONTENT_LENGTH'=>(string)strlen($body),'HTTP_COOKIE'=>'oroconnect_func_session=' . $sid,'REMOTE_ADDR'=>'oc5f-synthetic']);
        $cmd=[dirname(PHP_BINARY) . '/php-cgi.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring',
            '-d','session.save_path=' . $base . '/sessions','-d','display_errors=0','-d','zend.exception_ignore_args=1',
            '-d','disable_functions=mail,curl_exec,stream_socket_client,fsockopen,pfsockopen','-f',$base . '/entry.php'];
        $process=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
        if (!is_resource($process)) throw new RuntimeException('Cannot launch inert retry request');
        fwrite($pipes[0],$body); fclose($pipes[0]); return [$process,$pipes];
    };
    $finish=static function(array $job): array {
        [$process,$pipes]=$job; $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($process);
        if (str_contains($out . $err,'[2002]') || str_contains($out . $err,'server has gone away')) throw new RuntimeException('Database unavailable; testing stopped.');
        if ($code!==0 || !preg_match('/\A(.*?)\r?\n\r?\n(.*)\z/s',$out,$parts)) throw new RuntimeException('Inert retry request failed; raw diagnostics suppressed');
        try { return json_decode($parts[2],true,512,JSON_THROW_ON_ERROR); }
        catch (JsonException $e) {
            $tags=[];
            foreach (['Fatal error','Warning','Forbidden','session','require_once','PDO','NotificationLogService','MailService'] as $tag) if (str_contains($out . $err,$tag)) $tags[]=$tag;
            if (preg_match('/Uncaught ([A-Za-z\\\\]+)(?::|\s)/',$out . $err,$m)) $tags[]=$m[1];
            throw new RuntimeException('Inert retry invalid JSON; diagnostic tags: ' . implode(',', $tags));
        }
    };
    $call=static fn(int $id,string $sid): array=>$finish($open($id,$sid));
    $calls=static fn(): int=>is_file($base . '/calls.txt')?count(file($base . '/calls.txt')):0;
    $children=static function(int $id) use ($pdo): array { $s=$pdo->prepare('SELECT id,status,retry_count,max_retries FROM notification_logs WHERE retry_of_id=? ORDER BY id'); $s->execute([$id]); return $s->fetchAll(PDO::FETCH_ASSOC); };

    $parent=$insert(user:$admin); $first=$call($parent,$adminSession);
    $check($first['success']===true && $calls()===1 && count($children($parent))===1,'normal retry has one committed child and one inert provider invocation');
    $again=$call($parent,$adminSession);
    $check(!$again['success'] && $calls()===1 && count($children($parent))===1,'repeated parent retry cannot redeliver after success');

    file_put_contents($base . '/fail','1'); $parent=$insert(user:$admin); $before=$calls();
    $call($parent,$adminSession); $row=$children($parent)[0];
    $check($row['status']==='failed' && (int)$row['retry_count']===1,'known failure remains a durable failed child');
    $call($parent,$adminSession);
    $check($calls()===$before+1 && count($children($parent))===1,'repeated failed parent uses its existing child rather than creating siblings');
    for ($attempt=2;$attempt<=3;$attempt++) { $call((int)$row['id'],$adminSession); $row=$children((int)$row['id'])[0]; $check((int)$row['retry_count']===$attempt,'stored retry ordinal retained'); }
    $call((int)$row['id'],$adminSession);
    $check($calls()===$before+3 && $children((int)$row['id'])===[],'existing three-retry ceiling remains enforced');
    unlink($base . '/fail');

    foreach (['admin_login_otp','registration_email_otp'] as $template) { $id=$insert(max:0,template:$template,user:$admin); $before=$calls(); $r=$call($id,$adminSession); $check(!$r['success'] && $calls()===$before && $children($id)===[],'OTP notification stays non-retryable'); }
    $id=$insert(status:'success',user:$admin); $before=$calls(); $r=$call($id,$adminSession); $check(!$r['success'] && $calls()===$before,'already-successful notification never reaches provider');
    $parent=$insert(user:$admin); $leaf=$insert(count:1,parent:$parent,user:$admin); $insert(status:'success',count:2,parent:$leaf,user:$admin);
    $before=$calls(); $r=$call($leaf,$adminSession); $check(!$r['success'] && $calls()===$before,'successful descendant suppresses stale ancestor retry');
    foreach (['',$residentSession] as $sid) { $before=$calls(); $r=$call($parent,$sid); $check(!$r['success'] && $calls()===$before,'non-administrator cannot retry'); }

    $parent=$insert(user:$admin); $before=$calls(); file_put_contents($base . '/hold','1'); $job=$open($parent,$adminSession);
    $deadline=microtime(true)+10;
    while (true) { clearstatcache(true,$base . '/entered'); if (is_file($base . '/entered')) break; if (microtime(true)>$deadline) throw new RuntimeException('Provider barrier did not open'); usleep(10000); }
    // Separate admin session avoids PHP's session-file lock masking retry races.
    $other=$call($parent,$makeSession($admin)); unlink($base . '/hold'); $completed=$finish($job);
    $check(!$other['success'] && $completed['success'] && $calls()===$before+1 && count($children($parent))===1,
        'concurrent administrators cannot dispatch the same retry twice [other=' . (int)$other['success'] . ',first=' . (int)$completed['success'] . ',calls=' . ($calls()-$before) . ',children=' . count($children($parent)) . ']');
    $parent=$insert(type:'sms',user:$admin); $before=$calls(); $r=$call($parent,$adminSession);
    $check($r['success'] && $calls()===$before+1 && $children($parent)[0]['status']==='success','SMS retry uses the same canonical locking and outcome checks');
    $parent=$insert(max:1,user:$admin); $call($parent,$adminSession); $before=$calls(); $r=$call($parent,$adminSession);
    $check(!$r['success'] && $calls()===$before,'a stored lower ceiling is not raised to the default');
    foreach (['admin_login_otp','registration_email_otp'] as $template) { $parent=$insert(max:3,template:$template,user:$admin); $before=$calls(); $r=$call($parent,$adminSession); $check(!$r['success'] && $calls()===$before,'OTP template remains non-retryable even if retry metadata is inconsistent'); }
    $a=$insert(user:$admin); $b=$insert(parent:$a,count:1,user:$admin); $pdo->prepare('UPDATE notification_logs SET retry_of_id=? WHERE id=?')->execute([$b,$a]);
    $before=$calls(); $r=$call($a,$adminSession); $check(!$r['success'] && $calls()===$before,'cyclic ancestry fails closed without dispatch');
    $parent=$insert(user:$admin); $leaf=$insert(parent:$parent,count:1,user:$admin); $insert(parent:$parent,count:1,user:$admin);
    $before=$calls(); $r=$call($leaf,$adminSession); $check(!$r['success'] && $calls()===$before,'legacy forked chains require review instead of inferred retry policy');
    $parent=$insert(user:$admin); file_put_contents($base . '/drop_audit','1'); $before=$calls(); $r=$call($parent,$adminSession); unlink($base . '/drop_audit');
    $check(!$r['success'] && ($r['data']['audit_persistence_failed']??false) && ($r['data']['review_required']??false)
        && $calls()===$before+1 && $children($parent)===[],'accepted but unpersisted outcome is explicitly reported for review, not claimed durable');
    // Do not dispatch this unresolved outcome again: durable suppression is a
    // schema/policy gate, not something this test or API flag can guarantee.
    echo "$checks notification retry integrity checks passed.\n";
} finally {
    if (is_file($base . '/hold')) unlink($base . '/hold');
    foreach (array_reverse($ids) as $id) { $pdo->prepare('DELETE FROM notification_logs WHERE retry_of_id=?')->execute([$id]); $pdo->prepare('DELETE FROM notification_logs WHERE id=?')->execute([$id]); }
    foreach ($users as $id) {
        // Descendants created by the inert provider need not be seed IDs.
        // Every row here belongs to this exclusively-created synthetic actor.
        $pdo->prepare('DELETE FROM notification_logs WHERE user_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    }
    if (is_dir($base)) { $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST); foreach ($files as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname()); rmdir($base); }
}

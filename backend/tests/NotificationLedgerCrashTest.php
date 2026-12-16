<?php
declare(strict_types=1);
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/../synthetic/notifications/DeliveryLedger.php';
$pdo=oc05FunctionalDatabase(); $ledger=new DeliveryLedger($pdo); $checks=0; $actor=null;
$base=sys_get_temp_dir().'/oc_ledger_'.bin2hex(random_bytes(10)); mkdir($base,0700);
$check=static function(bool $ok,string $name) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$name); $checks++; };
$count=static function() use ($base): int { clearstatcache(true,$base.'/calls'); return is_file($base.'/calls')?count(file($base.'/calls')):0; };
$open=static function(array $request) use ($base): array {
    $path=$base.'/request_'.bin2hex(random_bytes(8)).'.json'; $request['base']=$base; file_put_contents($path,json_encode($request,JSON_THROW_ON_ERROR));
    $cmd=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','zend.exception_ignore_args=1','-d','disable_functions=mail,curl_exec,stream_socket_client,fsockopen,pfsockopen',__DIR__.'/support/NotificationLedgerProcess.php',$path];
    $p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes); if (!is_resource($p)) throw new RuntimeException('Cannot launch synthetic process.'); fclose($pipes[0]);
    return [$p,$pipes];
};
$staleAuditObserved=false;
$finish=static function(array $job) use (&$staleAuditObserved): int {
    [$p,$pipes]=$job; $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]);fclose($pipes[2]); $code=proc_close($p);
    if (str_contains($err.$out,'Database unavailable; testing stopped.') || str_contains($err.$out,'[2002]')) throw new RuntimeException('Database unavailable; testing stopped.');
    if (str_contains($err,'ledger_error=missing_linked_audit')) $staleAuditObserved=true;
    return $code;
};
$run=static fn(array $r): int=>$finish($open($r));
$latest=static function(int $root) use ($pdo): array { $q=$pdo->prepare("SELECT * FROM notification_delivery_attempts WHERE source_kind='retry' AND source_id=? ORDER BY attempt_no DESC LIMIT 1");$q->execute([$root]);return $q->fetch(PDO::FETCH_ASSOC); };
try {
    $s=$pdo->prepare("INSERT INTO users(name,email,phone_number,password,role,verification_status) VALUES ('Synthetic ledger administrator',?,? ,?,'admin','verified')");
    $s->execute([basename($base).'@testing.invalid','+639000000000',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT)]); $actor=(int)$pdo->lastInsertId();
    $source=['type'=>'email','recipient'=>basename($base).'@testing.invalid','payload'=>['body'=>'Synthetic','subject'=>'Synthetic'],'template_type'=>'synthetic_ledger'];
    foreach (['claim_before_commit','claim_after_commit'] as $fault) {
        $root=$ledger->seedFailure($source,$actor); $before=$count();
        $check($run(['action'=>'claim','parent'=>$root,'actor'=>$actor,'fault'=>$fault])===70,'claim crash process exits');
        $a=$latest($root);
        $check((int)$a['attempt_no']===($fault==='claim_before_commit'?0:1) && $count()===$before,'claim commit crash preserves durable boundary');
        if ($fault==='claim_after_commit') { $ledger->recover((int)$a['id'],$a['claim_token']); $check($ledger->attempt((int)$a['id'])['state']==='unknown' && $count()===$before,'postcommit claim recovery never sends'); }
        else { $c=$ledger->claimRetry($root,$actor); $check($c['state']==='claimed','rolled-back claim permits first real claim'); }
    }
    foreach (['after_dispatch_commit','after_acceptance','outcome_commit','audit_insert','audit_commit','after_outcome_commit','after_audit_commit'] as $fault) {
        $root=$ledger->seedFailure($source,$actor); $c=$ledger->claimRetry($root,$actor); $before=$count();
        $code=$run(['action'=>'deliver','attempt'=>$c['id'],'fault'=>$fault]);
        $check(in_array($code,[4,70],true),'fault process interrupted at expected boundary');
        $a=$ledger->attempt($c['id']);
        $accepted=in_array($fault,['audit_insert','audit_commit','after_outcome_commit','after_audit_commit'],true);
        $check($a['state']===($accepted?'accepted':'dispatching') && $a['suppression_key']!==null,'fault retains durable suppression');
        $after=$count(); $check($after-$before===($fault==='after_dispatch_commit'?0:1),'fault delivery invocation count');
        $ledger->recover($c['id'],$c['claim_token']); $ledger->recover($c['id'],$c['claim_token']);
        $a=$ledger->attempt($c['id']);
        $check($a['state']===($accepted?'accepted':'unknown') && $count()===$after,'recovery twice makes zero additional provider calls');
        $q=$pdo->prepare('SELECT COUNT(*) FROM notification_logs WHERE retry_of_id=?');$q->execute([$root]);
        $check((int)$q->fetchColumn()===($accepted?1:0),'audit repaired exactly once only for known outcome');
        $check($run(['action'=>'deliver','attempt'=>$c['id']])===3 && $count()===$after,'replayed attempt refuses dispatch after recovery');
    }
    $root=$ledger->seedFailure($source,$actor);$c=$ledger->claimRetry($root,$actor);$before=$count();
    $check($run(['action'=>'deliver','attempt'=>$c['id'],'outcome'=>'timeout'])===0,'acceptance then timeout simulated');
    $ledger->recover($c['id'],$c['claim_token']);
    $check($ledger->attempt($c['id'])['state']==='unknown' && $count()===$before+1,'timeout cannot trigger automatic resend');
    foreach (['retry','scheduled'] as $kind) {
        @unlink($base.'/entered'); file_put_contents($base.'/hold','hold'); $before=$count();
        if ($kind==='retry') { $root=$ledger->seedFailure($source,$actor); $request=['action'=>'retry','parent'=>$root,'actor'=>$actor]; }
        else { $c=$ledger->schedule($source,$actor,'2000-01-01 00:00:00');$request=['action'=>'deliver','attempt'=>$c['id']]; }
        $first=$open($request+['barrier'=>true]); $deadline=microtime(true)+10;
        do { clearstatcache(true,$base.'/entered'); if (is_file($base.'/entered')) break; if (microtime(true)>$deadline) throw new RuntimeException('Provider barrier unavailable.');usleep(10000); } while(true);
        $second=$run($request); unlink($base.'/hold'); $firstCode=$finish($first);
        $check($second===3 && $firstCode===0 && $count()===$before+1,'concurrent '.$kind.' dispatchers invoke provider once');
        $a=$kind==='retry'?$latest($root):$ledger->attempt($c['id']);
        $check($a['state']==='accepted' && $a['audit_log_id']!==null,'concurrent dispatch has one durable terminal attempt');
    }
    // Separate recovery processes contend on the same accepted/audit-missing row.
    $root=$ledger->seedFailure($source,$actor);$c=$ledger->claimRetry($root,$actor);
    $run(['action'=>'deliver','attempt'=>$c['id'],'fault'=>'audit_insert']);$before=$count();
    $pdo->beginTransaction();
    $pdo->prepare('SELECT id FROM notification_logs WHERE id=? FOR UPDATE')->execute([$root]);
    $a=$open(['action'=>'repair','attempt'=>$c['id'],'repair_marker'=>'a']);
    $b=$open(['action'=>'repair','attempt'=>$c['id'],'repair_marker'=>'b']);
    try {
        $deadline=microtime(true)+10;
        do {
            clearstatcache();
            $ready=is_file($base.'/repair_entered_a') && is_file($base.'/repair_entered_b');
            if (!$ready) usleep(10000);
        } while (!$ready && microtime(true)<$deadline);
    } finally { $pdo->rollBack(); }
    // Always reap both processes before asserting or removing their fixtures.
    $firstRepair=$finish($a); $secondRepair=$finish($b);
    $check($ready,'both recovery snapshots precede serialized repair');
    $check(!$staleAuditObserved,'concurrent recovery uses current linked audit without stale snapshot refusal');
    $check($firstRepair===0 && $secondRepair===0 && $count()===$before,'concurrent recovery never sends');
    $q=$pdo->prepare('SELECT COUNT(*) FROM notification_logs WHERE retry_of_id=?');$q->execute([$root]);
    $check((int)$q->fetchColumn()===1,'concurrent recovery appends one audit child');
    $root=$ledger->seedFailure($source,$actor);$c=$ledger->claimRetry($root,$actor);$before=$count();
    $check($run(['action'=>'deliver','attempt'=>$c['id'],'outcome'=>'rejected','fault'=>'audit_insert'])===4,'rejected outcome audit failure observed');
    $a=$ledger->attempt($c['id']);
    $check($a['state']==='rejected' && $a['audit_log_id']===null && $a['suppression_key']!==null,'rejection remains suppressed until audit commit');
    $ledger->recover($c['id'],$c['claim_token']);$a=$ledger->attempt($c['id']);
    $next=$ledger->claimRetry((int)$a['audit_log_id'],$actor);
    $check($a['suppression_key']===null && (int)$next['attempt_no']===2 && $count()===$before+1,'audit-only rejection recovery permits next bounded claim without resending');
    echo "$checks synthetic ledger crash/concurrency checks passed.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (is_file($base.'/hold')) unlink($base.'/hold');
    if ($actor!==null) {
        $pdo->prepare('DELETE FROM notification_delivery_attempts WHERE requested_by=?')->execute([$actor]);
        $pdo->prepare('DELETE FROM notification_logs WHERE user_id=?')->execute([$actor]);
        $pdo->prepare('DELETE FROM scheduled_notifications WHERE user_id=?')->execute([$actor]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$actor]);
    }
    foreach (glob($base.'/*') as $file) unlink($file); rmdir($base);
}

<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
$pdo=oc05FunctionalDatabase(); $client=new FunctionalCgiClient(); $ids=[]; $notifications=[]; $environment=[]; $checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void { if (!$ok) { throw new RuntimeException('Notification authorization failed: ' . $label); } $checks++; };
try {
    $resident=oc06User($pdo); $ids[]=$resident; $admin=oc06User($pdo,'admin','verified'); $ids[]=$admin;
    $sessions=[''=>'anonymous', $client->session(['pending_admin_2fa'=>['admin_id'=>$admin,'otp_id'=>1,'created_at'=>time()]])=>'pending OTP',
        $client->session(['user_id'=>$resident,'role'=>'resident'])=>'resident'];
    $before=(int)$pdo->query('SELECT COUNT(*) FROM notification_logs')->fetchColumn();
    foreach ($sessions as $sid=>$label) {
        foreach (['notifications','notifications/analytics','notifications/recent','notifications/scheduled','notifications/detail/1'] as $route) {
            $r=$client->call($route,'GET',[],(string)$sid);
                $check(in_array($r['status'],[401,403],true) && !$r['json']['success'],$label . ' denied read ' . $route . ' status=' . $r['status']);
        }
        foreach (['notifications/retry','notifications/schedule'] as $route) {
            $r=$client->call($route,'POST',['notification_id'=>1],(string)$sid);
            $check(in_array($r['status'],[401,403],true) && !$r['json']['success'],$label . ' denied write');
        }
    }
    $sid=$client->session(['user_id'=>$admin,'role'=>'admin']);
    foreach (['notifications','notifications/analytics','notifications/recent','notifications/scheduled'] as $route) {
        $r=$client->call($route,'GET',[],$sid); $check($r['status']===200 && $r['json']['success'],'authorized admin read');
    }
    $check((int)$pdo->query('SELECT COUNT(*) FROM notification_logs')->fetchColumn()===$before,'denials/read operations do not deliver or log messages');
    // Explicit invalid process overrides suppress the real local credentials.
    // Exercise actual service/controller/audit failure paths with socket/mail
    // delivery additionally disabled by FunctionalCgiClient.
    $sentinel='placeholder-' . bin2hex(random_bytes(20));
    foreach (['SMTP_HOST','SMTP_PORT','SMTP_USERNAME','SMTP_PASSWORD','SMTP_FROM_EMAIL','SMTP_FROM_NAME','SMS_API_KEY','SMS_DEVICE_ID'] as $suffix) {
        $key='OROCONNECT_' . $suffix; $environment[$key]=getenv($key); putenv($key . '=' . $sentinel);
    }
    foreach (['email','sms'] as $type) {
        $payload=$type==='email'?['subject'=>'Synthetic','body_html'=>'Synthetic']:['body'=>'Synthetic'];
        $s=$pdo->prepare("INSERT INTO notification_logs(user_id,type,recipient,message,status,payload_json,max_retries) VALUES (?,?,?,'Synthetic','failed',?,3)");
        $s->execute([$admin,$type,$type==='email'?'synthetic@testing.invalid':'+639000000000',json_encode($payload,JSON_THROW_ON_ERROR)]);
        $id=(int)$pdo->lastInsertId(); $notifications[]=$id;
        $r=$client->call('notifications/retry','POST',['notification_id'=>$id],$sid);
        $check($r['status']===503 && !$r['json']['success'] && $r['json']['data']['review_required']===true,'legacy synthetic API cannot bypass ledger');
        $check(!str_contains(json_encode($r,JSON_THROW_ON_ERROR),$sentinel),'API excludes configured secret sentinel');
        $q=$pdo->prepare('SELECT status,provider_response,payload_json,message FROM notification_logs WHERE retry_of_id=?');
        $q->execute([$id]); $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $check($rows===[],'refused legacy retry neither dispatches nor creates audit');
    }
    echo "$checks notification route authorization checks passed.\n";
} finally {
    foreach ($environment as $key=>$value) { putenv($value===false?$key:$key . '=' . $value); }
    foreach ($notifications as $id) { $pdo->prepare('DELETE FROM notification_logs WHERE retry_of_id=?')->execute([$id]); $pdo->prepare('DELETE FROM notification_logs WHERE id=?')->execute([$id]); }
    foreach ($ids as $id) { $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]); }
    $client->cleanup();
}

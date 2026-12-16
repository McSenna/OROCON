<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/../services/ResidentUpdateService.php';

// Real CGI requests through func_test.php: no authentication hooks or login/OTP.
// Synthetic account sessions and committed fixtures are owned and cleaned here.
$pdo = oc05FunctionalDatabase();
$client = new FunctionalCgiClient();
$checks = 0;
$admin = $target = $member = $resident = 0;
$children = [];
$check = static function (bool $ok, string $label) use (&$checks): void {
    $checks++;
    if (!$ok) { throw new RuntimeException('FAILED: ' . $label); }
};
$open = static fn(string $route,string $method,array $payload,?string $session): array => $client->open($route,$method,$payload,$session??'');
$finish = static fn(array $child): array => $client->finish($child);
$call = static fn(string $route,string $method,array $payload,?string $session): array => $client->call($route,$method,$payload,$session??'');
try {
    $pdo->beginTransaction();
    $insert = $pdo->prepare('INSERT INTO users (name,email,password,phone_number,role,verification_status) VALUES (:name,:email,:password,:phone,:role,:status)');
    $nonce = bin2hex(random_bytes(8));
    foreach ([['admin','verified'], ['resident','suspended'], ['resident','verified']] as $index => [$role, $status]) {
        $insert->execute(['name'=>'OC05 Synthetic ' . $index, 'email'=>'oc05_cgi_' . $nonce . '_' . $index . '@example.invalid',
            'password'=>password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), 'phone'=>'09000000000', 'role'=>$role, 'status'=>$status]);
        if ($index === 0) { $admin = (int)$pdo->lastInsertId(); }
        elseif ($index === 1) { $target = (int)$pdo->lastInsertId(); }
        else { $member = (int)$pdo->lastInsertId(); }
    }
    $pdo->prepare("INSERT INTO residents (user_id,first_name,middle_name,last_name,suffix,purok,address,occupation,record_source,masterlist_status,verification_status)
        VALUES (:user,'OC05','Synthetic','CGI',NULL,'Synthetic Purok','Synthetic address','Initial role','existing_system','inactive','pending')")->execute(['user'=>$target]);
    $resident = (int)$pdo->lastInsertId();
    $pdo->commit();
    $sessions = [];
    foreach ([$admin, $admin, $member] as $user) {
        $sessions[] = $client->session(['user_id'=>$user,'last_activity'=>time()]);
    }
    $read = static function () use ($pdo, $resident): array {
        $s=$pdo->prepare('SELECT * FROM residents WHERE id=:id'); $s->execute(['id'=>$resident]); return $s->fetch(PDO::FETCH_ASSOC);
    };
    $before = $read();
    $response = $call('resident/' . $resident, 'GET', [], $sessions[0]);
    $loaded = $response['json']['data']['resident'] ?? [];
    $check($response['status'] === 200 && ($loaded['update_token'] ?? '') === ResidentUpdateService::token($before), 'joined GET token matches locked raw-row token');
    $payload = ['id'=>$resident,'update_token'=>$loaded['update_token'],'occupation'=>'First role'];
    $check($call('admin/resident/update','POST',$payload,null)['status'] === 401, 'anonymous update rejected');
    $check($call('admin/resident/update','POST',$payload,$sessions[2])['status'] === 403, 'resident role update rejected');
    $check($call('admin/resident/status','POST',$payload,null)['status'] === 401, 'anonymous status update rejected');
    $check($call('admin/resident/status','POST',$payload,$sessions[2])['status'] === 403, 'resident role status update rejected');
    $check($read() === $before, 'unauthorized requests leave resident unchanged');
    $invalid=$call('admin/resident/update','POST',$payload + ['weight'=>'invalid'],$sessions[0]);
    $check($invalid['status'] === 422 && isset($invalid['json']['data']['errors']['weight']) && $read() === $before, 'controller returns field errors without partial writes');
    $response=$call('admin/resident/update','POST',$payload,$sessions[0]);
    $expected=$before; $expected['occupation']='First role';
    $check($response['status'] === 200 && $read() === $expected, 'authorized partial update through real router');
    $token=$response['json']['data']['resident']['update_token'];
    $check($token === ResidentUpdateService::token($read()), 'successful response contains current revision');
    $statusPayload=['id'=>$resident,'update_token'=>$token,'masterlist_status'=>'moved_out','reason'=>'Synthetic status review'];
    $response=$call('admin/resident/status','POST',$statusPayload,$sessions[0]);
    $check($response['status'] === 200 && $read()['masterlist_status'] === 'moved_out', 'authorized dedicated status request');
    $check($pdo->query('SELECT verification_status FROM users WHERE id=' . $target)->fetchColumn() === 'suspended', 'controller cannot reinstate suspended account');
    $current=$read(); $token=ResidentUpdateService::token($current);
    // Start both processes before waiting; separate sessions avoid PHP session serialization.
    $children[]=$open('admin/resident/update','POST',['id'=>$resident,'update_token'=>$token,'occupation'=>'Concurrent A'],$sessions[0]);
    $children[]=$open('admin/resident/update','POST',['id'=>$resident,'update_token'=>$token,'occupation'=>'Concurrent B'],$sessions[1]);
    $first=$finish(array_shift($children)); $second=$finish(array_shift($children));
    $statuses=[$first['status'],$second['status']]; sort($statuses);
    $check($statuses === [200,409], 'competing updates yield one success and one explicit conflict');
    $winner=$first['status'] === 200 ? 'Concurrent A' : 'Concurrent B';
    $check($read()['occupation'] === $winner, 'losing request cannot silently overwrite winner');
    $check((int)$pdo->query("SELECT COUNT(*) FROM resident_field_history WHERE resident_id=$resident AND field_name='occupation'")->fetchColumn() === 2, 'only winning profile changes receive history');
} catch (Throwable $e) {
    fwrite(STDERR, str_starts_with($e->getMessage(),'FAILED:') ? $e->getMessage() . PHP_EOL
        : 'Controller test failed: ' . get_class($e) . ' at ' . basename($e->getFile()) . ':' . $e->getLine() . ' code=' . $e->getCode() . PHP_EOL);
    $failed = true;
} finally {
    foreach ($children as $child) { $finish($child); }
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    $pdo->beginTransaction();
    if ($resident > 0) {
        $pdo->prepare('DELETE FROM resident_field_history WHERE resident_id=:id')->execute(['id'=>$resident]);
        $pdo->prepare('DELETE FROM residents WHERE id=:id')->execute(['id'=>$resident]);
    }
    if ($admin > 0) { $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=:id')->execute(['id'=>$admin]); }
    foreach ([$admin,$target,$member] as $id) { if ($id > 0) { $pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$id]); } }
    $pdo->commit();
    $client->cleanup();
}
if (isset($failed)) { exit(1); }
$check((int)$pdo->query('SELECT COUNT(*) FROM residents WHERE id=' . $resident)->fetchColumn() === 0, 'CGI fixtures cleaned up');
echo "PASS: $checks CGI controller/auth/concurrency checks; synthetic fixtures and sessions removed.\n";

<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/../services/ResidentUpdateService.php';
require_once __DIR__ . '/../services/ResidentEnrichmentService.php';

// Exercise real database writes, but inject an audit outage at its boundary.
class Oc05AuditFailurePdo extends PDO
{
    public bool $failAudit = false;
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->failAudit && str_contains($query, 'INSERT INTO admin_action_audit_logs')) {
            throw new RuntimeException('Injected audit persistence failure.');
        }
        return parent::prepare($query, $options);
    }
}

$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    $checks++;
    if (!$ok) { throw new RuntimeException('FAILED: ' . $label); }
};
$pdo = oc05FunctionalDatabase();
$config = oroconnect_func_load_config();
$pdo = new Oc05AuditFailurePdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
    $config['db_user'], $config['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
$pdo->beginTransaction();
try {
    $insertUser = $pdo->prepare('INSERT INTO users (name,email,password,phone_number,role,verification_status) VALUES (:name,:email,:password,:phone,:role,:status)');
    $nonce = bin2hex(random_bytes(8));
    $insertUser->execute(['name' => 'OC05 Synthetic Admin', 'email' => 'oc05_admin_' . $nonce . '@example.invalid',
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), 'phone' => '09000000000', 'role' => 'admin', 'status' => 'verified']);
    $admin = (int) $pdo->lastInsertId();
    $insertUser->execute(['name' => 'OC05 Synthetic Resident', 'email' => 'oc05_resident_' . $nonce . '@example.invalid',
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), 'phone' => '09000000001', 'role' => 'resident', 'status' => 'suspended']);
    $user = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO residents (user_id,first_name,middle_name,last_name,suffix,birthdate,address,purok,
        occupation,contact_number,weight,record_source,masterlist_status,verification_status)
        VALUES (:user,'OC05','Synthetic','Resident','Jr.','1990-01-01','Synthetic address','Synthetic Purok',
        'Synthetic occupation','09000000000',65.25,'existing_system','inactive','pending')")->execute(['user' => $user]);
    $id = (int) $pdo->lastInsertId();
    $read = static function () use ($pdo, $id): array {
        $stmt = $pdo->prepare('SELECT * FROM residents WHERE id=:id');
        $stmt->execute(['id' => $id]); return $stmt->fetch(PDO::FETCH_ASSOC);
    };
    $before = $read();
    $request = ['id' => $id, 'update_token' => ResidentUpdateService::token($before), 'contact_number' => '09000000001'];
    ResidentUpdateService::update($pdo, $admin, $id, $request, '0');
    $after = $read();
    $expected = $before; $expected['contact_number'] = '09000000001';
    $check($after === $expected, 'one-field patch preserves every omitted column, link and inactive status');
    $check($pdo->query('SELECT verification_status FROM users WHERE id=' . $user)->fetchColumn() === 'suspended', 'profile edits never reinstate the account');
    $history = $pdo->query('SELECT * FROM resident_field_history WHERE resident_id=' . $id)->fetchAll(PDO::FETCH_ASSOC);
    $check(count($history) === 1 && $history[0]['field_name'] === 'contact_number'
        && $history[0]['previous_value'] === '09000000000' && $history[0]['proposed_value'] === '09000000001'
        && $history[0]['source'] === 'admin_profile_update' && (int)$history[0]['admin_id'] === $admin, 'field provenance records actor and before/after values');
    $check((int)$pdo->query('SELECT COUNT(*) FROM admin_action_audit_logs WHERE actor_user_id=' . $admin)->fetchColumn() === 1, 'strict governance audit is recorded');
    $expectFailure = static function (array $payload, int $status, string $label, ?int $actor = null) use ($pdo, $admin, $id, $read, $check): void {
        $before = $read();
        $history = (int)$pdo->query('SELECT COUNT(*) FROM resident_field_history WHERE resident_id=' . $id)->fetchColumn();
        try { ResidentUpdateService::update($pdo, $actor ?? $admin, $id, $payload, '0'); $check(false, $label); }
        catch (ResidentUpdateException $e) { $check($e->getCode() === $status, $label); }
        $check($read() === $before && (int)$pdo->query('SELECT COUNT(*) FROM resident_field_history WHERE resident_id=' . $id)->fetchColumn() === $history, $label . ' leaves no partial write/history');
    };
    $current = static fn(): array => ['id' => $id, 'update_token' => ResidentUpdateService::token($read())];
    $expectFailure($current(), 422, 'empty update');
    $expectFailure($current() + ['occupation' => 'Must not persist', 'weight' => 'invalid'], 422, 'mixed invalid payload');
    foreach (['first_name', 'middle_name', 'last_name', 'suffix', 'purok', 'barangay', 'masterlist_status', 'verification_status', 'user_id', 'record_source'] as $field) {
        $expectFailure($current() + [$field => $field === 'user_id' ? null : 'active', 'occupation' => 'Must not persist'], 422, 'protected ' . $field);
    }
    $expectFailure($current() + ['occupation' => 'Must not persist'], 403, 'non-admin service authorization', $user);
    $expectFailure(['id' => $id, 'occupation' => 'Must not persist'], 422, 'missing revision');
    $expectFailure($request + ['occupation' => 'Stale overwrite'], 409, 'stale same-snapshot update');
    ResidentUpdateService::update($pdo, $admin, $id, $current() + ['occupation' => null, 'birthdate' => ''], '0');
    $check($read()['occupation'] === null && $read()['birthdate'] === null, 'explicit clear of optional fields');
    $statusBefore = $read();
    foreach ([['masterlist_status' => 'suspended', 'reason' => 'Synthetic'], ['masterlist_status' => 'active'],
        ['masterlist_status' => 'active', 'reason' => 'Synthetic', 'verification_status' => 'verified']] as $invalid) {
        try { ResidentUpdateService::changeStatus($pdo, $admin, $id, $current() + $invalid, '0'); $check(false, 'invalid status workflow'); }
        catch (ResidentUpdateException $e) { $check($e->getCode() === 422 && $read() === $statusBefore, 'invalid status workflow is atomic'); }
    }
    ResidentUpdateService::changeStatus($pdo, $admin, $id, $current() + ['masterlist_status' => 'moved_out', 'reason' => 'Synthetic lifecycle review'], '0');
    $statusAfter = $read();
    $expected = $statusBefore; $expected['masterlist_status'] = 'moved_out';
    $check($statusAfter === $expected, 'dedicated status workflow changes only masterlist status');
    $check((int)$pdo->query("SELECT COUNT(*) FROM resident_field_history WHERE resident_id=$id AND field_name='masterlist_status' AND source='admin_status_change' AND decision_reason='Synthetic lifecycle review'")->fetchColumn() === 1, 'status history retains explicit reason');
    $check($pdo->query('SELECT verification_status FROM users WHERE id=' . $user)->fetchColumn() === 'suspended', 'masterlist transition leaves account suspension intact');
    $pdo->prepare("INSERT INTO face_verification_logs (user_id,verification_status) VALUES (:user,'pending')")->execute(['user'=>$user]);
    $log = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO resident_field_history (resident_id,user_id,verification_log_id,field_name,previous_value,proposed_value,status)
        VALUES (:resident,:user,:log,'contact_number','09000000001','09000000003','pending')")
        ->execute(['resident'=>$id,'user'=>$user,'log'=>$log]);
    $proposal = (int)$pdo->lastInsertId();
    ResidentUpdateService::update($pdo, $admin, $id, $current() + ['contact_number'=>'09000000002'], '0');
    $decision = ResidentEnrichmentService::decideProposal($pdo, $admin, $proposal, true, 'Synthetic stale proposal review');
    $check($decision['outcome'] === 'stale' && $read()['contact_number'] === '09000000002', 'older enrichment proposal cannot overwrite administrative correction');
    $check($pdo->query('SELECT status FROM resident_field_history WHERE id=' . $proposal)->fetchColumn() === 'superseded', 'stale enrichment proposal retains superseded history');
    $atomicBefore = $read();
    $historyCount = (int)$pdo->query('SELECT COUNT(*) FROM resident_field_history WHERE resident_id=' . $id)->fetchColumn();
    $pdo->failAudit = true;
    try {
        ResidentUpdateService::update($pdo, $admin, $id, $current() + ['occupation' => 'Must roll back'], '0');
        $check(false, 'audit outage must abort profile update');
    } catch (RuntimeException $e) { $check($e->getMessage() === 'Injected audit persistence failure.', 'audit outage surfaces'); }
    $pdo->failAudit = false;
    $check($read() === $atomicBefore, 'audit outage rolls back resident mutation');
    $check((int)$pdo->query('SELECT COUNT(*) FROM resident_field_history WHERE resident_id=' . $id)->fetchColumn() === $historyCount, 'audit outage rolls back field history');
    $pdo->rollBack();
    $check((int)$pdo->query('SELECT COUNT(*) FROM residents WHERE id=' . $id)->fetchColumn() === 0, 'synthetic resident fixture rolled back');
    $check((int)$pdo->query('SELECT COUNT(*) FROM users WHERE id IN (' . $admin . ',' . $user . ')')->fetchColumn() === 0, 'synthetic account fixtures rolled back');
    echo "PASS: $checks synthetic resident database checks; all fixtures rolled back.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    fwrite(STDERR, ($e instanceof ResidentUpdateException || str_starts_with($e->getMessage(), 'FAILED:')) ? $e->getMessage() . PHP_EOL
        : 'Synthetic resident test failed: ' . get_class($e) . ' at ' . basename($e->getFile()) . ':' . $e->getLine()
          . ' code=' . $e->getCode() . ' driver=' . ($e instanceof PDOException ? ($e->errorInfo[1] ?? '') : '') . PHP_EOL);
    exit(1);
}

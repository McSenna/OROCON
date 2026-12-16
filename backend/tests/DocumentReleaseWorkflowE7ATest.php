<?php
/** OROCONNECT - E7A document ready-for-pickup and released workflow checks. */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$passed = 0;
$failed = 0;
function checkE7A(string $case, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) { $passed++; echo "PASS: {$case}\n"; return; }
    $failed++; echo "FAIL: {$case}" . ($detail !== '' ? " - {$detail}" : '') . "\n";
}
function callE7A(string $method, string $path, ?array $payload = null, ?string $sessionId = null): array
{
    $ch = curl_init('http://localhost/oroconnect/backend' . $path);
    $headers = ['Content-Type: application/json'];
    if ($sessionId !== null) $headers[] = 'Cookie: oroconnect_session=' . $sessionId;
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers]);
    if ($payload !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $body = json_decode((string) $raw, true);
    return ['status' => $status, 'body' => is_array($body) ? $body : ['raw' => $raw]];
}
function sessionE7A(int $userId): string
{
    $id = 'e7a' . bin2hex(random_bytes(12));
    session_name('oroconnect_session'); session_id($id); session_start();
    $_SESSION = ['user_id' => $userId]; session_write_close();
    return $id;
}
function userE7A(PDO $pdo, string $label, string $role = 'resident'): int
{
    $stmt = $pdo->prepare('INSERT INTO users (name, email, phone_number, password, role, verification_status) VALUES (:name, :email, :phone, :password, :role, "verified")');
    $stmt->execute([
        ':name' => 'E7A ' . $label,
        ':email' => 'e7a_' . strtolower($label) . '_' . bin2hex(random_bytes(4)) . '@example.test',
        ':phone' => '09170000004', ':password' => password_hash('E7ATestPassw0rd!', PASSWORD_DEFAULT), ':role' => $role,
    ]);
    return (int) $pdo->lastInsertId();
}
function residentE7A(PDO $pdo, ?int $userId, string $label): int
{
    $stmt = $pdo->prepare('INSERT INTO residents (user_id, first_name, last_name, resident_code, purok, masterlist_status, record_source, verification_status) VALUES (:user_id, "E7A", :last_name, :code, "Purok E7A", "active", "existing_system", "verified")');
    $stmt->execute([':user_id' => $userId, ':last_name' => $label, ':code' => 'E7A-' . bin2hex(random_bytes(3))]);
    return (int) $pdo->lastInsertId();
}
function requestE7A(PDO $pdo, ?int $userId, int $residentId, string $source, int $createdBy, string $status = 'pending'): int
{
    $stmt = $pdo->prepare('INSERT INTO document_requests (user_id, resident_id, request_source, created_by, document_type, purpose, status) VALUES (:user_id, :resident_id, :source, :created_by, "Barangay Business Clearance", "E7A workflow test", :status)');
    $stmt->execute([':user_id' => $userId, ':resident_id' => $residentId, ':source' => $source, ':created_by' => $createdBy, ':status' => $status]);
    return (int) $pdo->lastInsertId();
}

$pdo = getDatabase();
$adminId = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
$adminSession = sessionE7A($adminId);
$createdUsers = [$adminId]; $createdResidents = []; $createdRequests = [];
try {
    checkE7A('admin account is available', $adminId > 0);
    $linkedUser = userE7A($pdo, 'Linked'); $createdUsers[] = $linkedUser;
    $walkInUser = userE7A($pdo, 'WalkIn'); $createdUsers[] = $walkInUser;
    $unlinkedResident = residentE7A($pdo, null, 'Unlinked'); $createdResidents[] = $unlinkedResident;
    $onlineResident = residentE7A($pdo, $linkedUser, 'Online'); $createdResidents[] = $onlineResident;
    $walkInResident = residentE7A($pdo, $walkInUser, 'WalkIn'); $createdResidents[] = $walkInResident;

    $onlineId = requestE7A($pdo, $linkedUser, $onlineResident, 'online', $adminId); $createdRequests[] = $onlineId;
    $walkInId = requestE7A($pdo, $walkInUser, $walkInResident, 'walk_in', $adminId, 'approved'); $createdRequests[] = $walkInId;
    $unlinkedId = requestE7A($pdo, null, $unlinkedResident, 'walk_in', $adminId, 'approved'); $createdRequests[] = $unlinkedId;
    $detail = ['application_type' => 'new', 'business_name' => 'E7A Test Business', 'business_location' => 'E7A Location', 'owner_manager' => 'E7A Owner', 'postal_address' => 'E7A Address'];
    $detailStmt = $pdo->prepare('INSERT INTO business_clearance_details (document_request_id, application_type, business_name, business_location, owner_manager, postal_address) VALUES (:id, :type, :name, :location, :owner, :address)');
    $detailStmt->execute([':id' => $onlineId, ':type' => $detail['application_type'], ':name' => $detail['business_name'], ':location' => $detail['business_location'], ':owner' => $detail['owner_manager'], ':address' => $detail['postal_address']]);

    checkE7A('admin auth required', callE7A('POST', "/admin/documents/{$onlineId}/update-status", ['status' => 'ready_for_pickup'])['status'] === 401);
    $badPending = callE7A('POST', "/admin/documents/{$onlineId}/update-status", ['status' => 'released'], $adminSession);
    checkE7A('pending to released rejected', $badPending['status'] === 422);
    $rejected = callE7A('POST', "/admin/documents/{$onlineId}/reject", [], $adminSession);
    checkE7A('pending can become rejected', $rejected['status'] === 200);
    checkE7A('rejected to ready rejected', callE7A('POST', "/admin/documents/{$onlineId}/update-status", ['status' => 'ready_for_pickup'], $adminSession)['status'] === 422);
    checkE7A('rejected to released rejected', callE7A('POST', "/admin/documents/{$onlineId}/update-status", ['status' => 'released'], $adminSession)['status'] === 422);

    $processingId = requestE7A($pdo, $linkedUser, $onlineResident, 'online', $adminId); $createdRequests[] = $processingId;
    checkE7A('pending to processing accepted', callE7A('POST', "/admin/documents/{$processingId}/update-status", ['status' => 'in_progress'], $adminSession)['status'] === 200);
    checkE7A('processing to approved accepted', callE7A('POST', "/admin/documents/{$processingId}/approve", [], $adminSession)['status'] === 200);
    $beforeReadyLog = (int) $pdo->query("SELECT COUNT(*) FROM document_request_status_log WHERE document_request_id = {$processingId}")->fetchColumn();
    $ready = callE7A('POST', "/admin/documents/{$processingId}/update-status", ['status' => 'ready_for_pickup'], $adminSession);
    checkE7A('approved to ready for pickup accepted', $ready['status'] === 200);
    $afterReadyLog = (int) $pdo->query("SELECT COUNT(*) FROM document_request_status_log WHERE document_request_id = {$processingId} AND new_status = 'ready_for_pickup'")->fetchColumn();
    $afterReadyTotal = (int) $pdo->query("SELECT COUNT(*) FROM document_request_status_log WHERE document_request_id = {$processingId}")->fetchColumn();
    checkE7A('ready transition creates exactly one log', $afterReadyLog === 1 && $afterReadyTotal === $beforeReadyLog + 1);
    $released = callE7A('POST', "/admin/documents/{$processingId}/update-status", ['status' => 'released'], $adminSession);
    checkE7A('ready for pickup to released accepted', $released['status'] === 200);
    checkE7A('released transition creates exactly one log', (int) $pdo->query("SELECT COUNT(*) FROM document_request_status_log WHERE document_request_id = {$processingId} AND new_status = 'released'")->fetchColumn() === 1);
    $repeated = callE7A('POST', "/admin/documents/{$processingId}/update-status", ['status' => 'released'], $adminSession);
    checkE7A('repeated released follows idempotent API convention', $repeated['status'] === 200);
    checkE7A('repeated released creates no extra log', (int) $pdo->query("SELECT COUNT(*) FROM document_request_status_log WHERE document_request_id = {$processingId} AND new_status = 'released'")->fetchColumn() === 1);
    foreach (['pending', 'ready_for_pickup'] as $status) checkE7A("released to {$status} rejected", callE7A('POST', "/admin/documents/{$processingId}/update-status", ['status' => $status], $adminSession)['status'] === 422);
    $invalidLogCount = (int) $pdo->query("SELECT COUNT(*) FROM document_request_status_log WHERE document_request_id = {$processingId}")->fetchColumn();
    checkE7A('invalid transitions create no status log', $invalidLogCount === 4);

    $rowStmt = $pdo->prepare('SELECT user_id, resident_id, request_source, created_by, status FROM document_requests WHERE id = :id');
    $rowStmt->execute([':id' => $processingId]); $row = $rowStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    checkE7A('ownership and source remain unchanged', (int) $row['user_id'] === $linkedUser && (int) $row['resident_id'] === $onlineResident && $row['request_source'] === 'online' && (int) $row['created_by'] === $adminId && $row['status'] === 'released');
    $detailStmt = $pdo->prepare('SELECT application_type, business_name, business_location, owner_manager, postal_address FROM business_clearance_details WHERE document_request_id = :id');
    $detailStmt->execute([':id' => $onlineId]);
    checkE7A('Business Clearance detail remains unchanged', $detailStmt->fetch(PDO::FETCH_ASSOC) === $detail);

    $pdo->prepare('UPDATE users SET email = "not-an-email" WHERE id = :id')->execute([':id' => $walkInUser]);
    checkE7A('notification failure does not roll back linked walk-in release', callE7A('POST', "/admin/documents/{$walkInId}/update-status", ['status' => 'ready_for_pickup'], $adminSession)['status'] === 200 && callE7A('POST', "/admin/documents/{$walkInId}/update-status", ['status' => 'released'], $adminSession)['status'] === 200);
    checkE7A('unlinked walk-in reaches released without notification failure', callE7A('POST', "/admin/documents/{$unlinkedId}/update-status", ['status' => 'ready_for_pickup'], $adminSession)['status'] === 200 && callE7A('POST', "/admin/documents/{$unlinkedId}/update-status", ['status' => 'released'], $adminSession)['status'] === 200);
    checkE7A('unlinked walk-in keeps user_id NULL', $pdo->query("SELECT user_id FROM document_requests WHERE id = {$unlinkedId}")->fetchColumn() === null);
    $columns = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'document_requests'")->fetchAll(PDO::FETCH_COLUMN);
    checkE7A('no payment or OR fields required', !array_intersect(['amount_paid', 'or_number', 'payment_status', 'payment_method'], $columns));
} finally {
    foreach ($createdRequests as $id) { $pdo->prepare('DELETE FROM document_requests WHERE id = :id')->execute([':id' => $id]); }
    foreach ($createdResidents as $id) { $pdo->prepare('DELETE FROM residents WHERE id = :id')->execute([':id' => $id]); }
    foreach (array_reverse($createdUsers) as $id) if ($id !== $adminId) {
        $pdo->prepare('DELETE FROM user_notifications WHERE user_id = :id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM notification_logs WHERE user_id = :id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $id]);
    }
}
echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

<?php
/**
 * OROCONNECT - Phase E1 walk-in document request integration checks.
 *
 * Temporary fixtures are committed only long enough for the HTTP endpoint to see
 * them, then removed in finally. No resident or user is created by the endpoint.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$passed = 0;
$failed = 0;

function checkE1(string $case, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: {$case}\n";
        return;
    }
    $failed++;
    echo "FAIL: {$case}" . ($detail !== '' ? " - {$detail}" : '') . "\n";
}

/** @return array{status:int, body:array<string,mixed>} */
function callE1(string $method, string $path, ?array $payload, ?string $sessionId = null): array
{
    $ch = curl_init('http://localhost/oroconnect/backend' . $path);
    $headers = ['Content-Type: application/json'];
    if ($sessionId !== null) {
        $headers[] = 'Cookie: oroconnect_session=' . $sessionId;
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $decoded = json_decode((string) $raw, true);

    return ['status' => $status, 'body' => is_array($decoded) ? $decoded : ['raw' => $raw]];
}

function sessionFor(int $userId): string
{
    $sessionId = 'e1' . bin2hex(random_bytes(12));
    session_name('oroconnect_session');
    session_id($sessionId);
    session_start();
    $_SESSION = ['user_id' => $userId];
    session_write_close();
    return $sessionId;
}

function addUser(PDO $pdo, string $label): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, phone_number, password, role, verification_status)
         VALUES (:name, :email, :phone, :password, "resident", "verified")'
    );
    $stmt->execute([
        ':name' => 'E1 ' . $label,
        ':email' => 'e1_' . strtolower($label) . '_' . bin2hex(random_bytes(4)) . '@example.test',
        ':phone' => '09170000003',
        ':password' => password_hash('E1TestPassw0rd!', PASSWORD_DEFAULT),
    ]);
    return (int) $pdo->lastInsertId();
}

function addResident(PDO $pdo, ?int $userId, string $label, string $status = 'active'): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO residents (user_id, first_name, last_name, resident_code, purok, masterlist_status, record_source, verification_status)
         VALUES (:user_id, :first_name, :last_name, :code, "Purok E1", :status, "existing_system", "verified")'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':first_name' => 'E1',
        ':last_name' => $label,
        ':code' => 'E1-' . bin2hex(random_bytes(3)),
        ':status' => $status,
    ]);
    return (int) $pdo->lastInsertId();
}

$pdo = getDatabase();
$countsBefore = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) users_count,
            (SELECT COUNT(*) FROM residents) residents_count,
            (SELECT COUNT(*) FROM document_requests) documents_count'
)->fetch(PDO::FETCH_ASSOC);

$adminId = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
$unlinkedResidentId = 0;
$linkedUserId = 0;
$linkedResidentId = 0;
$inactiveResidentId = 0;
$nonAdminId = 0;
$createdRequestIds = [];
$sessionIds = [];

try {
    $unlinkedResidentId = addResident($pdo, null, 'Unlinked');
    $inactiveResidentId = addResident($pdo, null, 'Inactive', 'inactive');
    $linkedUserId = addUser($pdo, 'Linked');
    $linkedResidentId = addResident($pdo, $linkedUserId, 'Linked');
    $nonAdminId = addUser($pdo, 'NonAdmin');
    $adminSession = sessionFor($adminId);
    $nonAdminSession = sessionFor($nonAdminId);
    $sessionIds = [$adminSession, $nonAdminSession];
    checkE1('live admin account is available', $adminId > 0);

    $walkIn = callE1('POST', '/admin/document-request/create', [
        'resident_id' => $unlinkedResidentId,
        'document_type_id' => 1,
        'purpose' => 'E1 unlinked walk-in',
        'user_id' => $linkedUserId,
        'request_source' => 'online',
        'created_by' => $nonAdminId,
    ], $adminSession);
    $requestId = (int) ($walkIn['body']['data']['request']['id'] ?? 0);
    if ($requestId > 0) {
        $createdRequestIds[] = $requestId;
    }
    $rowStmt = $pdo->prepare('SELECT * FROM document_requests WHERE id = :id');
    $rowStmt->execute([':id' => $requestId]);
    $row = $rowStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    checkE1('admin creates walk-in request for unlinked active resident', $walkIn['status'] === 200 && $requestId > 0, json_encode($walkIn));
    checkE1('unlinked walk-in stores user_id NULL', array_key_exists('user_id', $row) && $row['user_id'] === null);
    checkE1('walk-in stores validated resident_id', (int) ($row['resident_id'] ?? 0) === $unlinkedResidentId);
    checkE1('walk-in stores request_source walk_in', ($row['request_source'] ?? '') === 'walk_in');
    checkE1('walk-in stores authenticated admin as created_by', (int) ($row['created_by'] ?? 0) === $adminId);

    $linkedWalkIn = callE1('POST', '/admin/document-request/create', [
        'resident_id' => $linkedResidentId,
        'document_type_id' => 1,
        'purpose' => 'E1 linked walk-in',
    ], $adminSession);
    $linkedRequestId = (int) ($linkedWalkIn['body']['data']['request']['id'] ?? 0);
    if ($linkedRequestId > 0) {
        $createdRequestIds[] = $linkedRequestId;
    }
    $rowStmt->execute([':id' => $linkedRequestId]);
    $linkedRow = $rowStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    checkE1('linked resident walk-in succeeds', $linkedWalkIn['status'] === 200 && $linkedRequestId > 0, json_encode($linkedWalkIn));
    checkE1('linked walk-in retains resident account user_id', (int) ($linkedRow['user_id'] ?? 0) === $linkedUserId);
    checkE1('linked walk-in ownership fields are server-controlled', (int) ($linkedRow['resident_id'] ?? 0) === $linkedResidentId && ($linkedRow['request_source'] ?? '') === 'walk_in' && (int) ($linkedRow['created_by'] ?? 0) === $adminId);

    $listing = callE1('GET', '/admin/documents/queue?status=', null, $adminSession);
    $listedIds = array_map(static fn (array $item): int => (int) ($item['id'] ?? 0), $listing['body']['data']['requests'] ?? []);
    checkE1('walk-in request appears in admin listing', in_array($requestId, $listedIds, true) && in_array($linkedRequestId, $listedIds, true));

    $inactive = callE1('POST', '/admin/document-request/create', [
        'resident_id' => $inactiveResidentId,
        'document_type_id' => 1,
        'purpose' => 'inactive should fail',
    ], $adminSession);
    checkE1('inactive resident is rejected', $inactive['status'] === 422);

    $missing = callE1('POST', '/admin/document-request/create', [
        'resident_id' => 2147483647,
        'document_type_id' => 1,
        'purpose' => 'missing should fail',
    ], $adminSession);
    checkE1('nonexistent resident is rejected', $missing['status'] === 404);

    $badType = callE1('POST', '/admin/document-request/create', [
        'resident_id' => $unlinkedResidentId,
        'document_type_id' => 2147483647,
        'purpose' => 'bad type should fail',
    ], $adminSession);
    checkE1('invalid document type is rejected', $badType['status'] === 422);

    $unauthenticated = callE1('POST', '/admin/document-request/create', [
        'resident_id' => $unlinkedResidentId,
        'document_type_id' => 1,
        'purpose' => 'unauthenticated should fail',
    ]);
    checkE1('unauthenticated request is rejected', $unauthenticated['status'] === 401);

    $nonAdmin = callE1('POST', '/admin/document-request/create', [
        'resident_id' => $unlinkedResidentId,
        'document_type_id' => 1,
        'purpose' => 'non-admin should fail',
    ], $nonAdminSession);
    checkE1('non-admin request is rejected', $nonAdmin['status'] === 403);

    $countsAfterCreates = $pdo->query(
        'SELECT (SELECT COUNT(*) FROM users) users_count,
                (SELECT COUNT(*) FROM residents) residents_count'
    )->fetch(PDO::FETCH_ASSOC);
    checkE1('walk-in endpoint creates no users or residents', $countsAfterCreates['users_count'] === $countsBefore['users_count'] + 2 && $countsAfterCreates['residents_count'] === $countsBefore['residents_count'] + 3);

    $onlineSource = file_get_contents(__DIR__ . '/../controllers/DocumentController.php') ?: '';
    checkE1('existing online document path remains present', str_contains($onlineSource, 'VALUES (:user_id, :resident_id, "online", :created_by'));
} finally {
    foreach ($createdRequestIds as $requestId) {
        $pdo->prepare('DELETE FROM document_requests WHERE id = :id')->execute([':id' => $requestId]);
    }
    if ($linkedUserId > 0) {
        $pdo->prepare('DELETE FROM user_notifications WHERE user_id = :id')->execute([':id' => $linkedUserId]);
        $pdo->prepare('DELETE FROM notification_logs WHERE user_id = :id')->execute([':id' => $linkedUserId]);
    }
    foreach ([$unlinkedResidentId, $inactiveResidentId, $linkedResidentId] as $residentId) {
        if ($residentId > 0) {
            $pdo->prepare('DELETE FROM residents WHERE id = :id')->execute([':id' => $residentId]);
        }
    }
    foreach ([$linkedUserId, $nonAdminId] as $userId) {
        if ($userId > 0) {
            $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $userId]);
        }
    }
}

$countsAfter = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) users_count,
            (SELECT COUNT(*) FROM residents) residents_count,
            (SELECT COUNT(*) FROM document_requests) documents_count'
)->fetch(PDO::FETCH_ASSOC);
checkE1('temporary E1 fixtures are fully cleaned up', $countsAfter === $countsBefore);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

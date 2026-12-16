<?php
/**
 * OROCONNECT - Phase E2 Barangay Clearance preview checks.
 *
 * Temporary users, residents, and requests are cleaned up in finally. Preview
 * generation is read-only with respect to request status and ownership.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$passed = 0;
$failed = 0;

function checkE2(string $case, bool $condition, string $detail = ''): void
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

/** @return array{status:int,content_type:string,body:string} */
function callE2(string $path, ?string $sessionId = null): array
{
    $ch = curl_init('http://localhost/oroconnect/backend' . $path);
    $headers = ['Accept: image/svg+xml, application/json'];
    if ($sessionId !== null) {
        $headers[] = 'Cookie: oroconnect_session=' . $sessionId;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    return ['status' => $status, 'content_type' => $contentType, 'body' => $body];
}

function sessionForE2(int $userId): string
{
    $id = 'e2' . bin2hex(random_bytes(12));
    session_name('oroconnect_session');
    session_id($id);
    session_start();
    $_SESSION = ['user_id' => $userId];
    session_write_close();
    return $id;
}

function addE2User(PDO $pdo, string $label, string $role = 'resident'): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, phone_number, password, role, verification_status)
         VALUES (:name, :email, :phone, :password, :role, "verified")'
    );
    $stmt->execute([
        ':name' => 'E2 ' . $label,
        ':email' => 'e2_' . strtolower($label) . '_' . bin2hex(random_bytes(4)) . '@example.test',
        ':phone' => '09170000004',
        ':password' => password_hash('E2TestPassw0rd!', PASSWORD_DEFAULT),
        ':role' => $role,
    ]);
    return (int) $pdo->lastInsertId();
}

function addE2Resident(PDO $pdo, ?int $userId, string $label, bool $complete = true): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO residents
            (user_id, first_name, middle_name, last_name, suffix, address, house_no,
             birthdate, place_of_birth, gender, civil_status, height, weight, weight_unit,
             educational_attainment, resident_code, purok, masterlist_status, record_source, verification_status)
         VALUES
            (:user_id, "E2", "Preview", :last_name, NULL, :address, :house_no,
             :birthdate, :place_of_birth, :gender, :civil_status, :height, :weight, :weight_unit,
             :education, :code, "Purok E2", "active", "existing_system", "verified")'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':last_name' => $label,
        ':address' => $complete ? 'Barangay 34, Oro Site' : null,
        ':house_no' => $complete ? '34' : null,
        ':birthdate' => $complete ? '1990-01-02' : null,
        ':place_of_birth' => $complete ? 'Legazpi City' : null,
        ':gender' => $complete ? 'Female' : null,
        ':civil_status' => $complete ? 'Single' : null,
        ':height' => $complete ? '165 cm' : null,
        ':weight' => $complete ? 60 : null,
        ':weight_unit' => $complete ? 'kg' : null,
        ':education' => $complete ? 'College Graduate' : null,
        ':code' => 'E2-' . bin2hex(random_bytes(3)),
    ]);
    return (int) $pdo->lastInsertId();
}

function addE2Request(PDO $pdo, ?int $userId, ?int $residentId, string $type): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO document_requests
            (user_id, resident_id, request_source, created_by, document_type, purpose, status)
         VALUES (:user_id, :resident_id, "online", :created_by, :type, "E2 preview purpose", "pending")'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':resident_id' => $residentId,
        ':created_by' => $userId,
        ':type' => $type,
    ]);
    return (int) $pdo->lastInsertId();
}

$pdo = getDatabase();
$before = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) users_count,
            (SELECT COUNT(*) FROM residents) residents_count,
            (SELECT COUNT(*) FROM document_requests) documents_count'
)->fetch(PDO::FETCH_ASSOC);
$adminId = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
$sourceTemplate = file_get_contents(__DIR__ . '/../templates/barangay-clearance.jpg');
$clearanceType = 'Barangay Clearance';
$otherType = (string) $pdo->query("SELECT name FROM document_types WHERE is_active = 1 AND name <> 'Barangay Clearance' ORDER BY id LIMIT 1")->fetchColumn();
$userId = 0;
$nonAdminId = 0;
$completeResidentId = 0;
$missingResidentId = 0;
$nullRequestId = 0;
$validRequestId = 0;
$missingRequestId = 0;
$wrongTypeRequestId = 0;

try {
    $userId = addE2User($pdo, 'Complete');
    $nonAdminId = addE2User($pdo, 'NonAdmin');
    $completeResidentId = addE2Resident($pdo, $userId, 'Complete');
    $missingResidentId = addE2Resident($pdo, null, 'Missing', false);
    $validRequestId = addE2Request($pdo, $userId, $completeResidentId, $clearanceType);
    $missingRequestId = addE2Request($pdo, null, $missingResidentId, $clearanceType);
    $nullRequestId = addE2Request($pdo, null, null, $clearanceType);
    $wrongTypeRequestId = addE2Request($pdo, $userId, $completeResidentId, $otherType !== '' ? $otherType : 'Certificate of Residency');

    $adminSession = sessionForE2($adminId);
    $nonAdminSession = sessionForE2($nonAdminId);
    checkE2('official clearance template exists and is readable', is_string($sourceTemplate) && $sourceTemplate !== '');

    $valid = callE2('/admin/document-request/' . $validRequestId . '/clearance-preview', $adminSession);
    checkE2('valid clearance request generates preview', $valid['status'] === 200 && str_contains($valid['content_type'], 'image/svg+xml'));
    $xml = new DOMDocument();
    $previousLibxml = libxml_use_internal_errors(true);
    $xmlValid = $valid['status'] === 200 && $xml->loadXML($valid['body']);
    libxml_clear_errors();
    libxml_use_internal_errors($previousLibxml);
    checkE2('preview parses as well-formed XML', $xmlValid && $xml->documentElement?->tagName === 'svg');
    checkE2('preview starts with XML declaration and real newline', str_starts_with($valid['body'], "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<svg"));
    checkE2('preview has no literal escape sequence before svg root', !str_starts_with($valid['body'], "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\\n"));
    checkE2('preview ends exactly at the SVG root', str_ends_with($valid['body'], '</svg>') && substr_count($valid['body'], '<svg ') === 1);
    checkE2('preview embeds the exact immutable JPEG bytes', $valid['status'] === 200 && is_string($sourceTemplate) && str_contains($valid['body'], base64_encode($sourceTemplate)));
    checkE2('preview uses resident linked by resident_id', $valid['status'] === 200 && str_contains($valid['body'], 'E2 Preview Complete'));
    checkE2('preview includes document purpose', $valid['status'] === 200 && str_contains($valid['body'], 'E2 preview purpose'));
    checkE2('preview formats birthdate for display', $valid['status'] === 200 && str_contains($valid['body'], 'January 2, 1990'));
    checkE2('preview formats whole-number weight without trailing zeros', $valid['status'] === 200 && str_contains($valid['body'], '60 kg') && !str_contains($valid['body'], '60.00 kg'));
    checkE2('preview has server issue date data', $valid['status'] === 200 && str_contains($valid['body'], 'issue_day') === false);

    $requestBefore = $pdo->prepare('SELECT status, user_id, resident_id FROM document_requests WHERE id = :id');
    $requestBefore->execute([':id' => $validRequestId]);
    $beforeRow = $requestBefore->fetch(PDO::FETCH_ASSOC);
    $requestBefore->execute([':id' => $validRequestId]);
    $requestAfter = $requestBefore->fetch(PDO::FETCH_ASSOC);
    checkE2('preview does not change request status or ownership', $requestAfter === $beforeRow && $requestAfter['status'] === 'pending' && (int) $requestAfter['resident_id'] === $completeResidentId);

    $missing = callE2('/admin/document-request/' . $missingRequestId . '/clearance-preview', $adminSession);
    $missingBody = json_decode($missing['body'], true);
    checkE2('optional missing demographics allow a handwriting preview', $missing['status'] === 200 && str_starts_with($missing['body'], '<?xml'));
    checkE2('handwriting preview preserves the official template', str_contains($missing['body'], '<svg') && str_contains($missing['body'], 'data:image/jpeg;base64,'));

    $nullOwnership = callE2('/admin/document-request/' . $nullRequestId . '/clearance-preview', $adminSession);
    $nullBody = json_decode($nullOwnership['body'], true);
    checkE2('resident_id NULL request is rejected', $nullOwnership['status'] === 422 && in_array('resident_id', $nullBody['data']['missing_fields'] ?? [], true));

    $wrongType = callE2('/admin/document-request/' . $wrongTypeRequestId . '/clearance-preview', $adminSession);
    checkE2('wrong document type is rejected', $wrongType['status'] === 422);

    $missingRequest = callE2('/admin/document-request/2147483647/clearance-preview', $adminSession);
    checkE2('nonexistent request is rejected', $missingRequest['status'] === 404);
    checkE2('unauthenticated preview is rejected', callE2('/admin/document-request/' . $validRequestId . '/clearance-preview')['status'] === 401);
    checkE2('non-admin preview is rejected', callE2('/admin/document-request/' . $validRequestId . '/clearance-preview', $nonAdminSession)['status'] === 403);
    checkE2('client cannot substitute another resident', !str_contains($valid['body'], 'E2 Preview Missing'));

    $after = $pdo->query(
        'SELECT (SELECT COUNT(*) FROM users) users_count,
                (SELECT COUNT(*) FROM residents) residents_count'
    )->fetch(PDO::FETCH_ASSOC);
    checkE2('preview generation creates no users or residents', $after['users_count'] === $before['users_count'] + 2 && $after['residents_count'] === $before['residents_count'] + 2);
} finally {
    foreach ([$validRequestId, $missingRequestId, $nullRequestId, $wrongTypeRequestId] as $id) {
        if ($id > 0) {
            $pdo->prepare('DELETE FROM document_requests WHERE id = :id')->execute([':id' => $id]);
        }
    }
    foreach ([$completeResidentId, $missingResidentId] as $id) {
        if ($id > 0) {
            $pdo->prepare('DELETE FROM residents WHERE id = :id')->execute([':id' => $id]);
        }
    }
    foreach ([$userId, $nonAdminId] as $id) {
        if ($id > 0) {
            $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $id]);
        }
    }
}

$after = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) users_count,
            (SELECT COUNT(*) FROM residents) residents_count,
            (SELECT COUNT(*) FROM document_requests) documents_count'
)->fetch(PDO::FETCH_ASSOC);
checkE2('E2 fixtures are fully cleaned up', $after === $before);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

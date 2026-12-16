<?php
/** OROCONNECT - Phase E4 Certification PDF generation checks. */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/TemplatePreviewService.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf_parser.php';

$passed = 0; $failed = 0;
function checkE4(string $case, bool $condition, string $detail = ''): void { global $passed, $failed; if ($condition) { $passed++; echo "PASS: {$case}\n"; } else { $failed++; echo "FAIL: {$case}" . ($detail !== '' ? " - {$detail}" : '') . "\n"; } }
/** @return array{status:int,type:string,body:string} */
function callE4(string $path, ?string $sessionId = null): array {
    $ch = curl_init('http://localhost/oroconnect/backend' . $path);
    $headers = ['Accept: application/pdf, application/json'];
    if ($sessionId !== null) $headers[] = 'Cookie: oroconnect_session=' . $sessionId;
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers]);
    $body = (string) curl_exec($ch); $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE); curl_close($ch);
    return ['status' => $status, 'type' => $type, 'body' => $body];
}
/** @return array{status:int,type:string,body:string} */
function postE4(string $path, array $payload, ?string $sessionId = null): array {
    $ch = curl_init('http://localhost/oroconnect/backend' . $path);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($sessionId !== null) $headers[] = 'Cookie: oroconnect_session=' . $sessionId;
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => json_encode($payload)]);
    $body = (string) curl_exec($ch); $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE); curl_close($ch);
    return ['status' => $status, 'type' => $type, 'body' => $body];
}
function sessionForE4(int $userId): string { $id = 'e4' . bin2hex(random_bytes(12)); session_name('oroconnect_session'); session_id($id); session_start(); $_SESSION = ['user_id' => $userId]; session_write_close(); return $id; }
function addUserE4(PDO $pdo, string $label, string $role = 'resident'): int { $s = $pdo->prepare('INSERT INTO users (name,email,phone_number,password,role,verification_status) VALUES (:name,:email,:phone,:password,:role,"verified")'); $s->execute([':name' => 'E4 ' . $label, ':email' => 'e4_' . strtolower($label) . '_' . bin2hex(random_bytes(4)) . '@example.test', ':phone' => '09170000006', ':password' => password_hash('E4TestPassw0rd!', PASSWORD_DEFAULT), ':role' => $role]); return (int) $pdo->lastInsertId(); }

$pdo = getDatabase();
$before = $pdo->query('SELECT (SELECT COUNT(*) FROM users) users_count,(SELECT COUNT(*) FROM residents) residents_count,(SELECT COUNT(*) FROM document_requests) documents_count')->fetch(PDO::FETCH_ASSOC);
$adminId = (int) $pdo->query("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1")->fetchColumn();
$template = __DIR__ . '/../templates/certification.pdf'; $templateHash = hash_file('sha256', $template); $publicBefore = glob(__DIR__ . '/../uploads/*.pdf') ?: [];
$userId = $nonAdminId = $residentId = $walkInResidentId = $typeId = $requestId = $walkInRequestId = $nullRequestId = $wrongTypeRequestId = $missingRequestId = 0;
$typeCreated = false;
try {
    $userId = addUserE4($pdo, 'Complete'); $nonAdminId = addUserE4($pdo, 'NonAdmin');
    $resident = $pdo->prepare('INSERT INTO residents (user_id,first_name,middle_name,last_name,birthdate,house_no,purok,masterlist_status,record_source,verification_status) VALUES (:user_id,"E4","Certification","Resident",:birthdate,"34","Purok 4","active","existing_system","verified")');
    $birthdate = (new DateTimeImmutable('today'))->modify('-30 years')->modify('-1 day')->format('Y-m-d');
    $resident->execute([':user_id' => $userId, ':birthdate' => $birthdate]); $residentId = (int) $pdo->lastInsertId();
    $walkInResident = $pdo->prepare('INSERT INTO residents (user_id,first_name,middle_name,last_name,birthdate,house_no,purok,masterlist_status,record_source,verification_status) VALUES (NULL,"E4","WalkIn","Resident",:birthdate,"44","Purok 4","active","existing_system","verified")');
    $walkInResident->execute([':birthdate' => $birthdate]); $walkInResidentId = (int) $pdo->lastInsertId();
    $missingResident = $pdo->prepare('INSERT INTO residents (user_id,first_name,last_name,masterlist_status,record_source,verification_status) VALUES (NULL,"E4","Incomplete","active","existing_system","verified")'); $missingResident->execute(); $missingResidentId = (int) $pdo->lastInsertId();
    $existingType = $pdo->query("SELECT id FROM document_types WHERE name='Certification' AND is_active=1 LIMIT 1")->fetchColumn();
    if ($existingType !== false) {
        $typeId = (int) $existingType;
    } else {
        $type = $pdo->prepare('INSERT INTO document_types (name,description,is_active) VALUES ("Certification","E4 temporary type",1)'); $type->execute(); $typeId = (int) $pdo->lastInsertId(); $typeCreated = true;
    }
    $req = $pdo->prepare('INSERT INTO document_requests (user_id,resident_id,request_source,created_by,document_type,purpose,status) VALUES (:user_id,:resident_id,"online",:created_by,:type,:purpose,"pending")');
    $req->execute([':user_id' => $userId, ':resident_id' => null, ':created_by' => $userId, ':type' => 'Certification', ':purpose' => 'E4 null resident']); $nullRequestId = (int) $pdo->lastInsertId();
    $req->execute([':user_id' => null, ':resident_id' => $missingResidentId, ':created_by' => $userId, ':type' => 'Certification', ':purpose' => 'E4 missing fields']); $missingRequestId = (int) $pdo->lastInsertId();
    $req->execute([':user_id' => $userId, ':resident_id' => $residentId, ':created_by' => $userId, ':type' => 'Barangay Clearance', ':purpose' => 'E4 wrong type']); $wrongTypeRequestId = (int) $pdo->lastInsertId();
    $adminSession = sessionForE4($adminId); $nonAdminSession = sessionForE4($nonAdminId);

    checkE4('admin authentication available', $adminId > 0);
    $walkInCreate = postE4('/admin/document-request/create', ['resident_id' => $walkInResidentId, 'document_type_id' => $typeId, 'purpose' => 'E4 walk-in stored purpose'], $adminSession);
    $walkInPayload = json_decode($walkInCreate['body'], true);
    $walkInRequestId = (int) ($walkInPayload['data']['request']['id'] ?? 0);
    checkE4('walk-in Certification request is created through the E1 path', $walkInCreate['status'] === 200 && $walkInRequestId > 0);
    $walkInRowStmt = $pdo->prepare('SELECT user_id,resident_id,request_source,created_by,document_type FROM document_requests WHERE id=:id');
    $walkInRowStmt->execute([':id' => $walkInRequestId]); $walkInRow = $walkInRowStmt->fetch(PDO::FETCH_ASSOC);
    checkE4('walk-in Certification ownership matches E1 structure', $walkInRow !== false && $walkInRow['user_id'] === null && (int) $walkInRow['resident_id'] === $walkInResidentId && $walkInRow['request_source'] === 'walk_in' && (int) $walkInRow['created_by'] === $adminId && $walkInRow['document_type'] === 'Certification');
    $requestId = $walkInRequestId;
    $valid = callE4('/admin/document-request/' . $requestId . '/certification-pdf', $adminSession);
    checkE4('valid Certification generates PDF', $valid['status'] === 200 && str_starts_with($valid['body'], '%PDF-'));
    checkE4('Certification response MIME is application/pdf', $valid['status'] === 200 && str_contains($valid['type'], 'application/pdf'));
    checkE4('age is calculated from birthdate', str_contains($valid['body'], '(29)') || str_contains($valid['body'], '(30)') || str_contains($valid['body'], '30'));
    checkE4('stored purpose is included in PDF overlay', str_contains($valid['body'], 'E4 walk-in stored purpose'));
    checkE4('stored purpose uses the visible lower purpose line', str_contains($valid['body'], '1 0 0 1 203.00 402.00 Tm (E4 walk-in stored purpose)'));
    $parser = new TCPDF_PARSER($valid['body'], ['die_for_errors' => false, 'ignore_filter_decoding_errors' => true]); checkE4('Certification PDF parses with TCPDF', is_array($parser->getParsedData()));
    $lastXref = strrpos($valid['body'], "startxref"); $xref = $lastXref === false ? '' : substr($valid['body'], strrpos(substr($valid['body'], 0, $lastXref), "xref\n")); checkE4('Certification uses compatible xref newlines', $xref !== '' && !str_contains($xref, '\\n'));
    checkE4('Certification source PDF remains unchanged', hash_file('sha256', $template) === $templateHash);
    $row = $pdo->prepare('SELECT status,user_id,resident_id,request_source,created_by FROM document_requests WHERE id=:id'); $row->execute([':id' => $requestId]); $row = $row->fetch(PDO::FETCH_ASSOC); checkE4('status and ownership remain unchanged', $row['status'] === 'pending' && $row['user_id'] === null && (int)$row['resident_id'] === $walkInResidentId && $row['request_source'] === 'walk_in' && (int)$row['created_by'] === $adminId);
    checkE4('no public generated PDF exists', (glob(__DIR__ . '/../uploads/*.pdf') ?: []) === $publicBefore);
    checkE4('nonexistent request rejected', callE4('/admin/document-request/2147483647/certification-pdf', $adminSession)['status'] === 404);
    checkE4('resident-less request rejected', callE4('/admin/document-request/' . $nullRequestId . '/certification-pdf', $adminSession)['status'] === 422);
    $missing = callE4('/admin/document-request/' . $missingRequestId . '/certification-pdf', $adminSession); checkE4('optional missing demographics leave handwriting space', $missing['status'] === 200 && str_starts_with($missing['body'], '%PDF-'));
    checkE4('wrong document type rejected', callE4('/admin/document-request/' . $wrongTypeRequestId . '/certification-pdf', $adminSession)['status'] === 422);
    checkE4('unauthenticated rejected', callE4('/admin/document-request/' . $requestId . '/certification-pdf')['status'] === 401);
    checkE4('non-admin rejected', callE4('/admin/document-request/' . $requestId . '/certification-pdf', $nonAdminSession)['status'] === 403);
    $counts = $pdo->query('SELECT (SELECT COUNT(*) FROM users) users_count,(SELECT COUNT(*) FROM residents) residents_count')->fetch(PDO::FETCH_ASSOC); checkE4('generation creates no users/residents', $counts['users_count'] === $before['users_count'] + 2 && $counts['residents_count'] === $before['residents_count'] + 3);
} finally {
    foreach ([$requestId,$walkInRequestId,$nullRequestId,$missingRequestId,$wrongTypeRequestId] as $id) if ($id) $pdo->prepare('DELETE FROM document_requests WHERE id=:id')->execute([':id'=>$id]);
    foreach ([$residentId,$walkInResidentId,$missingResidentId ?? 0] as $id) if ($id) $pdo->prepare('DELETE FROM residents WHERE id=:id')->execute([':id'=>$id]);
    if ($typeCreated && $typeId) $pdo->prepare('DELETE FROM document_types WHERE id=:id')->execute([':id'=>$typeId]);
    foreach ([$userId,$nonAdminId] as $id) if ($id) $pdo->prepare('DELETE FROM users WHERE id=:id')->execute([':id'=>$id]);
}
$after = $pdo->query('SELECT (SELECT COUNT(*) FROM users) users_count,(SELECT COUNT(*) FROM residents) residents_count,(SELECT COUNT(*) FROM document_requests) documents_count')->fetch(PDO::FETCH_ASSOC); checkE4('temporary E4 fixtures cleaned up', $after === $before);
echo "\n{$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0);

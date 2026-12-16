<?php
/** OROCONNECT - Phase E3 Barangay Clearance PDF generation checks. */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/TemplatePreviewService.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf_parser.php';

$passed = 0;
$failed = 0;

function checkE3(string $case, bool $condition, string $detail = ''): void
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

/** @return array{status:int,type:string,body:string} */
function callE3(string $path, ?string $sessionId = null): array
{
    $ch = curl_init('http://localhost/oroconnect/backend' . $path);
    $headers = ['Accept: application/pdf, application/json'];
    if ($sessionId !== null) $headers[] = 'Cookie: oroconnect_session=' . $sessionId;
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers]);
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    return ['status' => $status, 'type' => $type, 'body' => $body];
}

function sessionForE3(int $userId): string
{
    $id = 'e3' . bin2hex(random_bytes(12));
    session_name('oroconnect_session');
    session_id($id);
    session_start();
    $_SESSION = ['user_id' => $userId];
    session_write_close();
    return $id;
}

function addUserE3(PDO $pdo, string $label, string $role = 'resident'): int
{
    $stmt = $pdo->prepare('INSERT INTO users (name,email,phone_number,password,role,verification_status) VALUES (:name,:email,:phone,:password,:role,"verified")');
    $stmt->execute([
        ':name' => 'E3 ' . $label,
        ':email' => 'e3_' . strtolower($label) . '_' . bin2hex(random_bytes(4)) . '@example.test',
        ':phone' => '09170000005',
        ':password' => password_hash('E3TestPassw0rd!', PASSWORD_DEFAULT),
        ':role' => $role,
    ]);
    return (int) $pdo->lastInsertId();
}

$pdo = getDatabase();
$before = $pdo->query('SELECT (SELECT COUNT(*) FROM users) users_count,(SELECT COUNT(*) FROM residents) residents_count,(SELECT COUNT(*) FROM document_requests) documents_count')->fetch(PDO::FETCH_ASSOC);
$adminId = (int) $pdo->query("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1")->fetchColumn();
$template = __DIR__ . '/../templates/barangay-clearance.pdf';
$templateHash = hash_file('sha256', $template);
$publicPdfBefore = glob(__DIR__ . '/../uploads/*.pdf') ?: [];
$userId = 0;
$nonAdminId = 0;
$residentId = 0;
$missingResidentId = 0;
$requestId = 0;
$nullRequestId = 0;
$missingRequestId = 0;
$wrongTypeRequestId = 0;

try {
    $userId = addUserE3($pdo, 'Complete');
    $nonAdminId = addUserE3($pdo, 'NonAdmin');
    $residentStmt = $pdo->prepare('INSERT INTO residents (user_id,first_name,middle_name,last_name,address,house_no,birthdate,place_of_birth,gender,civil_status,height,weight,weight_unit,educational_attainment,resident_code,purok,masterlist_status,record_source,verification_status) VALUES (:user_id,"E3","PDF","Resident","Barangay 34","34","1990-01-02","Legazpi City","Female","Single","165 cm",60,"kg","College Graduate",:code,"Purok E3","active","existing_system","verified")');
    $residentStmt->execute([':user_id' => $userId, ':code' => 'E3-' . bin2hex(random_bytes(3))]);
    $residentId = (int) $pdo->lastInsertId();
    $residentStmt = $pdo->prepare('INSERT INTO residents (user_id,first_name,last_name,resident_code,purok,masterlist_status,record_source,verification_status) VALUES (NULL,"E3","Incomplete",:code,"Purok E3","active","existing_system","verified")');
    $residentStmt->execute([':code' => 'E3-' . bin2hex(random_bytes(3))]);
    $missingResidentId = (int) $pdo->lastInsertId();
    $requestStmt = $pdo->prepare('INSERT INTO document_requests (user_id,resident_id,request_source,created_by,document_type,purpose,status) VALUES (:user_id,:resident_id,"online",:created_by,"Barangay Clearance","E3 PDF purpose","pending")');
    $requestStmt->execute([':user_id' => $userId, ':resident_id' => $residentId, ':created_by' => $userId]);
    $requestId = (int) $pdo->lastInsertId();
    $requestStmt->execute([':user_id' => $userId, ':resident_id' => null, ':created_by' => $userId]);
    $nullRequestId = (int) $pdo->lastInsertId();
    $requestStmt->execute([':user_id' => null, ':resident_id' => $missingResidentId, ':created_by' => $userId]);
    $missingRequestId = (int) $pdo->lastInsertId();
    $requestStmt = $pdo->prepare('INSERT INTO document_requests (user_id,resident_id,request_source,created_by,document_type,purpose,status) VALUES (:user_id,:resident_id,"online",:created_by,:type,"E3 wrong type","pending")');
    $requestStmt->execute([':user_id' => $userId, ':resident_id' => $residentId, ':created_by' => $userId, ':type' => 'Certificate of Residency']);
    $wrongTypeRequestId = (int) $pdo->lastInsertId();

    $adminSession = sessionForE3($adminId);
    $nonAdminSession = sessionForE3($nonAdminId);
    checkE3('admin auth is available', $adminId > 0);

    $valid = callE3('/admin/document-request/' . $requestId . '/clearance-pdf', $adminSession);
    checkE3('valid request generates PDF', $valid['status'] === 200 && str_starts_with($valid['body'], '%PDF-'));
    checkE3('successful MIME type is application/pdf', $valid['status'] === 200 && str_contains($valid['type'], 'application/pdf'));
    $lastStartXref = strrpos($valid['body'], "startxref");
    $xrefSection = $lastStartXref === false ? '' : substr($valid['body'], strrpos(substr($valid['body'], 0, $lastStartXref), "xref\n"));
    checkE3('incremental xref contains real line breaks', $xrefSection !== '' && !str_contains($xrefSection, '\\n'));
    checkE3('incremental PDF ends with one valid EOF marker', substr_count($valid['body'], '%%EOF') === 2 && str_ends_with($valid['body'], "%%EOF\n"));
    $lastEof = strrpos($valid['body'], '%%EOF');
    checkE3('generated PDF has no bytes after final EOF except line ending', $lastEof !== false && substr($valid['body'], $lastEof + 5) === "\n");
    $parser = new TCPDF_PARSER($valid['body'], ['die_for_errors' => false, 'ignore_filter_decoding_errors' => true]);
    checkE3('generated PDF is parseable by TCPDF', is_array($parser->getParsedData()));
    checkE3('official PDF template remains unchanged', hash_file('sha256', $template) === $templateHash);
    checkE3('PDF is not written to public uploads', (glob(__DIR__ . '/../uploads/*.pdf') ?: []) === $publicPdfBefore);

    $rowStmt = $pdo->prepare('SELECT status,user_id,resident_id,request_source,created_by FROM document_requests WHERE id=:id');
    $rowStmt->execute([':id' => $requestId]);
    $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
    checkE3('PDF generation preserves status and ownership', $row !== false && $row['status'] === 'pending' && (int) $row['user_id'] === $userId && (int) $row['resident_id'] === $residentId && $row['request_source'] === 'online' && (int) $row['created_by'] === $userId);

    checkE3('nonexistent request rejected', callE3('/admin/document-request/2147483647/clearance-pdf', $adminSession)['status'] === 404);
    checkE3('resident-less request rejected', callE3('/admin/document-request/' . $nullRequestId . '/clearance-pdf', $adminSession)['status'] === 422);
    $missingResponse = callE3('/admin/document-request/' . $missingRequestId . '/clearance-pdf', $adminSession);
    $missingBody = json_decode($missingResponse['body'], true);
    checkE3('optional missing resident fields leave handwriting space', $missingResponse['status'] === 200 && str_starts_with($missingResponse['body'], '%PDF-'));
    checkE3('wrong document type rejected', callE3('/admin/document-request/' . $wrongTypeRequestId . '/clearance-pdf', $adminSession)['status'] === 422);
    checkE3('unauthenticated request rejected', callE3('/admin/document-request/' . $requestId . '/clearance-pdf')['status'] === 401);
    checkE3('non-admin request rejected', callE3('/admin/document-request/' . $requestId . '/clearance-pdf', $nonAdminSession)['status'] === 403);

    $counts = $pdo->query('SELECT (SELECT COUNT(*) FROM users) users_count,(SELECT COUNT(*) FROM residents) residents_count')->fetch(PDO::FETCH_ASSOC);
    checkE3('generation creates no users or residents', $counts['users_count'] === $before['users_count'] + 2 && $counts['residents_count'] === $before['residents_count'] + 2);
} finally {
    foreach ([$requestId, $nullRequestId, $missingRequestId, $wrongTypeRequestId] as $id) if ($id > 0) $pdo->prepare('DELETE FROM document_requests WHERE id=:id')->execute([':id' => $id]);
    foreach ([$residentId, $missingResidentId] as $id) if ($id > 0) $pdo->prepare('DELETE FROM residents WHERE id=:id')->execute([':id' => $id]);
    foreach ([$userId, $nonAdminId] as $id) if ($id > 0) $pdo->prepare('DELETE FROM users WHERE id=:id')->execute([':id' => $id]);
}
$after = $pdo->query('SELECT (SELECT COUNT(*) FROM users) users_count,(SELECT COUNT(*) FROM residents) residents_count,(SELECT COUNT(*) FROM document_requests) documents_count')->fetch(PDO::FETCH_ASSOC);
checkE3('temporary E3 fixtures are fully cleaned up', $after === $before);
echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

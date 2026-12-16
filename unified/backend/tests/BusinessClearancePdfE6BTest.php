<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf_parser.php';

$passed = 0;
$failed = 0;

function okE6B(string $name, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: {$name}\n";
        return;
    }
    $failed++;
    echo "FAIL: {$name}\n";
}

function sessionE6B(int $userId): string
{
    $sessionId = 'e6b' . bin2hex(random_bytes(8));
    session_name('oroconnect_session');
    session_id($sessionId);
    session_start();
    $_SESSION = ['user_id' => $userId];
    session_write_close();

    return $sessionId;
}

function getE6B(string $path, string $sessionId): array
{
    $curl = curl_init('http://localhost/oroconnect/backend' . $path);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/pdf, application/json',
            'Cookie: oroconnect_session=' . $sessionId,
        ],
    ]);
    $body = (string) curl_exec($curl);
    $response = [
        'status' => (int) curl_getinfo($curl, CURLINFO_HTTP_CODE),
        'type' => (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE),
        'body' => $body,
    ];
    curl_close($curl);

    return $response;
}

$pdo = getDatabase();
$before = (int) $pdo->query('SELECT COUNT(*) FROM document_requests')->fetchColumn();
$adminId = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
$templatePath = __DIR__ . '/../templates/barangay-business-clearance.pdf';
$templateHash = hash_file('sha256', $templatePath);
$sessionId = sessionE6B($adminId);
$residentId = 0;
$approvedRequestId = 0;
$missingDetailRequestId = 0;

try {
    okE6B('admin available', $adminId > 0);

    $residentStmt = $pdo->prepare(
        'INSERT INTO residents
            (first_name, middle_name, last_name, address, house_no, birthdate,
             place_of_birth, gender, civil_status, nationality, occupation,
             masterlist_status, record_source, purok, verification_status)
         VALUES
            (:first_name, :middle_name, :last_name, :address, :house_no, :birthdate,
             :place_of_birth, :gender, :civil_status, :nationality, :occupation,
             :masterlist_status, :record_source, :purok, :verification_status)'
    );
    $residentStmt->execute([
        ':first_name' => 'Synthetic',
        ':middle_name' => 'E6B',
        ':last_name' => 'Fixture',
        ':address' => 'Synthetic Address',
        ':house_no' => 'QA-97',
        ':birthdate' => '1990-01-01',
        ':place_of_birth' => 'Synthetic Location',
        ':gender' => 'Unspecified',
        ':civil_status' => 'Unspecified',
        ':nationality' => 'Unspecified',
        ':occupation' => 'Test Fixture',
        ':masterlist_status' => 'active',
        ':record_source' => 'admin_entry',
        ':purok' => 'Purok 97',
        ':verification_status' => 'verified',
    ]);
    $residentId = (int) $pdo->lastInsertId();

    $requestStmt = $pdo->prepare(
        'INSERT INTO document_requests
            (resident_id, request_source, created_by, approved_by, document_type, purpose, status, processed_at)
         VALUES (:resident_id, :request_source, :created_by, :approved_by, :document_type, :purpose, :status, CURRENT_TIMESTAMP)'
    );
    $requestStmt->execute([
        ':resident_id' => $residentId,
        ':request_source' => 'walk_in',
        ':created_by' => $adminId,
        ':approved_by' => $adminId,
        ':document_type' => 'Barangay Business Clearance',
        ':purpose' => 'Synthetic PDF test',
        ':status' => 'approved',
    ]);
    $approvedRequestId = (int) $pdo->lastInsertId();

    $detailStmt = $pdo->prepare(
        'INSERT INTO business_clearance_details
            (document_request_id, application_type, business_name, business_location, owner_manager, postal_address)
         VALUES (:request_id, :application_type, :business_name, :location, :owner, :postal)'
    );
    $detailStmt->execute([
        ':request_id' => $approvedRequestId,
        ':application_type' => 'new',
        ':business_name' => 'Synthetic Fixture Store',
        ':location' => 'Purok 97 Test Location',
        ':owner' => 'Synthetic Fixture Owner',
        ':postal' => 'Synthetic Postal 97',
    ]);

    $pdf = getE6B("/admin/document-request/{$approvedRequestId}/business-clearance-pdf", $sessionId);
    foreach ([
        ['valid PDF', $pdf['status'] === 200 && str_starts_with($pdf['body'], '%PDF-')],
        ['application/pdf', str_contains($pdf['type'], 'application/pdf')],
        ['business name', str_contains($pdf['body'], 'Synthetic Fixture Store')],
        ['location', str_contains($pdf['body'], 'Purok 97 Test Location')],
        ['owner', str_contains($pdf['body'], 'Synthetic Fixture Owner')],
        ['postal address', str_contains($pdf['body'], 'Synthetic Postal 97')],
        ['source template unchanged', hash_file('sha256', $templatePath) === $templateHash],
        ['no public PDF file', (glob(__DIR__ . '/../uploads/*.pdf') ?: []) === []],
    ] as [$name, $condition]) {
        okE6B($name, $condition);
    }

    $parser = new TCPDF_PARSER($pdf['body'], ['die_for_errors' => false, 'ignore_filter_decoding_errors' => true]);
    okE6B('PDF parses', is_array($parser->getParsedData()));
    $startXref = strrpos($pdf['body'], 'startxref');
    $xrefTail = $startXref === false ? '' : substr($pdf['body'], strrpos(substr($pdf['body'], 0, $startXref), "xref\n"));
    okE6B('xref valid', !str_contains($xrefTail, '\\n'));

    $requestStmt->execute([
        ':resident_id' => $residentId,
        ':request_source' => 'walk_in',
        ':created_by' => $adminId,
        ':approved_by' => null,
        ':document_type' => 'Barangay Business Clearance',
        ':purpose' => 'Synthetic missing-detail test',
        ':status' => 'pending',
    ]);
    $missingDetailRequestId = (int) $pdo->lastInsertId();
    $missing = getE6B("/admin/document-request/{$missingDetailRequestId}/business-clearance-pdf", $sessionId);
    okE6B('missing detail rejected', $missing['status'] === 422);
} finally {
    if ($missingDetailRequestId > 0) {
        $pdo->prepare('DELETE FROM document_requests WHERE id = :id')->execute([':id' => $missingDetailRequestId]);
    }
    if ($approvedRequestId > 0) {
        $pdo->prepare('DELETE FROM document_requests WHERE id = :id')->execute([':id' => $approvedRequestId]);
    }
    if ($residentId > 0) {
        $pdo->prepare('DELETE FROM residents WHERE id = :id')->execute([':id' => $residentId]);
    }
}

okE6B('request count restored', (int) $pdo->query('SELECT COUNT(*) FROM document_requests')->fetchColumn() === $before);
echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);

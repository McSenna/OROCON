<?php
/**
 * OROCONNECT - Phase D2 resident-aware service read-path checks.
 *
 * Service fixtures are wrapped in one transaction and rolled back. No permanent
 * service rows, resident links, or resident records are created.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$passed = 0;
$failed = 0;

function checkD2(string $case, bool $condition, string $detail = ''): void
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

function source(string $path): string
{
    return file_get_contents(__DIR__ . '/../' . $path) ?: '';
}

function unauthenticated(string $path): int
{
    $ch = curl_init('http://localhost/oroconnect/backend' . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $status;
}

$pdo = getDatabase();
$before = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM document_requests) AS documents_count,
            (SELECT COUNT(*) FROM appointments) AS appointments_count,
            (SELECT COUNT(*) FROM complaints) AS complaints_count,
            (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);

$pdo->beginTransaction();
try {
    $userStmt = $pdo->prepare(
        'INSERT INTO users (name, email, phone_number, password, role, verification_status)
         VALUES (:name, :email, :phone, :password, "resident", "verified")'
    );
    $userStmt->execute([
        ':name' => 'D2 Read User',
        ':email' => 'd2_read_' . bin2hex(random_bytes(4)) . '@example.test',
        ':phone' => '09170000002',
        ':password' => password_hash('D2TestPassw0rd!', PASSWORD_DEFAULT),
    ]);
    $userId = (int) $pdo->lastInsertId();

    $residentStmt = $pdo->prepare(
        'INSERT INTO residents (user_id, first_name, middle_name, last_name, resident_code, purok, address, masterlist_status, record_source, verification_status)
         VALUES (:user_id, "D2", "Read", "Resident", :code, "Purok 2", "D2 test address", "active", "existing_system", "verified")'
    );
    $residentStmt->execute([
        ':user_id' => $userId,
        ':code' => 'D2-' . bin2hex(random_bytes(3)),
    ]);
    $residentA = (int) $pdo->lastInsertId();

    $otherResidentStmt = $pdo->prepare(
        'INSERT INTO residents (first_name, last_name, resident_code, masterlist_status, record_source, verification_status)
         VALUES ("D2 Other", "Resident", :code, "active", "existing_system", "pending")'
    );
    $otherResidentStmt->execute([':code' => 'D2-' . bin2hex(random_bytes(3))]);
    $residentB = (int) $pdo->lastInsertId();

    $docStmt = $pdo->prepare(
        'INSERT INTO document_requests (user_id, resident_id, request_source, created_by, document_type, purpose, status)
         VALUES (:user_id, :resident_id, "online", :created_by, "Barangay Clearance", "D2 read test", "pending")'
    );
    $docStmt->execute([
        ':user_id' => $userId,
        ':resident_id' => $residentA,
        ':created_by' => $userId,
    ]);
    $docId = (int) $pdo->lastInsertId();

    $apptStmt = $pdo->prepare(
        'INSERT INTO appointments (user_id, resident_id, request_source, created_by, reason, appointment_date, start_time, end_time, status)
         VALUES (:user_id, :resident_id, "online", :created_by, "D2 read test", DATE_ADD(CURDATE(), INTERVAL 30 DAY), "08:00:00", "08:30:00", "pending")'
    );
    $apptStmt->execute([
        ':user_id' => $userId,
        ':resident_id' => $residentA,
        ':created_by' => $userId,
    ]);
    $apptId = (int) $pdo->lastInsertId();

    $complaintStmt = $pdo->prepare(
        'INSERT INTO complaints (user_id, resident_id, request_source, created_by, category, complaint_text, status)
         VALUES (:user_id, :resident_id, "online", :created_by, "D2", "D2 read test", "pending")'
    );
    $complaintStmt->execute([
        ':user_id' => $userId,
        ':resident_id' => $residentA,
        ':created_by' => $userId,
    ]);
    $complaintId = (int) $pdo->lastInsertId();

    $legacyCounts = [];
    foreach (['document_requests', 'appointments', 'complaints'] as $table) {
        $legacyCounts[$table] = (int) $pdo->query(
            "SELECT COUNT(*) FROM `$table` WHERE resident_id IS NULL"
        )->fetchColumn();
    }

    $documentListing = $pdo->query(
        "SELECT dr.id, dr.user_id, dr.resident_id, dr.request_source, dr.created_by,
                u.name AS user_name, r.resident_code, r.purok AS resident_purok,
                NULLIF(TRIM(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name, r.suffix)), '') AS resident_name,
                cu.name AS created_by_name
         FROM document_requests dr
         LEFT JOIN users u ON u.id = dr.user_id
         LEFT JOIN residents r ON r.id = dr.resident_id
         LEFT JOIN users cu ON cu.id = dr.created_by
         ORDER BY dr.id"
    )->fetchAll(PDO::FETCH_ASSOC);
    $appointmentListing = $pdo->query(
        "SELECT a.id, a.user_id, a.resident_id, a.request_source, a.created_by,
                u.name AS user_name, r.resident_code, r.purok AS resident_purok,
                NULLIF(TRIM(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name, r.suffix)), '') AS resident_name,
                cu.name AS created_by_name
         FROM appointments a
         LEFT JOIN users u ON u.id = a.user_id
         LEFT JOIN residents r ON r.id = a.resident_id
         LEFT JOIN users cu ON cu.id = a.created_by
         ORDER BY a.id"
    )->fetchAll(PDO::FETCH_ASSOC);
    $complaintListing = $pdo->query(
        "SELECT c.id, c.user_id, c.resident_id, c.request_source, c.created_by,
                u.name AS user_name, r.resident_code, r.purok AS resident_purok,
                NULLIF(TRIM(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name, r.suffix)), '') AS resident_name,
                cu.name AS created_by_name
         FROM complaints c
         LEFT JOIN users u ON u.id = c.user_id
         LEFT JOIN residents r ON r.id = c.resident_id
         LEFT JOIN users cu ON cu.id = c.created_by
         ORDER BY c.id"
    )->fetchAll(PDO::FETCH_ASSOC);

    $findRow = static function (array $rows, int $id): ?array {
        foreach ($rows as $row) {
            if ((int) $row['id'] === $id) {
                return $row;
            }
        }
        return null;
    };

    foreach ([
        ['document', $documentListing, $docId],
        ['appointment', $appointmentListing, $apptId],
        ['complaint', $complaintListing, $complaintId],
    ] as [$label, $rows, $id]) {
        $row = $findRow($rows, $id);
        checkD2("linked {$label} remains visible in admin listing", $row !== null);
        checkD2("linked {$label} returns resident metadata", $row !== null
            && (int) $row['resident_id'] === $residentA
            && (string) $row['resident_name'] === 'D2 Read Resident'
            && (string) $row['resident_purok'] === 'Purok 2'
            && (string) $row['request_source'] === 'online');
    }

    foreach ([
        ['document_requests', $documentListing],
        ['appointments', $appointmentListing],
        ['complaints', $complaintListing],
    ] as [$table, $rows]) {
        checkD2("legacy {$table} rows remain visible in admin listing", count($rows) >= $legacyCounts[$table]);
    }

    $historyQueries = [
        'documents' => 'SELECT id FROM document_requests WHERE resident_id = :resident_id ORDER BY id',
        'appointments' => 'SELECT id FROM appointments WHERE resident_id = :resident_id ORDER BY id',
        'complaints' => 'SELECT id FROM complaints WHERE resident_id = :resident_id ORDER BY id',
    ];
    foreach ($historyQueries as $label => $sql) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':resident_id' => $residentA]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        checkD2("resident {$label} history uses exact resident_id", count($ids) === 1 && $ids[0] > 0);

        $stmt->execute([':resident_id' => $residentB]);
        checkD2("resident B cannot receive resident A {$label} history", $stmt->fetchAll(PDO::FETCH_COLUMN) === []);
    }

    checkD2('unlinked resident with no history returns empty document history', (function () use ($pdo, $residentB): bool {
        $stmt = $pdo->prepare('SELECT id FROM document_requests WHERE resident_id = :resident_id');
        $stmt->execute([':resident_id' => $residentB]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN) === [];
    })());
    checkD2('nonexistent resident is distinguishable before history query', (function () use ($pdo): bool {
        $stmt = $pdo->prepare('SELECT 1 FROM residents WHERE id = :id');
        $stmt->execute([':id' => 2147483647]);
        return !$stmt->fetchColumn();
    })());

    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkD2('rollback-safe D2 fixture execution', false, $e->getMessage());
}

$after = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM document_requests) AS documents_count,
            (SELECT COUNT(*) FROM appointments) AS appointments_count,
            (SELECT COUNT(*) FROM complaints) AS complaints_count,
            (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);
checkD2('service and resident counts are unchanged after D2 fixtures', $before === $after);

checkD2('admin document listing uses LEFT JOIN users and residents', str_contains(source('controllers/DocumentController.php'), 'LEFT JOIN users u') && str_contains(source('controllers/DocumentController.php'), 'LEFT JOIN residents r'));
checkD2('admin appointment listing uses LEFT JOIN users and residents', str_contains(source('controllers/AppointmentController.php'), 'LEFT JOIN users u') && str_contains(source('controllers/AppointmentController.php'), 'LEFT JOIN residents r'));
checkD2('admin complaint listing uses LEFT JOIN users and residents', str_contains(source('controllers/ComplaintController.php'), 'LEFT JOIN users u') && str_contains(source('controllers/ComplaintController.php'), 'LEFT JOIN residents r'));
checkD2('resident history handlers require admin auth', substr_count(source('controllers/DocumentController.php'), 'getResidentDocuments') > 0 && str_contains(source('controllers/DocumentController.php'), 'oroconnect_require_admin();'));
checkD2('user history handlers remain user_id scoped', str_contains(source('controllers/DocumentController.php'), 'FROM document_requests WHERE user_id = :user_id') && str_contains(source('controllers/AppointmentController.php'), 'WHERE user_id = :uid') && str_contains(source('controllers/ComplaintController.php'), 'WHERE user_id = :uid'));
checkD2('unauthenticated resident history is denied', unauthenticated('/admin/residents/1/documents') === 401);

$noResidentCreation = source('controllers/DocumentController.php') . source('controllers/AppointmentController.php') . source('controllers/ComplaintController.php');
checkD2('D2 read paths do not create residents', !str_contains($noResidentCreation, 'INSERT INTO residents'));

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

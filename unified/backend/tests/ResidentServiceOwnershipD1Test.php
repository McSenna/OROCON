<?php
/**
 * OROCONNECT - Phase D1 resident-service-ownership dual-write integration test.
 *
 * Exercises document/appointment/complaint create paths over real HTTP (session-based
 * auth) against the running XAMPP server. Creates two temporary throwaway accounts
 * (one resident-linked, one legacy/no-resident) and temporary service rows, all of
 * which are deleted at the end regardless of pass/fail. No production data is touched
 * and no resident record is created for the "legacy" account.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

const BASE_URL = 'http://localhost/oroconnect/backend';

$passed = 0;
$failed = 0;

function check(string $case, bool $condition, string $detail = ''): void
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

/**
 * @param array<string, mixed>|null $json
 * @return array{status:int, body:array<string, mixed>}
 */
function httpCall(string $method, string $path, ?array $json, string $cookieJar): array
{
    $ch = curl_init(BASE_URL . $path);
    $headers = ['Content-Type: application/json'];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    if ($json !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $body = json_decode((string) $raw, true);

    return ['status' => $status, 'body' => is_array($body) ? $body : ['raw' => $raw]];
}

function addTempUser(PDO $pdo, string $label): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, phone_number, password, role, verification_status)
         VALUES (:name, :email, :phone, :password, "resident", "verified")'
    );
    $stmt->execute([
        ':name' => 'D1 Test ' . $label,
        ':email' => 'd1_test_' . strtolower($label) . '_' . bin2hex(random_bytes(4)) . '@example.test',
        ':phone' => '09170000001',
        ':password' => password_hash('D1TestPassw0rd!', PASSWORD_DEFAULT),
    ]);

    return (int) $pdo->lastInsertId();
}

function addTempResident(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO residents (user_id, first_name, last_name, masterlist_status, record_source, verification_status)
         VALUES (:user_id, "D1Test", "Resident", "active", "existing_system", "verified")'
    );
    $stmt->execute([':user_id' => $userId]);

    return (int) $pdo->lastInsertId();
}

$pdo = getDatabase();

// --- Fixtures --------------------------------------------------------------
$userWithResidentId = addTempUser($pdo, 'Linked');
$residentId = addTempResident($pdo, $userWithResidentId);

$userNoResidentId = addTempUser($pdo, 'Legacy');

$emailStmt = $pdo->prepare('SELECT email FROM users WHERE id = :id');
$emailStmt->execute([':id' => $userWithResidentId]);
$emailLinked = (string) $emailStmt->fetchColumn();
$emailStmt->execute([':id' => $userNoResidentId]);
$emailLegacy = (string) $emailStmt->fetchColumn();

$cookieLinked = tempnam(sys_get_temp_dir(), 'd1cookie');
$cookieLegacy = tempnam(sys_get_temp_dir(), 'd1cookie');

$createdDocumentIds = [];
$createdAppointmentIds = [];
$createdComplaintIds = [];

try {
    // --- Login -----------------------------------------------------------
    $loginLinked = httpCall('POST', '/login', ['email' => $emailLinked, 'password' => 'D1TestPassw0rd!'], $cookieLinked);
    check('login succeeds for resident-linked test user', $loginLinked['status'] === 200 && ($loginLinked['body']['success'] ?? false) === true, json_encode($loginLinked));

    $loginLegacy = httpCall('POST', '/login', ['email' => $emailLegacy, 'password' => 'D1TestPassw0rd!'], $cookieLegacy);
    check('login succeeds for legacy (no-resident) test user', $loginLegacy['status'] === 200 && ($loginLegacy['body']['success'] ?? false) === true, json_encode($loginLegacy));

    // --- Document request: resident-linked account, with spoof attempts --
    $docResp = httpCall('POST', '/document/create', [
        'user_id' => $userWithResidentId,
        'document_type' => 'Barangay Clearance',
        'purpose' => 'D1 test purpose linked',
        'resident_id' => 999999,
        'request_source' => 'walk_in',
        'created_by' => $userNoResidentId,
    ], $cookieLinked);
    $docId = (int) ($docResp['body']['data']['request']['id'] ?? 0);
    if ($docId > 0) {
        $createdDocumentIds[] = $docId;
    }
    $docRow = $pdo->prepare('SELECT * FROM document_requests WHERE id = :id');
    $docRow->execute([':id' => $docId]);
    $docRow = $docRow->fetch(PDO::FETCH_ASSOC) ?: [];

    check('document create succeeded', $docResp['status'] === 200 && $docId > 0, json_encode($docResp));
    check('document writes correct user_id', (int) ($docRow['user_id'] ?? 0) === $userWithResidentId);
    check('document writes correct resolved resident_id (ignores client spoof)', (int) ($docRow['resident_id'] ?? 0) === $residentId);
    check('document writes request_source=online (ignores client spoof)', ($docRow['request_source'] ?? '') === 'online');
    check('document writes created_by=authenticated user (ignores client spoof)', (int) ($docRow['created_by'] ?? 0) === $userWithResidentId);

    // --- Document request: legacy account (no resident) ------------------
    $docResp2 = httpCall('POST', '/document/create', [
        'user_id' => $userNoResidentId,
        'document_type' => 'Certificate of Residency',
        'purpose' => 'D1 test purpose legacy',
    ], $cookieLegacy);
    $docId2 = (int) ($docResp2['body']['data']['request']['id'] ?? 0);
    if ($docId2 > 0) {
        $createdDocumentIds[] = $docId2;
    }
    $docRow2 = $pdo->prepare('SELECT * FROM document_requests WHERE id = :id');
    $docRow2->execute([':id' => $docId2]);
    $docRow2 = $docRow2->fetch(PDO::FETCH_ASSOC) ?: [];

    check('legacy (no-resident) document create still works', $docResp2['status'] === 200 && $docId2 > 0, json_encode($docResp2));
    check('legacy document resident_id is NULL', $docRow2['resident_id'] === null);

    // --- Document history endpoint unchanged -----------------------------
    $docHistory = httpCall('GET', '/document/user/' . $userWithResidentId, null, $cookieLinked);
    $historyIds = array_map(static fn ($r) => (int) $r['id'], $docHistory['body']['data']['requests'] ?? []);
    check('document/user history still returns the created request', in_array($docId, $historyIds, true));

    // --- Appointment: resident-linked account, with spoof attempts -------
    $tomorrow = (new DateTimeImmutable('tomorrow'));
    while ((int) $tomorrow->format('N') === 7) {
        $tomorrow = $tomorrow->modify('+1 day');
    }
    $apptResp = httpCall('POST', '/appointment/create', [
        'user_id' => $userWithResidentId,
        'reason' => 'D1 test appointment linked',
        'date' => $tomorrow->format('Y-m-d'),
        'resident_id' => 999999,
        'request_source' => 'walk_in',
        'created_by' => $userNoResidentId,
    ], $cookieLinked);
    $apptId = (int) ($apptResp['body']['data']['appointment']['id'] ?? 0);
    if ($apptId > 0) {
        $createdAppointmentIds[] = $apptId;
    }
    $apptRow = $pdo->prepare('SELECT * FROM appointments WHERE id = :id');
    $apptRow->execute([':id' => $apptId]);
    $apptRow = $apptRow->fetch(PDO::FETCH_ASSOC) ?: [];

    check('appointment create succeeded', $apptResp['status'] === 200 && $apptId > 0, json_encode($apptResp));
    check('appointment writes correct user_id', (int) ($apptRow['user_id'] ?? 0) === $userWithResidentId);
    check('appointment writes correct resolved resident_id (ignores client spoof)', (int) ($apptRow['resident_id'] ?? 0) === $residentId);
    check('appointment writes request_source=online (ignores client spoof)', ($apptRow['request_source'] ?? '') === 'online');
    check('appointment writes created_by=authenticated user (ignores client spoof)', (int) ($apptRow['created_by'] ?? 0) === $userWithResidentId);

    // --- Appointment: legacy account (no resident) ------------------------
    $tomorrow2 = $tomorrow->modify('+1 day');
    while ((int) $tomorrow2->format('N') === 7) {
        $tomorrow2 = $tomorrow2->modify('+1 day');
    }
    $apptResp2 = httpCall('POST', '/appointment/create', [
        'user_id' => $userNoResidentId,
        'reason' => 'D1 test appointment legacy',
        'date' => $tomorrow2->format('Y-m-d'),
    ], $cookieLegacy);
    $apptId2 = (int) ($apptResp2['body']['data']['appointment']['id'] ?? 0);
    if ($apptId2 > 0) {
        $createdAppointmentIds[] = $apptId2;
    }
    $apptRow2 = $pdo->prepare('SELECT * FROM appointments WHERE id = :id');
    $apptRow2->execute([':id' => $apptId2]);
    $apptRow2 = $apptRow2->fetch(PDO::FETCH_ASSOC) ?: [];

    check('legacy (no-resident) appointment create still works', $apptResp2['status'] === 200 && $apptId2 > 0, json_encode($apptResp2));
    check('legacy appointment resident_id is NULL', $apptRow2['resident_id'] === null);

    // --- Appointment history endpoint unchanged ---------------------------
    $apptHistory = httpCall('GET', '/appointment/user/' . $userWithResidentId, null, $cookieLinked);
    $apptHistoryIds = array_map(static fn ($r) => (int) $r['id'], $apptHistory['body']['data']['appointments'] ?? []);
    check('appointment/user history still returns the created appointment', in_array($apptId, $apptHistoryIds, true));

    // --- Complaint: resident-linked account, with spoof attempts ---------
    $compResp = httpCall('POST', '/complaint/create', [
        'user_id' => $userWithResidentId,
        'category' => 'D1 Test',
        'complaint_text' => 'D1 test complaint linked',
        'resident_id' => 999999,
        'request_source' => 'walk_in',
        'created_by' => $userNoResidentId,
    ], $cookieLinked);
    $compId = (int) ($compResp['body']['data']['complaint']['id'] ?? 0);
    if ($compId > 0) {
        $createdComplaintIds[] = $compId;
    }
    $compRow = $pdo->prepare('SELECT * FROM complaints WHERE id = :id');
    $compRow->execute([':id' => $compId]);
    $compRow = $compRow->fetch(PDO::FETCH_ASSOC) ?: [];

    check('complaint create succeeded', $compResp['status'] === 200 && $compId > 0, json_encode($compResp));
    check('complaint writes correct user_id', (int) ($compRow['user_id'] ?? 0) === $userWithResidentId);
    check('complaint writes correct resolved resident_id (ignores client spoof)', (int) ($compRow['resident_id'] ?? 0) === $residentId);
    check('complaint writes request_source=online (ignores client spoof)', ($compRow['request_source'] ?? '') === 'online');
    check('complaint writes created_by=authenticated user (ignores client spoof)', (int) ($compRow['created_by'] ?? 0) === $userWithResidentId);

    // --- Complaint: legacy account (no resident) --------------------------
    $compResp2 = httpCall('POST', '/complaint/create', [
        'user_id' => $userNoResidentId,
        'category' => 'D1 Test',
        'complaint_text' => 'D1 test complaint legacy',
    ], $cookieLegacy);
    $compId2 = (int) ($compResp2['body']['data']['complaint']['id'] ?? 0);
    if ($compId2 > 0) {
        $createdComplaintIds[] = $compId2;
    }
    $compRow2 = $pdo->prepare('SELECT * FROM complaints WHERE id = :id');
    $compRow2->execute([':id' => $compId2]);
    $compRow2 = $compRow2->fetch(PDO::FETCH_ASSOC) ?: [];

    check('legacy (no-resident) complaint create still works', $compResp2['status'] === 200 && $compId2 > 0, json_encode($compResp2));
    check('legacy complaint resident_id is NULL', $compRow2['resident_id'] === null);

    // --- Complaint history endpoint unchanged -----------------------------
    $compHistory = httpCall('GET', '/complaint/user/' . $userWithResidentId, null, $cookieLinked);
    $compHistoryIds = array_map(static fn ($r) => (int) $r['id'], $compHistory['body']['data']['complaints'] ?? []);
    check('complaint/user history still returns the created complaint', in_array($compId, $compHistoryIds, true));

    // --- Backfill invariant: create paths never create resident rows -----
    $legacyResidentCount = $pdo->prepare('SELECT COUNT(*) c FROM residents WHERE user_id = :uid');
    $legacyResidentCount->execute([':uid' => $userNoResidentId]);
    check('legacy test user still has zero resident rows (none auto-created)', (int) $legacyResidentCount->fetch(PDO::FETCH_ASSOC)['c'] === 0);
} finally {
    // --- Cleanup: remove every temporary row created by this test --------
    foreach ($createdDocumentIds as $id) {
        $pdo->prepare('DELETE FROM document_requests WHERE id = :id')->execute([':id' => $id]);
    }
    foreach ($createdAppointmentIds as $id) {
        $pdo->prepare('DELETE FROM appointments WHERE id = :id')->execute([':id' => $id]);
    }
    foreach ($createdComplaintIds as $id) {
        $pdo->prepare('DELETE FROM complaints WHERE id = :id')->execute([':id' => $id]);
    }
    $pdo->prepare('DELETE FROM residents WHERE id = :id')->execute([':id' => $residentId]);
    $pdo->prepare('DELETE FROM users WHERE id IN (:a, :b)')->execute([':a' => $userWithResidentId, ':b' => $userNoResidentId]);
    if (is_string($cookieLinked) && file_exists($cookieLinked)) {
        unlink($cookieLinked);
    }
    if (is_string($cookieLegacy) && file_exists($cookieLegacy)) {
        unlink($cookieLegacy);
    }
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

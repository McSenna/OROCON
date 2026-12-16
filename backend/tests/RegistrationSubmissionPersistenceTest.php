<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
oc05FunctionalDatabase();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/RegistrationSubmissionService.php';

$passed = 0;
$failed = 0;

function checkR2B(string $case, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: {$case}\n";
        return;
    }
    $failed++;
    echo 'FAIL: ' . $case . ($detail !== '' ? ' - ' . $detail : '') . "\n";
}

function addR2BUser(PDO $pdo, string $label): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, password, role, phone_number)
         VALUES (:name, :email, :password, :role, :phone)'
    );
    $stmt->execute([
        ':name' => $label,
        ':email' => 'r2b_' . bin2hex(random_bytes(8)) . '@example.test',
        ':password' => password_hash('temporary-r2b-password', PASSWORD_DEFAULT),
        ':role' => 'resident',
        ':phone' => '09170000000',
    ]);

    return (int) $pdo->lastInsertId();
}

function addR2BVerificationLog(PDO $pdo, int $userId, string $matchStatus, ?int $residentId = null): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO face_verification_logs
            (user_id, selfie_path, government_id_type, government_id_path, ocr_data_json,
             verification_status, masterlist_match_status, matched_resident_id)
         VALUES
            (:user_id, :selfie, :id_type, :id_path, :ocr, :status, :match_status, :resident_id)'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':selfie' => 'uploads/face_verify/test-selfie.jpg',
        ':id_type' => 'national_id',
        ':id_path' => 'uploads/id_verify/test-id.jpg',
        ':ocr' => json_encode(['full_name' => 'OCR suggestion'], JSON_UNESCAPED_SLASHES),
        ':status' => 'pending',
        ':match_status' => $matchStatus,
        ':resident_id' => $residentId,
    ]);

    return (int) $pdo->lastInsertId();
}

function r2bSubmission(string $label, string $email): array
{
    return [
        'submitted_name' => $label,
        'first_name' => 'Alex',
        'middle_name' => 'Maria',
        'last_name' => 'Applicant',
        'suffix' => 'Jr.',
        'email' => $email,
        'phone_number' => '09171234567',
        'birthdate' => '1995-04-12',
        'place_of_birth' => 'Legazpi City',
        'gender' => 'Female',
        'house_no' => '18-B',
        'address' => 'Oro Site, Legazpi City',
        'purok' => 'Purok 2',
        'id_number' => 'ID-123456',
    ];
}

function r2bFieldsMatch(?array $stored, array $submitted): bool
{
    if ($stored === null) {
        return false;
    }
    $fieldMap = [
        'submitted_name' => 'submitted_name',
        'first_name' => 'first_name',
        'middle_name' => 'middle_name',
        'last_name' => 'last_name',
        'suffix' => 'suffix',
        'email' => 'email',
        'phone_number' => 'phone_number',
        'birthdate' => 'birthdate',
        'place_of_birth' => 'place_of_birth',
        'gender' => 'gender',
        'house_no' => 'house_no',
        'address' => 'address',
        'purok' => 'purok',
        'submitted_id_number' => 'id_number',
    ];
    foreach ($fieldMap as $storedField => $submittedField) {
        if (($stored[$storedField] ?? null) !== $submitted[$submittedField]) {
            return false;
        }
    }

    return true;
}

function r2bEmail(PDO $pdo, int $userId): string
{
    $stmt = $pdo->prepare('SELECT email FROM users WHERE id = :id');
    $stmt->execute([':id' => $userId]);

    return (string) $stmt->fetchColumn();
}

$pdo = getDatabase();
$before = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) AS users_count,
            (SELECT COUNT(*) FROM residents) AS residents_count,
            (SELECT COUNT(*) FROM face_verification_logs) AS logs_count,
            (SELECT COUNT(*) FROM registration_submissions) AS submissions_count'
)->fetch(PDO::FETCH_ASSOC);

$pdo->beginTransaction();
try {
    $officialFixture = $pdo->prepare(
        'INSERT INTO residents
            (first_name, middle_name, last_name, suffix, purok, record_source, masterlist_status)
         VALUES (:first_name, :middle_name, :last_name, :suffix, :purok, :record_source, :masterlist_status)'
    );
    $officialFixture->execute([
        ':first_name' => 'R2B Fixture',
        ':middle_name' => 'Synthetic',
        ':last_name' => 'Applicant',
        ':suffix' => 'Jr.',
        ':purok' => 'Purok 97',
        ':record_source' => 'admin_entry',
        ':masterlist_status' => 'active',
    ]);
    $officialResidentId = (int) $pdo->lastInsertId();
    $officialBeforeStmt = $pdo->prepare(
        'SELECT id, user_id, first_name, middle_name, last_name, suffix, purok,
                record_source, masterlist_status
         FROM residents WHERE id = :id LIMIT 1'
    );
    $officialBeforeStmt->execute([':id' => $officialResidentId]);
    $officialBefore = $officialBeforeStmt->fetch(PDO::FETCH_ASSOC);

    $matchedUserId = addR2BUser($pdo, 'Matched applicant');
    $matchedEmail = r2bEmail($pdo, $matchedUserId);
    $matchedLogId = addR2BVerificationLog($pdo, $matchedUserId, 'possible_match', $officialResidentId);
    $matchedData = r2bSubmission('Alex Maria Applicant Jr.', $matchedEmail);
    $matchedSubmissionId = RegistrationSubmissionService::create($pdo, $matchedUserId, $matchedLogId, $matchedData);
    $matchedRead = RegistrationSubmissionService::getForVerificationLog($pdo, $matchedLogId);

    checkR2B('all submitted applicant fields are saved for matched registration', r2bFieldsMatch($matchedRead, $matchedData));
    checkR2B('matched snapshot has user and verification associations', $matchedSubmissionId > 0
        && (int) $pdo->query('SELECT user_id FROM registration_submissions WHERE id = ' . $matchedSubmissionId)->fetchColumn() === $matchedUserId
        && (int) $pdo->query('SELECT verification_log_id FROM registration_submissions WHERE id = ' . $matchedSubmissionId)->fetchColumn() === $matchedLogId);

    $evidenceStmt = $pdo->prepare(
        'SELECT user_id, selfie_path, government_id_path, government_id_type, ocr_data_json
         FROM face_verification_logs WHERE id = :id'
    );
    $evidenceStmt->execute([':id' => $matchedLogId]);
    $evidence = $evidenceStmt->fetch(PDO::FETCH_ASSOC);
    checkR2B('existing OCR and evidence remain associated with the applicant', (int) $evidence['user_id'] === $matchedUserId
        && $evidence['selfie_path'] === 'uploads/face_verify/test-selfie.jpg'
        && $evidence['government_id_path'] === 'uploads/id_verify/test-id.jpg'
        && $evidence['government_id_type'] === 'national_id'
        && str_contains((string) $evidence['ocr_data_json'], 'OCR suggestion'));

    $snapshotDuplicateRejected = false;
    try {
        RegistrationSubmissionService::create($pdo, $matchedUserId, $matchedLogId, $matchedData);
    } catch (PDOException $e) {
        $snapshotDuplicateRejected = (string) $e->getCode() === '23000';
    }
    checkR2B('duplicate registration snapshot is rejected by unique constraints', $snapshotDuplicateRejected);

    $unmatchedUserId = addR2BUser($pdo, 'Unmatched applicant');
    $unmatchedEmail = r2bEmail($pdo, $unmatchedUserId);
    $unmatchedLogId = addR2BVerificationLog($pdo, $unmatchedUserId, 'no_match');
    $unmatchedData = r2bSubmission('Unmatched applicant', $unmatchedEmail);
    RegistrationSubmissionService::create($pdo, $unmatchedUserId, $unmatchedLogId, $unmatchedData);
    $unmatchedRead = RegistrationSubmissionService::getForVerificationLog($pdo, $unmatchedLogId);
    checkR2B('all submitted applicant fields are saved for unmatched registration', r2bFieldsMatch($unmatchedRead, $unmatchedData));

    $wrongOwnerRejected = false;
    try {
        RegistrationSubmissionService::create($pdo, $matchedUserId, $unmatchedLogId, $matchedData);
    } catch (RuntimeException $e) {
        $wrongOwnerRejected = str_contains($e->getMessage(), 'does not belong');
    }
    checkR2B('submission cannot be attached to another account verification log', $wrongOwnerRejected);

    $officialAfterStmt = $pdo->prepare(
        'SELECT id, user_id, first_name, middle_name, last_name, suffix, purok,
                record_source, masterlist_status
         FROM residents WHERE id = :id LIMIT 1'
    );
    $officialAfterStmt->execute([':id' => $officialResidentId]);
    $officialAfter = $officialAfterStmt->fetch(PDO::FETCH_ASSOC);
    checkR2B('official masterlist record remains unchanged', $officialBefore === $officialAfter);

    $faceSource = file_get_contents(__DIR__ . '/../controllers/FaceVerificationController.php') ?: '';
    $detailStart = strpos($faceSource, 'public static function detail(');
    $adminPosition = $detailStart === false ? false : strpos($faceSource, 'oroconnect_require_admin();', $detailStart);
    $lookupPosition = $detailStart === false ? false : strpos($faceSource, 'RegistrationSubmissionService::getForVerificationLog', $detailStart);
    checkR2B('admin authorization precedes registration detail retrieval', $adminPosition !== false
        && $lookupPosition !== false
        && $adminPosition < $lookupPosition);

    $serviceSource = file_get_contents(__DIR__ . '/../services/RegistrationSubmissionService.php') ?: '';
    checkR2B('registration detail query excludes credentials', !str_contains($serviceSource, 'password'));

    $authSource = file_get_contents(__DIR__ . '/../controllers/AuthController.php') ?: '';
    $registerStart = strpos($authSource, 'public static function register()');
    $registerEnd = $registerStart === false ? false : strpos($authSource, 'public static function login()', $registerStart);
    $registerSource = $registerStart !== false && $registerEnd !== false
        ? substr($authSource, $registerStart, $registerEnd - $registerStart)
        : '';
    $observerConfig = oroconnect_func_load_config();
    $observer = new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
        $observerConfig['db_user'], $observerConfig['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $uncommitted = $observer->prepare('SELECT COUNT(*) FROM registration_submissions WHERE id=?');
    $uncommitted->execute([$matchedSubmissionId]);
    checkR2B('registration snapshot remains uncommitted in its account transaction',
        $pdo->inTransaction() && $matchedRead !== null && (int) $uncommitted->fetchColumn() === 0);
    checkR2B('post-commit errors cannot delete committed evidence files', str_contains($registerSource, '$registrationCommitted = true;')
        && str_contains($registerSource, 'if (!$registrationCommitted)'));

    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkR2B('persistence integration completed', false, $e->getMessage());
}

$after = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) AS users_count,
            (SELECT COUNT(*) FROM residents) AS residents_count,
            (SELECT COUNT(*) FROM face_verification_logs) AS logs_count,
            (SELECT COUNT(*) FROM registration_submissions) AS submissions_count'
)->fetch(PDO::FETCH_ASSOC);
checkR2B('test rollback restores account, log, and submission counts', $after === $before);

$pdo->beginTransaction();
try {
    $rollbackUserId = addR2BUser($pdo, 'Rollback applicant');
    $rollbackLogId = addR2BVerificationLog($pdo, $rollbackUserId, 'no_match');
    RegistrationSubmissionService::create(
        $pdo,
        $rollbackUserId,
        $rollbackLogId,
        r2bSubmission('Rollback applicant', r2bEmail($pdo, $rollbackUserId))
    );
    $pdo->rollBack();
    $rollbackCheck = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = :id');
    $rollbackCheck->execute([':id' => $rollbackUserId]);
    checkR2B('registration failure rollback removes partial submission', (int) $rollbackCheck->fetchColumn() === 0);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkR2B('partial registration rollback test completed', false, $e->getMessage());
}

$final = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) AS users_count,
            (SELECT COUNT(*) FROM residents) AS residents_count,
            (SELECT COUNT(*) FROM face_verification_logs) AS logs_count,
            (SELECT COUNT(*) FROM registration_submissions) AS submissions_count'
)->fetch(PDO::FETCH_ASSOC);
checkR2B('final account, log, and submission counts are unchanged', $final === $before);

echo 'COUNTS: ' . json_encode($final, JSON_UNESCAPED_SLASHES) . "\n";
echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);

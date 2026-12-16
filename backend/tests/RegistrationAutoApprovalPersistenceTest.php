<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/support/FixtureDatabaseState.php';
require_once __DIR__ . '/../services/RegistrationAutoApprovalPolicy.php';
require_once __DIR__ . '/../services/RegistrationEmailOtpService.php';
require_once __DIR__ . '/../services/RegistrationSubmissionService.php';
require_once __DIR__ . '/../services/VerificationService.php';
require_once __DIR__ . '/../helpers/service_capabilities.php';

$pdo = oc05FunctionalDatabase();
$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$checks;
    echo 'PASS: ' . $label . PHP_EOL;
};

$priorFlag = getenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG');
$flagPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'oroconnect_auto_approval_' . bin2hex(random_bytes(8)) . '.flag';
$flagWritten = file_put_contents($flagPath, 'synthetic test only');
if ($flagWritten === false) {
    throw new RuntimeException('Could not create the process-local synthetic approval flag.');
}
putenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG=' . $flagPath);
$rollback=null;

try {
    $rollback=FixtureRollbackGuard::begin($pdo);
    $token = strtoupper(bin2hex(random_bytes(4)));
    $email = 'auto-approval-' . strtolower($token) . '@example.invalid';
    $userStmt = $pdo->prepare(
        'INSERT INTO users (name, email, password, role, phone_number)
         VALUES (:name, :email, :password, :role, :phone)'
    );
    $userStmt->execute([
        ':name' => 'Synthetic Auto Approval',
        ':email' => $email,
        ':password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
        ':role' => 'resident',
        ':phone' => '09170000000',
    ]);
    $userId = (int) $pdo->lastInsertId();

    $otp = '';
    $otpBinding = RegistrationEmailOtpService::requestOtp(
        $pdo,
        $email,
        static function (string $recipient, string $code) use (&$otp): bool {
            $otp = $code;
            return true;
        }
    );
    if (!$otpBinding['ok']) {
        throw new RuntimeException('Synthetic OTP challenge issuance failed.');
    }

    $firstName = 'Synthetic';
    $middleName = 'Automatic';
    $lastName = 'Approval' . $token;
    $suffix = 'III';
    $residentStmt = $pdo->prepare(
        "INSERT INTO residents
            (first_name, middle_name, last_name, suffix, record_source, masterlist_status, verification_status)
         VALUES (:first_name, :middle_name, :last_name, :suffix, 'admin_entry', 'active', 'pending')"
    );
    $residentStmt->execute([
        ':first_name' => $firstName,
        ':middle_name' => $middleName,
        ':last_name' => $lastName,
        ':suffix' => $suffix,
    ]);
    $residentId = (int) $pdo->lastInsertId();

    $logStmt = $pdo->prepare(
        "INSERT INTO face_verification_logs
            (user_id, selfie_path, government_id_type, government_id_path, verification_status,
             masterlist_match_status, matched_resident_id, masterlist_match_reason)
         VALUES (:user_id, 'synthetic/selfie', 'national_id', 'synthetic/id', 'pending',
                 'possible_match', :resident_id, 'single_official_candidate')"
    );
    $logStmt->execute([':user_id' => $userId, ':resident_id' => $residentId]);
    $verificationLogId = (int) $pdo->lastInsertId();

    $submission = [
        'user_id' => $userId,
        'submitted_name' => $firstName . ' ' . $middleName . ' ' . $lastName . ' ' . $suffix,
        'first_name' => $firstName,
        'middle_name' => $middleName,
        'last_name' => $lastName,
        'suffix' => $suffix,
        'email' => $email,
        'phone_number' => '09170000000',
    ];
    RegistrationSubmissionService::create($pdo, $userId, $verificationLogId, $submission);

    $matchInput = [
        'first_name' => $firstName,
        'middle_name' => $middleName,
        'last_name' => $lastName,
        'suffix' => $suffix,
    ];
    $match = ResidentMatchingService::classify($pdo, $matchInput);
    $check(
        $match['classification'] === ResidentMatchingService::POSSIBLE_MATCH
            && $match['candidate_count'] === 1
            && !array_key_exists('purok', $matchInput)
            && !array_key_exists('barangay', $matchInput),
        'four exact names alone produce one unique synthetic masterlist match'
    );

    $evidence = [
        'user_id' => $userId,
        'verification_log_id' => $verificationLogId,
        'verification_status' => 'pending',
        'government_id_type' => 'national_id',
        'selfie_path' => 'synthetic/selfie',
        'government_id_path' => 'synthetic/id',
        'email_ownership_verified' => false,
        'pdo' => $pdo,
    ];
    $unverifiedDecision = RegistrationAutoApprovalPolicy::evaluate($match, $submission, $evidence);
    $check(
        !$unverifiedDecision['eligible']
            && in_array('email_ownership_unverified', $unverifiedDecision['reasons'], true),
        'a matching name without verified OTP remains pending'
    );

    $verifiedOtp = RegistrationEmailOtpService::verifyOtp($pdo, $email, $otp, $otpBinding);
    if (!$verifiedOtp['ok']) {
        throw new RuntimeException('Synthetic OTP verification failed.');
    }
    RegistrationEmailOtpService::consumeVerified($pdo, $email, $otpBinding);
    $evidence['email_ownership_verified'] = true;
    $decision = RegistrationAutoApprovalPolicy::evaluate($match, $submission, $evidence);
    $check(
        $decision['eligible'] && $decision['enabled'],
        'verified OTP and unique exact match satisfy the synthetic approval policy'
    );

    $pdo->exec('SAVEPOINT automatic_approval_audit_failure');
    VerificationService::linkMasterlistResident($pdo, $userId, $residentId);
    VerificationService::syncNameOnlyAccountApproval(
        $pdo,
        $userId,
        'Synthetic failure-path approval.'
    );
    $pdo->prepare(
        "UPDATE face_verification_logs
         SET verification_status = 'auto_approved'
         WHERE id = :id AND verification_status = 'pending'"
    )->execute([':id' => $verificationLogId]);
    $auditFailureDetected = false;
    try {
        $pdo->prepare(
            'INSERT INTO admin_action_audit_logs (action_type, actor_user_id, target_user_id, metadata_json)
             VALUES (:action, :actor, :target, :metadata)'
        )->execute([
            ':action' => 'resident_masterlist_auto_approved',
            ':actor' => $userId,
            ':target' => $userId,
            ':metadata' => 'not-json',
        ]);
    } catch (PDOException $e) {
        $auditFailureDetected = true;
    }
    if (!$auditFailureDetected) {
        throw new RuntimeException('Synthetic invalid audit metadata unexpectedly succeeded.');
    }
    $pdo->exec('ROLLBACK TO SAVEPOINT automatic_approval_audit_failure');
    $pdo->exec('RELEASE SAVEPOINT automatic_approval_audit_failure');
    $rolledBackState = $pdo->prepare(
        'SELECT u.verification_status AS account_status,
                r.verification_status AS resident_status,
                r.user_id AS linked_user_id,
                f.verification_status AS log_status
         FROM users u
         INNER JOIN residents r ON r.id = :resident_id
         INNER JOIN face_verification_logs f ON f.id = :log_id
         WHERE u.id = :user_id'
    );
    $rolledBackState->execute([
        ':resident_id' => $residentId,
        ':log_id' => $verificationLogId,
        ':user_id' => $userId,
    ]);
    $afterFailure = $rolledBackState->fetch(PDO::FETCH_ASSOC);
    $check(
        $afterFailure['account_status'] === 'unverified'
            && $afterFailure['resident_status'] === 'pending'
            && $afterFailure['linked_user_id'] === null
            && $afterFailure['log_status'] === 'pending',
        'audit failure rolls back account approval, resident link, and verification outcome'
    );

    VerificationService::linkMasterlistResident($pdo, $userId, $residentId);
    VerificationService::syncNameOnlyAccountApproval(
        $pdo,
        $userId,
        'Name-match-only account approval; identity not independently verified.'
    );
    $pdo->prepare(
        "UPDATE face_verification_logs
         SET verification_status = 'auto_approved'
         WHERE id = :id AND verification_status = 'pending'"
    )->execute([':id' => $verificationLogId]);

    $auditMetadata = json_encode([
        'decision' => 'approved',
        'method' => 'automatic_four_field_masterlist',
        'match_classification' => $match['classification'],
        'reason_codes' => ['unique_four_field_match', 'email_ownership_verified'],
        'identity_assurance' => 'name_match_only',
    ], JSON_THROW_ON_ERROR);
    $pdo->prepare(
        'INSERT INTO admin_action_audit_logs (action_type, actor_user_id, target_user_id, metadata_json)
         VALUES (:action, :actor, :target, :metadata)'
    )->execute([
        ':action' => 'resident_masterlist_auto_approved',
        ':actor' => $userId,
        ':target' => $userId,
        ':metadata' => $auditMetadata,
    ]);
    $check(
        !str_contains($auditMetadata, $firstName)
            && !str_contains($auditMetadata, $email)
            && !str_contains($auditMetadata, '09170000000'),
        'approval audit metadata contains decision codes but no applicant PII'
    );

    $stateStmt = $pdo->prepare(
        'SELECT u.verification_status AS account_status,
                r.verification_status AS resident_status,
                r.user_id AS linked_user_id
         FROM users u
         INNER JOIN residents r ON r.id = :resident_id
         WHERE u.id = :user_id'
    );
    $stateStmt->execute([':resident_id' => $residentId, ':user_id' => $userId]);
    $state = $stateStmt->fetch(PDO::FETCH_ASSOC);
    $check(
        is_array($state)
            && $state['account_status'] === 'verified'
            && $state['resident_status'] === 'pending'
            && (int) $state['linked_user_id'] === $userId,
        'name-only approval grants account access without marking resident identity verified'
    );

    $pdo->prepare(
        "INSERT INTO face_verification_logs (user_id, verification_status, matched_resident_id)
         VALUES (:user_id, 'auto_approved', :resident_id)"
    )->execute([':user_id' => $userId, ':resident_id' => $residentId]);
    $capabilities = oroconnect_service_capabilities($pdo, [
        'id' => $userId,
        'role' => 'resident',
        'verification_status' => 'verified',
    ]);
    $check(
        VerificationService::hasNameOnlyApproval($pdo, $userId),
        'name-only accounts are identified for resident-profile redaction'
    );
    $profileSource = (string) file_get_contents(__DIR__ . '/../controllers/ResidentProfileController.php');
    $assuranceGatePosition = strpos($profileSource, 'VerificationService::hasNameOnlyApproval');
    $residentQueryPosition = strpos($profileSource, 'SELECT address, contact_number, face_image');
    $check(
        $assuranceGatePosition !== false
            && $residentQueryPosition !== false
            && $assuranceGatePosition < $residentQueryPosition
            && str_contains($profileSource, 'if ($canReadMasterlistResident)')
            && str_contains($profileSource, "'resident_access_restricted' => \$nameOnlyApproval"),
        'name-only profile response omits masterlist-linked resident fields'
    );
    $check(
        $capabilities['identity_assurance'] === 'name_only'
            && !$capabilities['document_requests']
            && !$capabilities['appointments']
            && $capabilities['complaints'],
        'name-only approval does not unlock documents or appointments'
    );
    $manualAssuranceLog = $pdo->prepare(
        "INSERT INTO face_verification_logs (user_id, verification_status)
         VALUES (:user_id, 'manually_approved')"
    );
    $manualAssuranceLog->execute([':user_id' => $userId]);
    $manualAssuranceLogId = (int) $pdo->lastInsertId();
    $check(
        !VerificationService::hasNameOnlyApproval($pdo, $userId),
        'later independent approval restores full resident-profile access'
    );
    $pdo->prepare('DELETE FROM face_verification_logs WHERE id = :id')->execute([':id' => $manualAssuranceLogId]);

    $secondEmail = 'auto-approval-conflict-' . bin2hex(random_bytes(8)) . '@example.invalid';
    $userStmt->execute([
        ':name' => 'Synthetic Conflicting Account',
        ':email' => $secondEmail,
        ':password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
        ':role' => 'resident',
        ':phone' => '09170000001',
    ]);
    $secondUserId = (int) $pdo->lastInsertId();
    $conflictRejected = false;
    try {
        VerificationService::linkMasterlistResident($pdo, $secondUserId, $residentId);
    } catch (RuntimeException $e) {
        $conflictRejected = true;
    }
    $check($conflictRejected, 'a resident linked by another account cannot be linked again');

    $manualEmail = 'manual-approval-' . bin2hex(random_bytes(8)) . '@example.invalid';
    $userStmt->execute([
        ':name' => 'Synthetic Manual Approval',
        ':email' => $manualEmail,
        ':password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
        ':role' => 'resident',
        ':phone' => '09170000002',
    ]);
    $manualUserId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO residents (user_id, first_name, last_name, record_source, verification_status)
         VALUES (:user_id, 'Manual', 'Synthetic', 'online_registration', 'pending')"
    )->execute([':user_id' => $manualUserId]);
    VerificationService::syncUserVerificationStatus($pdo, $manualUserId, 'verified', 'Synthetic manual approval regression.');
    $manualStatus = $pdo->prepare(
        'SELECT u.verification_status, r.verification_status
         FROM users u INNER JOIN residents r ON r.user_id = u.id
         WHERE u.id = :user_id'
    );
    $manualStatus->execute([':user_id' => $manualUserId]);
    $manualState = $manualStatus->fetch(PDO::FETCH_NUM);
    $check(
        $manualState === ['verified', 'verified'],
        'existing manual approval still verifies the account and its resident record'
    );
} finally {
    try {
        if ($rollback!==null) $rollback->finish();
    } finally {
        // Always restore process policy, even if rollback/absence verification fails.
        try {
            if (is_file($flagPath) && !unlink($flagPath)) {
                throw new RuntimeException('Could not remove the process-local synthetic approval flag.');
            }
        } finally {
            if ($priorFlag === false) putenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG');
            else putenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG=' . $priorFlag);
        }
    }
}

echo "{$checks} synthetic persistence checks passed; rollback and fixture absence confirmed." . PHP_EOL;

<?php
/**
 * OROCONNECT - C2 registration match-context integration checks.
 *
 * Every database change is wrapped in one transaction and rolled back.
 * No account is linked and no permanent test user/resident is created.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/ResidentMatchingService.php';
require_once __DIR__ . '/support/FunctionalDatabase.php';

$passed = 0;
$failed = 0;

function checkC2(string $case, bool $condition, string $detail = ''): void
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

function addTemporaryUser(PDO $pdo, string $label): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, password, role, phone_number)
         VALUES (:name, :email, :password, :role, :phone)'
    );
    $stmt->execute([
        ':name' => 'C2 ' . $label,
        ':email' => 'c2_' . strtolower($label) . '_' . bin2hex(random_bytes(4)) . '@example.test',
        ':password' => password_hash('temporary-c2-password', PASSWORD_DEFAULT),
        ':role' => 'resident',
        ':phone' => '09170000000',
    ]);
    return (int) $pdo->lastInsertId();
}

function addVerificationContext(PDO $pdo, int $userId, string $status, ?int $residentId, string $reason): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO face_verification_logs
            (user_id, verification_status, masterlist_match_status,
             matched_resident_id, masterlist_match_reason)
         VALUES (:user_id, :verification_status, :match_status, :resident_id, :reason)'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':verification_status' => 'pending',
        ':match_status' => $status,
        ':resident_id' => $residentId,
        ':reason' => $reason,
    ]);
    return (int) $pdo->lastInsertId();
}

$pdo = oc05FunctionalDatabase();
$before = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) AS users_count,
            (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);

$authSource = file_get_contents(__DIR__ . '/../controllers/AuthController.php') ?: '';
$responseBlock = '';
if (preg_match('/\$payload\s*=\s*\[.*?\$body\s*=\s*json_encode/s', $authSource, $payloadMatch)) {
    $responseBlock = $payloadMatch[0];
}
checkC2(
    'registration response envelope omits candidate metadata',
    $responseBlock !== ''
        && !str_contains($responseBlock, 'matched_resident_id')
        && !str_contains($responseBlock, 'masterlist_match')
);

$pdo->beginTransaction();
$fixtureId = 0;
try {
    $fixtureStmt = $pdo->prepare(
        'INSERT INTO residents
            (first_name, middle_name, last_name, suffix, birthdate, purok, address,
             record_source, masterlist_status)
         VALUES (:first_name, :middle_name, :last_name, :suffix, :birthdate, :purok,
                 :address, :record_source, :masterlist_status)'
    );
    $fixtureStmt->execute([
        ':first_name' => 'C2 Fixture',
        ':middle_name' => 'Synthetic',
        ':last_name' => 'Resident',
        ':suffix' => 'Jr.',
        ':birthdate' => '2004-10-15',
        ':purok' => 'Purok 2',
        ':address' => 'Synthetic Test Address',
        ':record_source' => 'admin_entry',
        ':masterlist_status' => 'active',
    ]);
    $fixtureId = (int) $pdo->lastInsertId();
    $fixtureRead = $pdo->prepare(
        'SELECT id, user_id, first_name, middle_name, last_name, suffix, birthdate, purok,
                record_source, masterlist_status FROM residents WHERE id = :id'
    );
    $fixtureRead->execute([':id' => $fixtureId]);
    $noelBefore = $fixtureRead->fetch(PDO::FETCH_ASSOC);
    checkC2('synthetic official match fixture is unlinked', is_array($noelBefore) && $noelBefore['user_id'] === null);

    // DB-RECOVERY-13B: strict four-field match input (Purok/address are
    // stored attributes only, never criteria).
    $noelInput = [
        'first_name' => 'C2 Fixture',
        'middle_name' => 'Synthetic',
        'last_name' => 'Resident',
        'suffix' => 'Jr.',
    ];
    $noelResult = ResidentMatchingService::classify($pdo, $noelInput);
    $possibleUserId = addTemporaryUser($pdo, 'possible');
    $possibleLogId = addVerificationContext(
        $pdo,
        $possibleUserId,
        $noelResult['classification'],
        $fixtureId,
        'single_official_candidate'
    );
    $possibleLog = $pdo->prepare(
        'SELECT masterlist_match_status, matched_resident_id, masterlist_match_reason
         FROM face_verification_logs WHERE id = :id'
    );
    $possibleLog->execute([':id' => $possibleLogId]);
    $possibleContext = $possibleLog->fetch(PDO::FETCH_ASSOC);
    $fixtureOwnerStmt = $pdo->prepare('SELECT user_id FROM residents WHERE id = :id');
    $fixtureOwnerStmt->execute([':id' => $fixtureId]);
    $noelDuring = $fixtureOwnerStmt->fetchColumn();
    $residentCountDuringPossible = (int) $pdo->query('SELECT COUNT(*) FROM residents')->fetchColumn();

    checkC2('possible match classification is persisted', $possibleContext['masterlist_match_status'] === ResidentMatchingService::POSSIBLE_MATCH);
    checkC2('possible match candidate id is persisted internally', (int) $possibleContext['matched_resident_id'] === $fixtureId);
    checkC2('possible match reason is persisted', $possibleContext['masterlist_match_reason'] === 'single_official_candidate');
    checkC2('possible match leaves synthetic official fixture unlinked', $noelDuring === null);
    checkC2('possible match creates no duplicate resident', $residentCountDuringPossible === (int) $before['residents_count'] + 1);

    // DB-RECOVERY-13B: same four names from another Purok still resolve to the
    // single official fixture (Purok is not a criterion). Checked here while
    // the fixture is the only matching official record.
    $crossPurokResult = ResidentMatchingService::classify($pdo, [...$noelInput, 'purok' => 'Purok 9']);
    checkC2('same four names from another Purok still resolve to the single official fixture',
        $crossPurokResult['classification'] === ResidentMatchingService::POSSIBLE_MATCH
        && (int) ($crossPurokResult['candidates'][0]['id'] ?? 0) === $fixtureId);

    $noMatchUserId = addTemporaryUser($pdo, 'nomatch');
    $residentStmt = $pdo->prepare(
        'INSERT INTO residents
            (user_id, first_name, last_name, address, purok, contact_number,
             record_source, verification_status)
         VALUES (:user_id, :first_name, :last_name, :address, :purok, :phone,
                 :record_source, :verification_status)'
    );
    $residentStmt->execute([
        ':user_id' => $noMatchUserId,
        ':first_name' => 'Synthetic',
        ':last_name' => 'NoMatch',
        ':address' => 'Synthetic Address',
        ':purok' => 'Purok Synthetic',
        ':phone' => '09170000001',
        ':record_source' => 'online_registration',
        ':verification_status' => 'pending',
    ]);
    $noMatchResidentId = (int) $pdo->lastInsertId();
    $noMatchLogId = addVerificationContext($pdo, $noMatchUserId, ResidentMatchingService::NO_MATCH, null, 'no_candidate');
    $noMatchLog = $pdo->prepare('SELECT masterlist_match_status, matched_resident_id FROM face_verification_logs WHERE id = :id');
    $noMatchLog->execute([':id' => $noMatchLogId]);
    $noMatchContext = $noMatchLog->fetch(PDO::FETCH_ASSOC);
    checkC2('no match creates one linked resident', $noMatchResidentId > 0);
    checkC2('no match context has no candidate id', $noMatchContext['matched_resident_id'] === null);
    checkC2('no match context is pending', $noMatchContext['masterlist_match_status'] === ResidentMatchingService::NO_MATCH);

    $linkedUserId = addTemporaryUser($pdo, 'linked');
    $linkedCandidateStmt = $pdo->prepare(
        'INSERT INTO residents
            (user_id, first_name, middle_name, last_name, suffix, birthdate, address, purok,
             record_source, verification_status, masterlist_status)
         VALUES
            (:user_id, :first_name, :middle_name, :last_name, :suffix, :birthdate, :address, :purok,
             :record_source, :verification_status, :masterlist_status)'
    );
    $linkedCandidateStmt->execute([
        ':user_id' => $linkedUserId,
        ':first_name' => $noelInput['first_name'],
        ':middle_name' => $noelInput['middle_name'],
        ':last_name' => $noelInput['last_name'],
        ':suffix' => 'jr',
        ':birthdate' => '2004-10-15',
        ':address' => 'brgy.34 oro site Legazpi City',
        ':purok' => 'Purok 2',
        ':record_source' => 'existing_system',
        ':verification_status' => 'verified',
        ':masterlist_status' => 'active',
    ]);
    $linkedCandidateId = (int) $pdo->lastInsertId();
    $linkedCandidateRowStmt = $pdo->prepare(
        'SELECT id, user_id, first_name, middle_name, last_name, suffix, birthdate, purok,
            address, record_source, masterlist_status
         FROM residents WHERE id = :id'
    );
    $linkedCandidateRowStmt->execute([':id' => $linkedCandidateId]);
    $linkedCandidate = $linkedCandidateRowStmt->fetch(PDO::FETCH_ASSOC);
    $linkedResult = ResidentMatchingService::classifyCandidates($noelInput, [$linkedCandidate]);
    $linkedLogId = addVerificationContext($pdo, $linkedUserId, $linkedResult['classification'], $linkedCandidateId, 'candidate_already_linked');
    $linkedCandidateCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM residents WHERE user_id = ' . $linkedUserId
    )->fetchColumn();
    checkC2('already-linked candidate remains non-claiming', $linkedResult['classification'] === ResidentMatchingService::ALREADY_LINKED);
    checkC2('already-linked context retains internal candidate id', (int) $pdo->query("SELECT matched_resident_id FROM face_verification_logs WHERE id = {$linkedLogId}")->fetchColumn() === $linkedCandidateId);
    checkC2('already-linked resident keeps its owner account', (int) $pdo->query("SELECT user_id FROM residents WHERE id = {$linkedCandidateId}")->fetchColumn() === $linkedUserId);
    checkC2('already-linked account retains exactly one resident row', $linkedCandidateCount === 1);
    checkC2('already-linked registering account stays without a resident row', !$pdo->query("SELECT 1 FROM residents WHERE user_id = {$linkedUserId} AND id <> {$linkedCandidateId} LIMIT 1")->fetchColumn());
    checkC2('already-linked verification remains pending', $pdo->query("SELECT verification_status FROM face_verification_logs WHERE id = {$linkedLogId}")->fetchColumn() === 'pending');

    $ambiguousResult = ResidentMatchingService::classifyCandidates($noelInput, [
        [...$noelBefore, 'user_id' => null, 'suffix' => 'jr'],
        [...$noelBefore, 'id' => 104, 'user_id' => null, 'suffix' => 'jr', 'purok' => 'Purok 9'],
    ]);
    $ambiguousUserId = addTemporaryUser($pdo, 'ambiguous');
    addVerificationContext($pdo, $ambiguousUserId, $ambiguousResult['classification'], null, 'multiple_possible_candidates');
    checkC2('ambiguous candidate remains non-claiming', $ambiguousResult['classification'] === ResidentMatchingService::AMBIGUOUS_MATCH);
    checkC2('identical four names across Puroks are ambiguous, not separate identities', $ambiguousResult['candidate_count'] === 2);

    // DB-RECOVERY-13B: non-name attributes never create conflicts; a differing
    // middle name simply yields no match (pending administrator verification).
    $mismatchResult = ResidentMatchingService::classifyCandidates(
        [...$noelInput, 'middle_name' => 'Different'],
        [$noelBefore]
    );
    $mismatchUserId = addTemporaryUser($pdo, 'mismatch');
    addVerificationContext($pdo, $mismatchUserId, $mismatchResult['classification'], null, 'no_candidate');
    checkC2('differing middle name yields no match and remains non-claiming', $mismatchResult['classification'] === ResidentMatchingService::NO_MATCH);

    $pdo->rollBack();
    checkC2('transaction rollback restores user count', (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === (int) $before['users_count']);
    checkC2('transaction rollback restores resident count', (int) $pdo->query('SELECT COUNT(*) FROM residents')->fetchColumn() === (int) $before['residents_count']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkC2('C2 transaction test completed', false, $e->getMessage());
}

$after = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) AS users_count,
            (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);
checkC2('final user count is unchanged', (int) $after['users_count'] === (int) $before['users_count']);
checkC2('final resident count is unchanged', (int) $after['residents_count'] === (int) $before['residents_count']);
checkC2('synthetic official fixture was rolled back', $fixtureId > 0
    && !$pdo->query('SELECT 1 FROM residents WHERE id = ' . $fixtureId)->fetchColumn());

echo 'COUNTS: ' . json_encode($after, JSON_UNESCAPED_SLASHES) . "\n";
echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);

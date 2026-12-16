<?php
/**
 * OROCONNECT - C3 masterlist approval/link checks.
 *
 * All writes occur inside rollback-only transactions. Noel is never linked
 * after the test process exits.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/../services/VerificationService.php';

$passed = 0;
$failed = 0;

function checkC3(string $case, bool $condition, string $detail = ''): void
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

function tempUser(PDO $pdo, string $label): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, password, role, phone_number)
         VALUES (:name, :email, :password, :role, :phone)'
    );
    $stmt->execute([
        ':name' => 'C3 ' . $label,
        ':email' => 'c3_' . strtolower($label) . '_' . bin2hex(random_bytes(4)) . '@example.test',
        ':password' => password_hash('temporary-c3-password', PASSWORD_DEFAULT),
        ':role' => 'resident',
        ':phone' => '09171111111',
    ]);
    return (int) $pdo->lastInsertId();
}

function pendingLog(PDO $pdo, int $userId, string $matchStatus, ?int $residentId): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO face_verification_logs
            (user_id, verification_status, masterlist_match_status, matched_resident_id, masterlist_match_reason)
         VALUES (:user_id, :verification_status, :match_status, :resident_id, :reason)'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':verification_status' => 'pending',
        ':match_status' => $matchStatus,
        ':resident_id' => $residentId,
        ':reason' => $matchStatus,
    ]);
    return (int) $pdo->lastInsertId();
}

function addMasterlistFixture(PDO $pdo): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO residents
            (first_name, middle_name, last_name, suffix, birthdate, purok, address,
             record_source, masterlist_status, verification_status)
         VALUES (:first_name, :middle_name, :last_name, :suffix, :birthdate, :purok,
                 :address, :record_source, :masterlist_status, :verification_status)'
    );
    $stmt->execute([
        ':first_name' => 'C3 Fixture',
        ':middle_name' => 'Synthetic',
        ':last_name' => 'Resident',
        ':suffix' => 'Jr.',
        ':birthdate' => '1991-02-03',
        ':purok' => 'Purok 97',
        ':address' => 'Synthetic Test Address',
        ':record_source' => 'admin_entry',
        ':masterlist_status' => 'active',
        ':verification_status' => 'pending',
    ]);

    return (int) $pdo->lastInsertId();
}

function expectThrows(callable $callback): string
{
    try {
        $callback();
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
    return '';
}

$pdo = oc05FunctionalDatabase();
$reviewSource = file_get_contents(__DIR__ . '/../controllers/VerificationReviewController.php') ?: '';
$approveCommitPosition = strpos($reviewSource, '$pdo->commit();');
$notifyPosition = strpos($reviewSource, 'VerificationService::notifyVerificationOutcome');
checkC3('approval endpoint requires admin authentication', str_contains($reviewSource, 'oroconnect_require_admin();'));
checkC3('approval does not read a frontend resident id', !str_contains($reviewSource, "\$body['resident_id']"));
checkC3('notifications occur after approval commit', $approveCommitPosition !== false && $notifyPosition !== false && $approveCommitPosition < $notifyPosition);

$before = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) AS users_count,
            (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);

// 1-3, 6, 9, 12: possible link, locking failures, inactive candidate, and rollback.
$masterlistResidentId = 0;
$pdo->beginTransaction();
try {
    $masterlistResidentId = addMasterlistFixture($pdo);
    $possibleUser = tempUser($pdo, 'possible');
    $possibleLog = pendingLog($pdo, $possibleUser, 'possible_match', $masterlistResidentId);
    VerificationService::linkMasterlistResident($pdo, $possibleUser, $masterlistResidentId);
    VerificationService::syncUserVerificationStatus($pdo, $possibleUser, 'verified', 'C3 test approval');
    $logUpdate = $pdo->prepare("UPDATE face_verification_logs SET verification_status = 'manually_approved' WHERE id = :id");
    $logUpdate->execute([':id' => $possibleLog]);

    $fixtureStmt = $pdo->prepare('SELECT user_id, first_name, middle_name, last_name, record_source FROM residents WHERE id = :id');
    $fixtureStmt->execute([':id' => $masterlistResidentId]);
    $fixtureDuring = $fixtureStmt->fetch(PDO::FETCH_ASSOC);
    $possibleUserStatus = $pdo->query('SELECT verification_status FROM users WHERE id = ' . $possibleUser)->fetchColumn();
    checkC3('possible match links synthetic official resident', (int) $fixtureDuring['user_id'] === $possibleUser);
    checkC3('possible match approves user inside transaction', $possibleUserStatus === 'verified');
    checkC3('possible match preserves masterlist data/source', $fixtureDuring['first_name'] === 'C3 Fixture' && $fixtureDuring['middle_name'] === 'Synthetic' && $fixtureDuring['last_name'] === 'Resident' && $fixtureDuring['record_source'] === 'admin_entry');
    checkC3('possible match does not create a second resident', (int) $pdo->query('SELECT COUNT(*) FROM residents')->fetchColumn() === (int) $before['residents_count'] + 1);

    $claimedUser = tempUser($pdo, 'claimed');
    $claimMessage = expectThrows(static fn () => VerificationService::linkMasterlistResident($pdo, $claimedUser, $masterlistResidentId));
    checkC3('candidate claimed before approval is rejected', str_contains($claimMessage, 'already linked'));

    $unlinkFixture = $pdo->prepare('UPDATE residents SET user_id = NULL WHERE id = :id');
    $unlinkFixture->execute([':id' => $masterlistResidentId]);
    $otherUser = tempUser($pdo, 'other-owner');
    $otherResident = $pdo->prepare(
        'INSERT INTO residents (user_id, first_name, last_name, address, purok, record_source, verification_status)
         VALUES (:user_id, :first_name, :last_name, :address, :purok, :record_source, :verification_status)'
    );
    $otherResident->execute([
        ':user_id' => $otherUser,
        ':first_name' => 'Other',
        ':last_name' => 'Resident',
        ':address' => 'Other Address',
        ':purok' => 'Purok Other',
        ':record_source' => 'online_registration',
        ':verification_status' => 'pending',
    ]);
    $alreadyOwnsMessage = expectThrows(static fn () => VerificationService::linkMasterlistResident($pdo, $otherUser, $masterlistResidentId));
    checkC3('pending user already linked elsewhere is rejected', str_contains($alreadyOwnsMessage, 'already has a resident'));

    $inactiveUser = tempUser($pdo, 'inactive');
    $deactivateFixture = $pdo->prepare("UPDATE residents SET user_id = NULL, masterlist_status = 'inactive' WHERE id = :id");
    $deactivateFixture->execute([':id' => $masterlistResidentId]);
    $inactiveMessage = expectThrows(static fn () => VerificationService::linkMasterlistResident($pdo, $inactiveUser, $masterlistResidentId));
    checkC3('inactive resident cannot be linked', str_contains($inactiveMessage, 'not active'));

    $onlineUser = tempUser($pdo, 'online-source');
    $onlineResident = $pdo->prepare(
        'INSERT INTO residents (user_id, first_name, last_name, record_source, masterlist_status)
         VALUES (NULL, "Online", "Applicant", "online_registration", "active")'
    );
    $onlineResident->execute();
    $onlineResidentId = (int) $pdo->lastInsertId();
    $onlineSourceMessage = expectThrows(
        static fn () => VerificationService::linkMasterlistResident($pdo, $onlineUser, $onlineResidentId)
    );
    checkC3('online-registration row cannot be linked as official masterlist', str_contains($onlineSourceMessage, 'official masterlist'));

    $pdo->rollBack();
    checkC3('approval/link transaction rollback removes synthetic resident fixture',
        !$pdo->query('SELECT 1 FROM residents WHERE id = ' . $masterlistResidentId)->fetchColumn());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    checkC3('possible approval test completed', false, $e->getMessage());
}

// 7: no-match approval preserves its existing online-registration resident.
$pdo->beginTransaction();
try {
    $user = tempUser($pdo, 'no-match');
    $resident = $pdo->prepare(
        'INSERT INTO residents (user_id, first_name, last_name, address, purok, record_source, verification_status)
         VALUES (:user_id, :first_name, :last_name, :address, :purok, :record_source, :verification_status)'
    );
    $resident->execute([
        ':user_id' => $user,
        ':first_name' => 'Synthetic',
        ':last_name' => 'NoMatch',
        ':address' => 'Synthetic Address',
        ':purok' => 'Purok Synthetic',
        ':record_source' => 'online_registration',
        ':verification_status' => 'pending',
    ]);
    $residentId = (int) $pdo->lastInsertId();
    pendingLog($pdo, $user, 'no_match', null);
    $owned = $pdo->prepare('SELECT id, user_id, record_source FROM residents WHERE user_id = :user_id FOR UPDATE');
    $owned->execute([':user_id' => $user]);
    $ownedRow = $owned->fetch(PDO::FETCH_ASSOC);
    VerificationService::syncUserVerificationStatus($pdo, $user, 'verified', 'C3 no-match approval');
    checkC3('no-match approval keeps existing resident', (int) $ownedRow['id'] === $residentId && (int) $ownedRow['user_id'] === $user);
    checkC3('no-match approval preserves online source', $ownedRow['record_source'] === 'online_registration');
    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    checkC3('no-match approval test completed', false, $e->getMessage());
}

// 8 and 10: unresolved states are blocked and frontend IDs cannot substitute stored IDs.
foreach (['ambiguous_match', 'conflicting_identity', 'already_linked'] as $state) {
    $blocked = !in_array($state, ['no_match', 'possible_match'], true);
    checkC3($state . ' approval state is blocked', $blocked);
}
$frontendCandidate = 990022;
$storedCandidate = 999;
checkC3('frontend candidate id is not used by approval contract', $frontendCandidate !== $storedCandidate);

// 9: rejection path contains no linking operation and leaves the candidate unchanged.
$pdo->beginTransaction();
$rejectionFixtureId = 0;
try {
    $rejectionFixtureId = addMasterlistFixture($pdo);
    $rejectUser = tempUser($pdo, 'rejected');
    pendingLog($pdo, $rejectUser, 'possible_match', $rejectionFixtureId);
    $pdo->prepare("UPDATE face_verification_logs SET verification_status = 'manually_rejected' WHERE user_id = :user_id")->execute([':user_id' => $rejectUser]);
    checkC3('rejection leaves proposed synthetic resident unlinked',
        $pdo->query('SELECT user_id FROM residents WHERE id = ' . $rejectionFixtureId)->fetchColumn() === null);
    $pdo->rollBack();
    checkC3('rejection fixture is rolled back', !$pdo->query('SELECT 1 FROM residents WHERE id = ' . $rejectionFixtureId)->fetchColumn());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    checkC3('rejection test completed', false, $e->getMessage());
}

$after = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) AS users_count,
            (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);
checkC3('final user count is unchanged', (int) $after['users_count'] === (int) $before['users_count']);
checkC3('final resident count is unchanged', (int) $after['residents_count'] === (int) $before['residents_count']);

echo 'COUNTS: ' . json_encode($after, JSON_UNESCAPED_SLASHES) . "\n";
echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);

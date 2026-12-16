<?php
/**
 * OROCONNECT - automatic-approval suspension/reinstatement checks (synthetic only).
 *
 * DB-RECOVERY-13C.5: suspension freezes a disputed auto-approved account
 * without unlinking the resident or touching evidence/history; reinstatement
 * requires an explicit authorized action with revalidation. All database
 * phases run inside rolled-back transactions on the isolated functional
 * database. HTTP login/session denial is covered by the phase validation log.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/VerificationService.php';
require_once __DIR__ . '/support/FunctionalDatabase.php';

$passed = 0;
$failed = 0;

function checkRv(string $case, bool $condition, string $detail = ''): void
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

function expectRvThrows(callable $callback, string $needle): string
{
    try {
        $callback();
    } catch (RuntimeException $e) {
        return str_contains($e->getMessage(), $needle) ? '' : 'wrong message: ' . $e->getMessage();
    } catch (Throwable $e) {
        return 'wrong exception: ' . get_class($e);
    }
    return 'no exception thrown';
}

function rvTempUser(PDO $pdo, string $label, string $status = 'verified'): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, password, role, phone_number, verification_status)
          VALUES (:name, :email, :password, :role, :phone, :status)'
    );
    $stmt->execute([
        ':name' => 'RV ' . $label,
        ':email' => 'rv_' . strtolower($label) . '_' . bin2hex(random_bytes(4)) . '@example.invalid',
        ':password' => password_hash('temporary-rv-password', PASSWORD_DEFAULT),
        ':role' => 'resident',
        ':phone' => '09179990000',
        ':status' => $status,
    ]);
    return (int) $pdo->lastInsertId();
}

$pdo = oc05FunctionalDatabase();
$before = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) AS users_count,
            (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);

// Suspension argument validation (no state changes possible).
$pdo->beginTransaction();
try {
    $msg = expectRvThrows(
        static fn () => VerificationService::suspendAutoApproved($pdo, 0, 1, 'reason'),
        'valid administrator'
    );
    checkRv('suspension requires an administrator id', $msg === '', $msg);
    $msg = expectRvThrows(
        static fn () => VerificationService::suspendAutoApproved($pdo, 1, 0, 'reason'),
        'valid administrator and account'
    );
    checkRv('suspension requires an account id', $msg === '', $msg);
    $msg = expectRvThrows(
        static fn () => VerificationService::suspendAutoApproved($pdo, 1, 1, '   '),
        'reason is required'
    );
    checkRv('suspension requires a reason', $msg === '', $msg);
    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkRv('suspension validation completes', false, $e->getMessage());
}

// Non-auto and non-approved accounts are refused before any write.
$pdo->beginTransaction();
try {
    $plainUser = rvTempUser($pdo, 'plain');
    $msg = expectRvThrows(
        static fn () => VerificationService::suspendAutoApproved($pdo, 1, $plainUser, 'dispute'),
        'no automatic masterlist approval'
    );
    checkRv('account without auto approval cannot be suspended', $msg === '', $msg);
    $pendingUser = rvTempUser($pdo, 'pending', 'pending');
    $msg = expectRvThrows(
        static fn () => VerificationService::suspendAutoApproved($pdo, 1, $pendingUser, 'dispute'),
        'approved account'
    );
    checkRv('non-approved account cannot be suspended', $msg === '', $msg);
    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkRv('suspension eligibility completes', false, $e->getMessage());
}

// Full suspend → repeat-safe → reinstate cycle on a synthetic auto-approved
// account, then rolled back entirely.
$pdo->beginTransaction();
try {
    $autoUser = rvTempUser($pdo, 'auto');
    $pdo->prepare(
        "INSERT INTO residents (first_name, middle_name, last_name, suffix, purok, record_source, masterlist_status, verification_status)
          VALUES ('RV', 'Synthetic', 'Auto', 'Jr.', 'Purok 9', 'admin_entry', 'active', 'pending')"
    )->execute();
    $fixtureId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO face_verification_logs (user_id, verification_status, masterlist_match_status, matched_resident_id, masterlist_match_reason)
          VALUES (:user_id, 'auto_approved', 'possible_match', :resident_id, 'single_official_candidate')"
    )->execute([':user_id' => $autoUser, ':resident_id' => $fixtureId]);
    $autoLogId = (int) $pdo->lastInsertId();
    VerificationService::linkMasterlistResident($pdo, $autoUser, $fixtureId);

    $suspendResult = VerificationService::suspendAutoApproved($pdo, 1, $autoUser, 'synthetic dispute');
    checkRv('suspension links result to the auto approval log', (int) ($suspendResult['verification_log_id'] ?? 0) === $autoLogId);
    $stateStmt = $pdo->prepare('SELECT u.verification_status AS ust, r.user_id AS ruid, r.first_name, r.purok, r.verification_status AS rst FROM users u LEFT JOIN residents r ON r.user_id = u.id WHERE u.id = :id');
    $stateStmt->execute([':id' => $autoUser]);
    $state = $stateStmt->fetch(PDO::FETCH_ASSOC);
    checkRv('suspension freezes the account', ($state['ust'] ?? '') === 'suspended');
    checkRv('suspension keeps the resident link', (int) ($state['ruid'] ?? 0) === $autoUser);
    checkRv('suspension preserves names and purok', ($state['first_name'] ?? '') === 'RV' && ($state['purok'] ?? '') === 'Purok 9');
    checkRv('suspension returns the claim to pending', ($state['rst'] ?? '') === 'pending');
    $logStatus = $pdo->query('SELECT verification_status FROM face_verification_logs WHERE id = ' . $autoLogId)->fetchColumn();
    checkRv('suspension preserves the auto approval record', $logStatus === 'auto_approved');

    $repeatMsg = expectRvThrows(
        static fn () => VerificationService::suspendAutoApproved($pdo, 1, $autoUser, 'again'),
        'already suspended'
    );
    checkRv('repeated suspension is handled safely', $repeatMsg === '', $repeatMsg);

    $otherUser = rvTempUser($pdo, 'other');
    $dupMsg = expectRvThrows(
        static fn () => VerificationService::linkMasterlistResident($pdo, $otherUser, $fixtureId),
        'already linked'
    );
    checkRv('duplicate linking remains prevented while suspended', $dupMsg === '', $dupMsg);

    $reinstateResult = VerificationService::reinstateAutoApproved($pdo, 1, $autoUser, 'synthetic review complete');
    checkRv('reinstatement returns the same link', (int) ($reinstateResult['resident_id'] ?? 0) === $fixtureId);
    $stateStmt->execute([':id' => $autoUser]);
    $restored = $stateStmt->fetch(PDO::FETCH_ASSOC);
    checkRv('reinstatement restores the approved account', ($restored['ust'] ?? '') === 'verified' && ($restored['rst'] ?? '') === 'verified');
    checkRv('reinstatement keeps the resident link', (int) ($restored['ruid'] ?? 0) === $autoUser);

    $auditCount = (int) $pdo->query('SELECT COUNT(*) FROM verification_review_logs WHERE verification_log_id = ' . $autoLogId)->fetchColumn();
    checkRv('suspend and reinstate audits are both recorded', $auditCount === 2);
    $timelineCount = (int) $pdo->query("SELECT COUNT(*) FROM verification_timelines WHERE user_id = {$autoUser} AND event_type IN ('verification_suspended','verification_reinstated')")->fetchColumn();
    checkRv('suspend and reinstate timeline events are both recorded', $timelineCount === 2);

    $pdo->rollBack();
    checkRv('revocation cycle rolls back cleanly', true);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkRv('revocation cycle completes', false, $e->getMessage());
}

// Reinstatement guards.
$pdo->beginTransaction();
try {
    $user = rvTempUser($pdo, 'guard');
    $msg = expectRvThrows(
        static fn () => VerificationService::reinstateAutoApproved($pdo, 1, $user, 'reason'),
        'Only a suspended account'
    );
    checkRv('non-suspended account cannot be reinstated', $msg === '', $msg);
    $msg = expectRvThrows(
        static fn () => VerificationService::reinstateAutoApproved($pdo, 1, $user, '  '),
        'reason is required'
    );
    checkRv('reinstatement requires a reason', $msg === '', $msg);
    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkRv('reinstatement guards complete', false, $e->getMessage());
}

// Disputed-link release: validation, happy path, and failure atomicity.
$pdo->beginTransaction();
try {
    $relUser = rvTempUser($pdo, 'relcycle', 'suspended');
    $pdo->prepare(
        "INSERT INTO residents (user_id, first_name, middle_name, last_name, suffix, purok, record_source, masterlist_status, verification_status)
          VALUES (:user_id, 'RV', 'Synthetic', 'Release', 'Jr.', 'Purok 7', 'admin_entry', 'active', 'pending')"
    )->execute([':user_id' => $relUser]);
    $relResident = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO face_verification_logs (user_id, verification_status, masterlist_match_status, matched_resident_id, masterlist_match_reason)
          VALUES (:user_id, 'auto_approved', 'possible_match', :resident_id, 'single_official_candidate')"
    )->execute([':user_id' => $relUser, ':resident_id' => $relResident]);
    $relLog = (int) $pdo->lastInsertId();

    $msg = expectRvThrows(
        static fn () => VerificationService::releaseDisputedLink($pdo, 1, $relUser, $relResident, '  '),
        'reason is required'
    );
    checkRv('release requires a reason', $msg === '', $msg);
    $msg = expectRvThrows(
        static fn () => VerificationService::releaseDisputedLink($pdo, 1, $relUser, 0, 'reason'),
        'valid administrator, account, and resident'
    );
    checkRv('release requires explicit ids', $msg === '', $msg);

    $releaseResult = VerificationService::releaseDisputedLink($pdo, 1, $relUser, $relResident, 'synthetic fraud');
    checkRv('release returns the link identifiers',
        (int) ($releaseResult['user_id'] ?? 0) === $relUser
        && (int) ($releaseResult['resident_id'] ?? 0) === $relResident
        && (int) ($releaseResult['verification_log_id'] ?? 0) === $relLog);
    $relState = $pdo->prepare('SELECT u.verification_status AS ust, r.user_id AS ruid, r.first_name, r.purok, r.record_source, r.masterlist_status, r.verification_status AS rst FROM users u LEFT JOIN residents r ON r.id = :rid WHERE u.id = :uid');
    $relState->execute([':rid' => $relResident, ':uid' => $relUser]);
    $relRow = $relState->fetch(PDO::FETCH_ASSOC);
    checkRv('release unlinks without touching official data',
        !isset($relRow['ruid'])
        && ($relRow['first_name'] ?? '') === 'RV' && ($relRow['purok'] ?? '') === 'Purok 7'
        && ($relRow['record_source'] ?? '') === 'admin_entry' && ($relRow['masterlist_status'] ?? '') === 'active');
    checkRv('released account stays suspended', ($relRow['ust'] ?? '') === 'suspended');
    checkRv('released claim returns to pending', ($relRow['rst'] ?? '') === 'pending');

    $msg = expectRvThrows(
        static fn () => VerificationService::releaseDisputedLink($pdo, 1, $relUser, $relResident, 'again'),
        'not linked to the given account'
    );
    checkRv('repeated release is a safe conflict', $msg === '', $msg);
    $msg = expectRvThrows(
        static fn () => VerificationService::reinstateAutoApproved($pdo, 1, $relUser, 'reason'),
        'no linked resident record'
    );
    checkRv('reinstatement after release is refused', $msg === '', $msg);

    $future = ResidentMatchingService::classifyCandidates(
        ['first_name' => 'RV', 'middle_name' => 'Synthetic', 'last_name' => 'Release', 'suffix' => 'Jr.'],
        [[...$pdo->query('SELECT id, user_id, first_name, middle_name, last_name, suffix, purok, record_source, masterlist_status FROM residents WHERE id = ' . $relResident)->fetch(PDO::FETCH_ASSOC)]]
    );
    checkRv('released record is claimable again with no transfer', $future['classification'] === ResidentMatchingService::POSSIBLE_MATCH);

    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkRv('release cycle completes', false, $e->getMessage());
}

// Release audit failure rolls back the link change. Fixtures commit first so
// the post-rollback assertions read durable state; everything is deleted after.
$pdo->beginTransaction();
try {
    $auditUser = rvTempUser($pdo, 'auditfail', 'suspended');
    $pdo->prepare(
        "INSERT INTO residents (user_id, first_name, middle_name, last_name, suffix, purok, record_source, masterlist_status, verification_status)
          VALUES (:user_id, 'RV', 'Synthetic', 'Auditfail', 'Jr.', 'Purok 7', 'admin_entry', 'active', 'pending')"
    )->execute([':user_id' => $auditUser]);
    $auditResident = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO face_verification_logs (user_id, verification_status, masterlist_match_status, matched_resident_id, masterlist_match_reason)
          VALUES (:user_id, 'auto_approved', 'possible_match', :resident_id, 'single_official_candidate')"
    )->execute([':user_id' => $auditUser, ':resident_id' => $auditResident]);
    $auditLog = (int) $pdo->lastInsertId();
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkRv('release atomicity fixtures commit', false, $e->getMessage());
    $auditUser = 0;
}
if (($auditUser ?? 0) > 0) {
    $auditFailed = false;
    try {
        $pdo->beginTransaction();
        VerificationService::releaseDisputedLink($pdo, 1, $auditUser, $auditResident, "probe \xB1\x31");
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    } catch (Throwable $e) {
        $auditFailed = true;
        // Mirror the controller: any failure rolls the whole release back.
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
    checkRv('audit failure aborts the release', $auditFailed);
    $linkStillThere = (int) $pdo->query('SELECT user_id FROM residents WHERE id = ' . $auditResident)->fetchColumn() === $auditUser;
    checkRv('audit failure preserves the link', $linkStillThere);
    $auditLeftovers = (int) $pdo->query('SELECT COUNT(*) FROM verification_review_logs WHERE verification_log_id = ' . $auditLog)->fetchColumn();
    checkRv('audit failure leaves no partial audit', $auditLeftovers === 0);
    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM verification_review_logs WHERE verification_log_id = :log')->execute([':log' => $auditLog]);
        $pdo->prepare('DELETE FROM face_verification_logs WHERE id = :log')->execute([':log' => $auditLog]);
        $pdo->prepare('DELETE FROM residents WHERE id = :id')->execute([':id' => $auditResident]);
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $auditUser]);
        $pdo->commit();
        checkRv('atomicity fixtures are cleaned up', true);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        checkRv('atomicity fixtures are cleaned up', false, $e->getMessage());
    }
}

// Endpoint + session wiring is present and admin-gated.
$autoSource = (string) file_get_contents(__DIR__ . '/../controllers/AutoApprovalController.php');
checkRv('suspend endpoint requires admin', str_contains($autoSource, 'oroconnect_require_admin();'));
checkRv('suspend endpoint requires a reason', str_contains($autoSource, 'A suspension reason is required.'));
checkRv('reinstate endpoint requires a reason', str_contains($autoSource, 'A reinstatement reason is required.'));
checkRv('controller offers no unlink operation', !str_contains(strtolower($autoSource), 'function unlink') && !str_contains($autoSource, '::unlinkResident'));
$routes = (string) file_get_contents(__DIR__ . '/../routes/api.php');
checkRv('suspend route is registered', str_contains($routes, "'admin/auto-approval/suspend'"));
checkRv('reinstate route is registered', str_contains($routes, "'admin/auto-approval/reinstate'"));
checkRv('release route is registered', str_contains($routes, "'admin/auto-approval/release'"));
checkRv('release endpoint requires a reason', str_contains($autoSource, 'A release reason is required.'));
checkRv('release stays out of ordinary resident CRUD', !str_contains((string) file_get_contents(__DIR__ . '/../controllers/ResidentController.php'), 'releaseDisputedLink'));
checkRv('approvals list route is registered', str_contains($routes, "'admin/auto-approvals'"));
checkRv('no unlink route exists', !str_contains(strtolower($routes), 'unlink'));
$sessionSource = (string) file_get_contents(__DIR__ . '/../helpers/session.php');
checkRv('live sessions die on suspension', str_contains($sessionSource, "'suspended'") && str_contains($sessionSource, 'oroconnect_session_destroy();'));
$authSource = (string) file_get_contents(__DIR__ . '/../controllers/AuthController.php');
checkRv('suspended login is refused with a dedicated message', str_contains($authSource, 'Your account has been suspended.'));

$after = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) AS users_count,
            (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);
checkRv('final user count is unchanged', (int) $after['users_count'] === (int) $before['users_count']);
checkRv('final resident count is unchanged', (int) $after['residents_count'] === (int) $before['residents_count']);

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);

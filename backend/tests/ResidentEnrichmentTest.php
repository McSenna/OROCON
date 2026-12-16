<?php
/**
 * OROCONNECT - controlled masterlist enrichment checks (synthetic only).
 *
 * DB-RECOVERY-13D.2: fill-if-blank updates from the immutable registration
 * snapshot for the six-field allowlist only. Identity fields, Purok, system
 * columns, evidence, and ID numbers are never touched. Manual approvals apply;
 * automatic name-only approvals propose. All database phases run inside
 * rolled-back transactions on the isolated functional database, except the
 * explicitly cleaned-up atomicity fixtures.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/ResidentEnrichmentService.php';

$passed = 0;
$failed = 0;

function checkEn(string $case, bool $condition, string $detail = ''): void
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

function expectEnThrows(callable $callback, string $needle): string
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

function enTempUser(PDO $pdo, string $label, string $status = 'verified'): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, password, role, phone_number, verification_status)
          VALUES (:name, :email, :password, :role, :phone, :status)'
    );
    $stmt->execute([
        ':name' => 'EN ' . $label,
        ':email' => 'en_' . strtolower($label) . '_' . bin2hex(random_bytes(4)) . '@example.invalid',
        ':password' => password_hash('temporary-en-password', PASSWORD_DEFAULT),
        ':role' => 'resident',
        ':phone' => '09179990000',
        ':status' => $status,
    ]);
    return (int) $pdo->lastInsertId();
}

/**
 * @param array<string, mixed> $residentCols column => value for the official row
 * @return array{user_id:int, resident_id:int, log_id:int}
 */
function enFixture(PDO $pdo, string $label, array $residentCols, bool $nameOnly = false): array
{
    $userId = enTempUser($pdo, $label);
    $columns = ['user_id' => $userId] + $residentCols
        + ['record_source' => 'admin_entry', 'masterlist_status' => 'active', 'verification_status' => 'verified'];
    $names = implode(', ', array_keys($columns));
    $placeholders = implode(', ', array_map(static fn (string $c): string => ':' . $c, array_keys($columns)));
    $stmt = $pdo->prepare("INSERT INTO residents ({$names}) VALUES ({$placeholders})");
    $stmt->execute(array_combine(
        array_map(static fn (string $c): string => ':' . $c, array_keys($columns)),
        array_values($columns)
    ));
    $residentId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO face_verification_logs (user_id, verification_status, masterlist_match_status, matched_resident_id, masterlist_match_reason)
          VALUES (:user_id, :status, 'possible_match', :resident_id, 'single_official_candidate')"
    )->execute([':user_id' => $userId, ':resident_id' => $residentId, ':status' => $nameOnly ? 'auto_approved' : 'manually_approved']);
    return ['user_id' => $userId, 'resident_id' => $residentId, 'log_id' => (int) $pdo->lastInsertId()];
}

function enSnapshot(array $overrides = []): array
{
    return array_merge([
        'birthdate' => '1990-05-06',
        'place_of_birth' => 'Legazpi City',
        'gender' => 'Female',
        'house_no' => '18-B',
        'address' => 'Oro Site, Legazpi City',
        'phone_number' => '09171112222',
    ], $overrides);
}

function enContext(int $userId, int $logId, string $method, string $mode, ?int $adminId = 1): array
{
    return [
        'user_id' => $userId,
        'verification_log_id' => $logId,
        'admin_id' => $method === 'automatic' ? null : $adminId,
        'approval_method' => $method,
        'mode' => $mode,
    ];
}

function txnEn(callable $fn): void
{
    global $pdo;
    $pdo->beginTransaction();
    try {
        $fn();
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

$pdo = getDatabase();
$before = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) AS users_count,
            (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);

// 1: manual approval fills missing fields with applied history.
try {
    txnEn(static function () use ($pdo): void {
        $fix = enFixture($pdo, 'apply', [
            'first_name' => 'EN', 'middle_name' => 'Synthetic', 'last_name' => 'Apply', 'suffix' => 'Jr.', 'purok' => 'Purok 9',
        ]);
        $result = ResidentEnrichmentService::enrichFromSnapshot(
            $pdo, $fix['resident_id'], enSnapshot(), enContext($fix['user_id'], $fix['log_id'], 'manual', 'apply')
        );
        checkEn('manual approval fills all six blank fields', count($result['applied']) === 6 && $result['proposed'] === [] && $result['conflicts'] === []);
        $row = $pdo->query('SELECT birthdate, place_of_birth, gender, house_no, address, contact_number FROM residents WHERE id = ' . $fix['resident_id'])->fetch(PDO::FETCH_ASSOC);
        checkEn('filled values match the snapshot', ($row['birthdate'] ?? '') === '1990-05-06'
            && ($row['place_of_birth'] ?? '') === 'Legazpi City' && ($row['gender'] ?? '') === 'Female'
            && ($row['house_no'] ?? '') === '18-B' && ($row['address'] ?? '') === 'Oro Site, Legazpi City'
            && ($row['contact_number'] ?? '') === '09171112222');
        $applied = (int) $pdo->query("SELECT COUNT(*) FROM resident_field_history WHERE resident_id = {$fix['resident_id']} AND status = 'applied' AND applied = 1")->fetchColumn();
        checkEn('applied history rows are recorded', $applied === 6);
    });
} catch (Throwable $e) {
    checkEn('manual fill completes', false, $e->getMessage());
}

// 2/3: matching values untouched; conflicts preserved with conflict rows.
try {
    txnEn(static function () use ($pdo): void {
        $fix = enFixture($pdo, 'conflict', [
            'first_name' => 'EN', 'middle_name' => 'Synthetic', 'last_name' => 'Conflict', 'suffix' => 'Jr.', 'purok' => 'Purok 9',
            'birthdate' => '1990-05-06', 'address' => 'Old Official Address', 'contact_number' => '09170000000',
        ]);
        $result = ResidentEnrichmentService::enrichFromSnapshot(
            $pdo, $fix['resident_id'], enSnapshot(), enContext($fix['user_id'], $fix['log_id'], 'manual', 'apply')
        );
        checkEn('matching birthdate is preserved without history', in_array('birthdate', $result['skipped'], true));
        checkEn('conflicting address and contact become conflict proposals',
            in_array('address', $result['conflicts'], true) && in_array('contact_number', $result['conflicts'], true));
        $row = $pdo->query('SELECT address, contact_number, place_of_birth FROM residents WHERE id = ' . $fix['resident_id'])->fetch(PDO::FETCH_ASSOC);
        checkEn('official conflicting values are preserved',
            ($row['address'] ?? '') === 'Old Official Address' && ($row['contact_number'] ?? '') === '09170000000');
        checkEn('blank gender still fills alongside conflicts', in_array('gender', $result['applied'], true));
        $conflicts = (int) $pdo->query("SELECT COUNT(*) FROM resident_field_history WHERE resident_id = {$fix['resident_id']} AND status = 'conflict' AND applied = 0")->fetchColumn();
        checkEn('conflict history rows are recorded unapplied', $conflicts === 2);
    });
} catch (Throwable $e) {
    checkEn('conflict handling completes', false, $e->getMessage());
}

// 4/15: adversarial snapshot cannot touch identity, Purok, or evidence.
try {
    txnEn(static function () use ($pdo): void {
        $fix = enFixture($pdo, 'adversarial', [
            'first_name' => 'EN', 'middle_name' => 'Synthetic', 'last_name' => 'Adversarial', 'suffix' => 'Jr.', 'purok' => 'Purok 9',
        ]);
        $evil = array_merge(enSnapshot(), [
            'first_name' => 'HACKED', 'middle_name' => 'HACKED', 'last_name' => 'HACKED', 'suffix' => 'Sr.',
            'purok' => 'Purok 99', 'record_source' => 'online_registration', 'masterlist_status' => 'inactive',
            'verification_status' => 'verified', 'id_number' => 'ID-999', 'user_id' => 1,
        ]);
        ResidentEnrichmentService::enrichFromSnapshot(
            $pdo, $fix['resident_id'], $evil, enContext($fix['user_id'], $fix['log_id'], 'manual', 'apply')
        );
        $row = $pdo->query('SELECT first_name, middle_name, last_name, suffix, purok, record_source, masterlist_status FROM residents WHERE id = ' . $fix['resident_id'])->fetch(PDO::FETCH_ASSOC);
        checkEn('official names and Purok are immutable',
            ($row['first_name'] ?? '') === 'EN' && ($row['last_name'] ?? '') === 'Adversarial'
            && ($row['suffix'] ?? '') === 'Jr.' && ($row['purok'] ?? '') === 'Purok 9');
        checkEn('system columns are immutable',
            ($row['record_source'] ?? '') === 'admin_entry' && ($row['masterlist_status'] ?? '') === 'active');
        $forbidden = (int) $pdo->query("SELECT COUNT(*) FROM resident_field_history WHERE resident_id = {$fix['resident_id']} AND field_name NOT IN ('birthdate','place_of_birth','gender','house_no','address','contact_number')")->fetchColumn();
        checkEn('no history rows exist outside the allowlist', $forbidden === 0);
    });
} catch (Throwable $e) {
    checkEn('adversarial input handling completes', false, $e->getMessage());
}

// 9/10: suspended or unlinked claimants cannot enrich.
try {
    txnEn(static function () use ($pdo): void {
        $fix = enFixture($pdo, 'suspended', [
            'first_name' => 'EN', 'middle_name' => 'Synthetic', 'last_name' => 'Suspended', 'suffix' => 'Jr.', 'purok' => 'Purok 9',
        ]);
        $pdo->prepare("UPDATE users SET verification_status = 'suspended' WHERE id = :id")->execute([':id' => $fix['user_id']]);
        $msg = '';
        try {
            ResidentEnrichmentService::enrichFromSnapshot(
                $pdo, $fix['resident_id'], enSnapshot(), enContext($fix['user_id'], $fix['log_id'], 'manual', 'apply')
            );
        } catch (RuntimeException $e) {
            $msg = $e->getMessage();
        }
        checkEn('suspended accounts cannot enrich', str_contains($msg, 'suspended'));
        $other = enTempUser($pdo, 'stranger');
        $msg2 = '';
        try {
            ResidentEnrichmentService::enrichFromSnapshot(
                $pdo, $fix['resident_id'], enSnapshot(), enContext($other, $fix['log_id'], 'manual', 'apply')
            );
        } catch (RuntimeException $e) {
            $msg2 = $e->getMessage();
        }
        checkEn('released-link strangers cannot enrich', str_contains($msg2, 'no longer linked'));
    });
} catch (Throwable $e) {
    checkEn('suspension guards complete', false, $e->getMessage());
}

// 11: retry idempotency (same operation twice records nothing new).
try {
    txnEn(static function () use ($pdo): void {
        $fix = enFixture($pdo, 'idempotent', [
            'first_name' => 'EN', 'middle_name' => 'Synthetic', 'last_name' => 'Idempotent', 'suffix' => 'Jr.', 'purok' => 'Purok 9',
        ], true);
        $ctx = enContext($fix['user_id'], $fix['log_id'], 'automatic', 'propose');
        $first = ResidentEnrichmentService::enrichFromSnapshot($pdo, $fix['resident_id'], enSnapshot(), $ctx);
        $second = ResidentEnrichmentService::enrichFromSnapshot($pdo, $fix['resident_id'], enSnapshot(), $ctx);
        checkEn('first pass proposes all blank fields', count($first['proposed']) === 6);
        checkEn('retry proposes nothing new', $second['proposed'] === [] && $second['conflicts'] === [] && $second['applied'] === []);
        $total = (int) $pdo->query("SELECT COUNT(*) FROM resident_field_history WHERE resident_id = {$fix['resident_id']}")->fetchColumn();
        checkEn('no duplicate proposals on retry', $total === 6);
    });
} catch (Throwable $e) {
    checkEn('idempotency completes', false, $e->getMessage());
}

// 5/6/7: decide approve, reject, and stale-supersede flows.
try {
    txnEn(static function () use ($pdo): void {
        $fix = enFixture($pdo, 'decide', [
            'first_name' => 'EN', 'middle_name' => 'Synthetic', 'last_name' => 'Decide', 'suffix' => 'Jr.', 'purok' => 'Purok 9',
        ]);
        ResidentEnrichmentService::enrichFromSnapshot(
            $pdo, $fix['resident_id'], enSnapshot(), enContext($fix['user_id'], $fix['log_id'], 'manual', 'propose')
        );
        $pendingId = (int) $pdo->query("SELECT id FROM resident_field_history WHERE resident_id = {$fix['resident_id']} AND field_name = 'address'")->fetchColumn();
        $approved = ResidentEnrichmentService::decideProposal($pdo, 1, $pendingId, true, 'synthetic review: matches ID');
        checkEn('administrator approves a proposal', ($approved['outcome'] ?? '') === 'applied');
        $after = $pdo->query('SELECT address FROM residents WHERE id = ' . $fix['resident_id'])->fetchColumn();
        checkEn('approved value lands on the official row', ($after ?? '') === 'Oro Site, Legazpi City');
        $rejectId = (int) $pdo->query("SELECT id FROM resident_field_history WHERE resident_id = {$fix['resident_id']} AND field_name = 'gender'")->fetchColumn();
        $rejected = ResidentEnrichmentService::decideProposal($pdo, 1, $rejectId, false, 'synthetic review: unclear scan');
        checkEn('administrator rejects a proposal', ($rejected['outcome'] ?? '') === 'rejected');
        checkEn('rejected value never lands', ($pdo->query('SELECT gender FROM residents WHERE id = ' . $fix['resident_id'])->fetchColumn() ?? '') === '');
        // Stale: official value moves under the proposal, then decide.
        $staleId = (int) $pdo->query("SELECT id FROM resident_field_history WHERE resident_id = {$fix['resident_id']} AND field_name = 'house_no'")->fetchColumn();
        $pdo->prepare('UPDATE residents SET house_no = :v WHERE id = :id')->execute([':v' => 'Newer Official 44', ':id' => $fix['resident_id']]);
        $stale = ResidentEnrichmentService::decideProposal($pdo, 1, $staleId, true, 'synthetic late approval');
        checkEn('stale proposal cannot overwrite a newer value', ($stale['outcome'] ?? '') === 'stale');
        checkEn('newer official value survives', ($pdo->query('SELECT house_no FROM residents WHERE id = ' . $fix['resident_id'])->fetchColumn() ?? '') === 'Newer Official 44');
        // Decided proposals cannot be decided again.
        $msg = expectEnThrows(
            static function () use ($pdo, $pendingId): void {
                ResidentEnrichmentService::decideProposal($pdo, 1, $pendingId, true, 'again');
            },
            'already been decided'
        );
        checkRvAlias($msg);
    });
} catch (Throwable $e) {
    checkEn('decide flows complete', false, $e->getMessage());
}

function checkRvAlias(string $msg): void
{
    checkEn('decided proposals cannot be re-decided', $msg === '', $msg);
}

// 12: audit failure rolls the whole enrichment back (invalid UTF-8 poisons history).
$pdo->beginTransaction();
try {
    $atomicUser = enTempUser($pdo, 'atomic');
    $pdo->prepare(
        "INSERT INTO residents (user_id, first_name, middle_name, last_name, suffix, purok, record_source, masterlist_status, verification_status)
          VALUES (:user_id, 'EN', 'Synthetic', 'Atomic', 'Jr.', 'Purok 9', 'admin_entry', 'active', 'verified')"
    )->execute([':user_id' => $atomicUser]);
    $atomicResident = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO face_verification_logs (user_id, verification_status, masterlist_match_status, matched_resident_id, masterlist_match_reason)
          VALUES (:user_id, 'manually_approved', 'possible_match', :resident_id, 'single_official_candidate')"
    )->execute([':user_id' => $atomicUser, ':resident_id' => $atomicResident]);
    $atomicLog = (int) $pdo->lastInsertId();
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkEn('atomicity fixtures commit', false, $e->getMessage());
    $atomicUser = 0;
}
if (($atomicUser ?? 0) > 0) {
    $atomicFailed = false;
    try {
        $pdo->beginTransaction();
        ResidentEnrichmentService::enrichFromSnapshot(
            $pdo, $atomicResident,
            ['birthdate' => '1990-05-06', 'address' => "poison \xB1\x31"],
            enContext($atomicUser, $atomicLog, 'manual', 'apply')
        );
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    } catch (Throwable $e) {
        // Rejecting assurance is not evidence of a history-storage rollback.
        $atomicFailed = $e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1366;
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
    checkEn('history failure aborts enrichment', $atomicFailed);
    $birthAfter = $pdo->query('SELECT birthdate FROM residents WHERE id = ' . $atomicResident)->fetchColumn();
    checkEn('history failure rolls back applied fields', $birthAfter === null);
    $historyLeft = (int) $pdo->query('SELECT COUNT(*) FROM resident_field_history WHERE resident_id = ' . $atomicResident)->fetchColumn();
    checkEn('history failure leaves no partial history', $historyLeft === 0);
    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM resident_field_history WHERE resident_id = :id')->execute([':id' => $atomicResident]);
        $pdo->prepare('DELETE FROM face_verification_logs WHERE id = :id')->execute([':id' => $atomicLog]);
        $pdo->prepare('DELETE FROM residents WHERE id = :id')->execute([':id' => $atomicResident]);
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $atomicUser]);
        $pdo->commit();
        checkEn('atomicity fixtures are cleaned up', true);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        checkEn('atomicity fixtures are cleaned up', false, $e->getMessage());
    }
}

// 14: no duplicate residents from enrichment paths.
$after = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM users) AS users_count,
            (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);
checkEn('final user count is unchanged', (int) $after['users_count'] === (int) $before['users_count']);
checkEn('final resident count is unchanged', (int) $after['residents_count'] === (int) $before['residents_count']);

// Wiring: approval integrations call enrichment; suspend/reinstate/release never do.
$reviewSource = (string) file_get_contents(__DIR__ . '/../controllers/VerificationReviewController.php');
checkEn('manual approval enriches after linking', str_contains($reviewSource, 'ResidentEnrichmentService::enrichFromSnapshot'));
$authSource = (string) file_get_contents(__DIR__ . '/../controllers/AuthController.php');
checkEn('automatic approval proposes without updating', str_contains($authSource, "'mode' => 'propose'"));
$serviceSource = (string) file_get_contents(__DIR__ . '/../services/VerificationService.php');
checkEn('suspension path never enriches', !str_contains($serviceSource, 'enrichFromSnapshot'));
$routes = (string) file_get_contents(__DIR__ . '/../routes/api.php');
checkEn('proposal approve route is registered', str_contains($routes, "'admin/enrichment/approve'"));
checkEn('proposal reject route is registered', str_contains($routes, "'admin/enrichment/reject'"));
checkEn('proposal list route is registered', str_contains($routes, "'admin/enrichment-proposals'"));

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);

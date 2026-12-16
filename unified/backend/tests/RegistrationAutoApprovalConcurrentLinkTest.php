<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/../services/VerificationService.php';

$pdoA = oc05FunctionalDatabase();
$config = oroconnect_func_load_config();
$pdoB = new PDO(
    'mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
    $config['db_user'],
    $config['db_pass'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);
$identity = $pdoB->query(
    'SELECT DATABASE() AS database_name, @@port AS port, @@datadir AS data_directory'
)->fetch(PDO::FETCH_ASSOC);
if (($identity['database_name'] ?? null) !== 'oroconnect_func_test'
    || (int) ($identity['port'] ?? 0) !== 3307
    || strtolower(str_replace('\\', '/', (string) ($identity['data_directory'] ?? '')))
        !== 'c:/users/user/documents/oroconnect_recovery_isolated_3307/data/'
) {
    throw new RuntimeException('Second synthetic connection identity refused.');
}

$token = bin2hex(random_bytes(8));
$candidateId = null;
$userAId = null;
$userBId = null;
$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$checks;
    echo 'PASS: ' . $label . PHP_EOL;
};

try {
    $insertUser = $pdoA->prepare(
        "INSERT INTO users (name, email, password, role, phone_number, verification_status)
         VALUES (:name, :email, :password, 'resident', :phone, 'pending')"
    );
    foreach (['a', 'b'] as $suffix) {
        $insertUser->execute([
            ':name' => 'Synthetic Link Race',
            ':email' => "link-race-{$suffix}-{$token}@example.invalid",
            ':password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
            ':phone' => '09170000000',
        ]);
        if ($suffix === 'a') {
            $userAId = (int) $pdoA->lastInsertId();
        } else {
            $userBId = (int) $pdoA->lastInsertId();
        }
    }

    $insertCandidate = $pdoA->prepare(
        "INSERT INTO residents
            (first_name, middle_name, last_name, suffix, record_source, masterlist_status, verification_status)
         VALUES ('Synthetic', 'Link', :last_name, '', 'admin_entry', 'active', 'pending')"
    );
    $insertCandidate->execute([':last_name' => 'Race' . $token]);
    $candidateId = (int) $pdoA->lastInsertId();

    $pdoB->exec('SET SESSION innodb_lock_wait_timeout = 2');
    $pdoA->beginTransaction();
    VerificationService::linkMasterlistResident($pdoA, $userAId, $candidateId);
    VerificationService::syncNameOnlyAccountApproval($pdoA, $userAId, 'Synthetic name-only approval.');

    $pdoB->beginTransaction();
    $competingLinkBlocked = false;
    try {
        VerificationService::linkMasterlistResident($pdoB, $userBId, $candidateId);
    } catch (PDOException $e) {
        $competingLinkBlocked = (int) ($e->errorInfo[1] ?? 0) === 1205;
    } finally {
        if ($pdoB->inTransaction()) {
            $pdoB->rollBack();
        }
    }
    $check($competingLinkBlocked, 'a competing account cannot link while the first approval holds the resident row lock');

    $pdoA->commit();
    $pdoB->beginTransaction();
    $conflictRejected = false;
    try {
        VerificationService::linkMasterlistResident($pdoB, $userBId, $candidateId);
    } catch (RuntimeException $e) {
        $conflictRejected = str_contains($e->getMessage(), 'already linked');
    } finally {
        if ($pdoB->inTransaction()) {
            $pdoB->rollBack();
        }
    }
    $check($conflictRejected, 'the losing registration is rejected after the first account commits its link');

    $state = $pdoA->prepare(
        'SELECT r.user_id AS linked_user_id,
                (SELECT verification_status FROM users WHERE id = :user_a) AS status_a,
                (SELECT verification_status FROM users WHERE id = :user_b) AS status_b,
                (SELECT COUNT(*) FROM residents WHERE user_id = :user_b_count) AS resident_rows_b
         FROM residents r WHERE r.id = :resident_id'
    );
    $state->execute([
        ':user_a' => $userAId,
        ':user_b' => $userBId,
        ':user_b_count' => $userBId,
        ':resident_id' => $candidateId,
    ]);
    $result = $state->fetch(PDO::FETCH_ASSOC);
    $check(
        (int) $result['linked_user_id'] === $userAId
            && $result['status_a'] === 'verified'
            && $result['status_b'] === 'pending'
            && (int) $result['resident_rows_b'] === 0,
        'the concurrent outcome has one link and no approval for the losing account'
    );
} finally {
    foreach ([$pdoA, $pdoB] as $pdo) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
    if ($candidateId !== null) {
        $pdoA->prepare('DELETE FROM residents WHERE id = :id')->execute([':id' => $candidateId]);
    }
    foreach ([$userAId, $userBId] as $userId) {
        if ($userId !== null) {
            $pdoA->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $userId]);
        }
    }
}

echo "{$checks} synthetic masterlist-link concurrency checks passed; fixtures removed." . PHP_EOL;

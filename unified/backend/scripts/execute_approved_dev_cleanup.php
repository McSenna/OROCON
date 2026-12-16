<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/MaintenanceScript.php';
if (!MaintenanceScript::enter(__FILE__, true, true)) {
    return;
}

require_once __DIR__ . '/../config/database.php';

const APPROVED_MANIFEST_SHA256 = 'BFF292A6D726164EA792C9281819F17EA28A5EFE11FD3932AD288E428E66A69F';
const CLEANUP_LOCK_NAME = 'oroconnect_dev_test_cleanup_20261008';

/** @return array<string, string> */
function cleanupArguments(array $argv): array
{
    $options = getopt('', ['manifest:', 'manifest-sha256:', 'backup:', 'backup-sha256:']);
    foreach (['manifest', 'manifest-sha256', 'backup', 'backup-sha256'] as $required) {
        if (!isset($options[$required]) || !is_string($options[$required])) {
            throw new InvalidArgumentException('Required option missing: --' . $required);
        }
    }

    return [
        'manifest' => $options['manifest'],
        'manifest_sha256' => strtoupper($options['manifest-sha256']),
        'backup' => $options['backup'],
        'backup_sha256' => strtoupper($options['backup-sha256']),
    ];
}

function cleanupRequire(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return list<int> */
function intList(mixed $value): array
{
    if (!is_array($value)) {
        return [];
    }
    return array_values(array_map('intval', $value));
}

/** @param list<int> $left @param list<int> $right */
function assertSameIds(array $left, array $right, string $label): void
{
    sort($left, SORT_NUMERIC);
    sort($right, SORT_NUMERIC);
    cleanupRequire($left === $right, $label . ' ID set differs from the approved manifest.');
}

/** @param list<int> $ids @return list<int> */
function selectIds(PDO $pdo, string $table, array $ids, bool $lockRows = false): array
{
    if ($ids === []) {
        return [];
    }
    cleanupRequire((bool) preg_match('/^[a-z_]+$/', $table), 'Invalid table name.');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = 'SELECT id FROM `' . $table . '` WHERE id IN (' . $placeholders . ') ORDER BY id';
    if ($lockRows) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($ids);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function countTable(PDO $pdo, string $table): int
{
    cleanupRequire((bool) preg_match('/^[a-z_]+$/', $table), 'Invalid table name.');

    return (int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
}

/** @return array<string, int> */
function tableCounts(PDO $pdo): array
{
    $tables = $pdo->query(
        "SELECT table_name FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'
         ORDER BY table_name"
    )->fetchAll(PDO::FETCH_COLUMN);
    $counts = [];
    foreach ($tables as $table) {
        $counts[(string) $table] = countTable($pdo, (string) $table);
    }

    return $counts;
}

/** @param list<int> $ids */
function deleteExplicitIds(PDO $pdo, string $table, array $ids): int
{
    if ($ids === []) {
        return 0;
    }
    cleanupRequire((bool) preg_match('/^[a-z_]+$/', $table), 'Invalid table name.');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare('DELETE FROM `' . $table . '` WHERE id IN (' . $placeholders . ')');
    $stmt->execute($ids);

    return $stmt->rowCount();
}

/**
 * @param list<int> $ids
 * @return list<array<string, mixed>>
 */
function rowsForIds(PDO $pdo, string $table, array $ids, string $columns = '*', bool $lockRows = false): array
{
    if ($ids === []) {
        return [];
    }
    cleanupRequire((bool) preg_match('/^[a-z_]+$/', $table), 'Invalid table name.');
    cleanupRequire((bool) preg_match('/^(?:\*|[a-z_]+(?:\s*,\s*[a-z_]+)*)$/', $columns), 'Invalid column list.');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = 'SELECT ' . $columns . ' FROM `' . $table . '` WHERE id IN (' . $placeholders . ') ORDER BY id';
    if ($lockRows) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($ids);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** @param list<int> $targetIds @return list<int> */
function notificationDeleteOrder(PDO $pdo, array $targetIds): array
{
    if ($targetIds === []) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
    $stmt = $pdo->prepare(
        'SELECT id, retry_of_id FROM notification_logs WHERE id IN (' . $placeholders . ')'
    );
    $stmt->execute($targetIds);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    cleanupRequire(count($rows) === count($targetIds), 'Notification target rows changed.');
    $targetSet = array_fill_keys($targetIds, true);
    $parentById = [];
    foreach ($rows as $row) {
        $parent = $row['retry_of_id'] === null ? 0 : (int) $row['retry_of_id'];
        if ($parent > 0 && !isset($targetSet[$parent])) {
            throw new RuntimeException('A notification target has a retry parent outside the approved deletion set.');
        }
        $parentById[(int) $row['id']] = $parent;
    }

    $depths = [];
    $visiting = [];
    $depth = static function (int $id) use (&$depth, &$depths, &$visiting, $parentById): int {
        if (isset($depths[$id])) {
            return $depths[$id];
        }
        if (isset($visiting[$id])) {
            throw new RuntimeException('Notification retry cycle detected.');
        }
        $visiting[$id] = true;
        $parent = $parentById[$id] ?? 0;
        $depths[$id] = $parent > 0 ? $depth($parent) + 1 : 0;
        unset($visiting[$id]);

        return $depths[$id];
    };
    foreach ($targetIds as $id) {
        $depth($id);
    }
    usort($targetIds, static fn (int $left, int $right): int =>
        ($depths[$right] <=> $depths[$left]) ?: ($right <=> $left)
    );

    return $targetIds;
}

function countFileReferences(PDO $pdo, string $relativePath): int
{
    $references = [
        ['face_verification_logs', 'selfie_path'],
        ['face_verification_logs', 'government_id_path'],
        ['ocr_logs', 'image_path'],
        ['complaints', 'image'],
        ['users', 'profile_photo'],
        ['residents', 'face_image'],
    ];
    $count = 0;
    foreach ($references as [$table, $column]) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM `' . $table . '` WHERE `' . $column . '` = :path');
        $stmt->execute([':path' => $relativePath]);
        $count += (int) $stmt->fetchColumn();
    }

    return $count;
}

/** @return array<string, mixed> */
function executeApprovedCleanup(array $options): array
{
    cleanupRequire(strtolower($options['manifest_sha256']) === strtolower(APPROVED_MANIFEST_SHA256), 'Manifest checksum is not the explicitly approved checksum.');
    cleanupRequire(is_file($options['manifest']), 'Approved manifest file is missing.');
    cleanupRequire(strtolower((string) hash_file('sha256', $options['manifest'])) === strtolower(APPROVED_MANIFEST_SHA256), 'Manifest checksum mismatch.');
    cleanupRequire(is_file($options['backup']), 'Fresh backup file is missing.');
    cleanupRequire(strtolower((string) hash_file('sha256', $options['backup'])) === strtolower($options['backup_sha256']), 'Backup checksum mismatch.');
    cleanupRequire(filesize($options['backup']) > 1024, 'Backup file is unexpectedly small.');
    $repoRoot = realpath(dirname(__DIR__, 2));
    $backupRealPath = realpath($options['backup']);
    cleanupRequire($repoRoot !== false && $backupRealPath !== false
        && !str_starts_with(strtolower($backupRealPath), strtolower($repoRoot . DIRECTORY_SEPARATOR)),
        'Backup must be outside the repository.');

    $manifest = json_decode((string) file_get_contents($options['manifest']), true, 512, JSON_THROW_ON_ERROR);
    cleanupRequire(($manifest['mode'] ?? null) === 'dry_run_only', 'Manifest mode is not dry-run.');
    cleanupRequire(($manifest['database_write_performed'] ?? true) === false, 'Manifest indicates writes were performed.');
    cleanupRequire(($manifest['backup_created'] ?? true) === false, 'Unexpected backup field in approved dry-run manifest.');

    $approvedUsers = [3,4,5,6,7,8,9,10,11,12,13,16,18,19,31,32,33,34,35,36,37,39,391,392];
    $approvedResidents = [12,13,14,15,16,17,18,20,22,293];
    assertSameIds(intList($manifest['target_account_ids'] ?? null), $approvedUsers, 'Resident account');
    assertSameIds(intList($manifest['target_resident_ids'] ?? null), $approvedResidents, 'Resident profile');
    cleanupRequire(!in_array(1, $approvedUsers, true), 'Admin account ID 1 is targeted.');

    $expectedCounts = [
        'users' => 24,
        'residents' => 10,
        'appointments' => 14,
        'complaints' => 11,
        'document_requests' => 26,
        'document_request_status_log' => 11,
        'business_clearance_details' => 1,
        'face_verification_logs' => 4,
        'verification_review_logs' => 0,
        'verification_timelines' => 58,
        'notification_logs' => 140,
        'user_notifications' => 45,
        'ocr_logs' => 1,
        'rate_limit_events' => 12,
        'admin_login_otps' => 0,
        'registration_submissions' => 0,
        'scheduled_notifications' => 0,
        'admin_action_audit_logs' => 0,
    ];
    $expectedAfter = [
        'users' => 1,
        'residents' => 0,
        'appointments' => 0,
        'complaints' => 0,
        'document_requests' => 0,
        'document_request_status_log' => 0,
        'business_clearance_details' => 0,
        'face_verification_logs' => 12,
        'verification_review_logs' => 18,
        'verification_timelines' => 6,
        'notification_logs' => 148,
        'user_notifications' => 0,
        'ocr_logs' => 1,
        'rate_limit_events' => 37,
        'admin_login_otps' => 29,
        'registration_submissions' => 0,
        'scheduled_notifications' => 0,
        'admin_action_audit_logs' => 32,
    ];
    $deleteSets = $manifest['delete_candidate_ids_by_table'] ?? [];
    $sum = 0;
    foreach ($expectedCounts as $table => $expectedCount) {
        $ids = intList($deleteSets[$table] ?? []);
        cleanupRequire(count($ids) === $expectedCount, 'Approved target count mismatch for ' . $table . '.');
        cleanupRequire(count(array_unique($ids)) === count($ids), 'Duplicate target IDs in ' . $table . '.');
        cleanupRequire((int) ($manifest['proposed_database_delete_counts'][$table] ?? -1) === $expectedCount,
            'Manifest deletion count mismatch for ' . $table . '.');
        cleanupRequire((int) ($manifest['expected_table_counts_after_approved_cleanup'][$table] ?? -1) === $expectedAfter[$table],
            'Manifest remaining count mismatch for ' . $table . '.');
        $sum += $expectedCount;
    }
    cleanupRequire($sum === 357, 'Approved deletion total is not 357.');

    assertSameIds(intList($manifest['preserve']['admin_accounts'] ?? []), [1], 'Preserved admin');
    cleanupRequire(count($manifest['preserve']['verification_review_log_ids'] ?? []) === 18, 'Review history count mismatch.');
    assertSameIds(intList($manifest['preserve']['face_verification_log_ids_required_by_review_audit'] ?? []),
        [1,2,4,7,8,16,17,18,19,21,116,117], 'Review parent face log');
    cleanupRequire(count($manifest['preserve']['admin_action_audit_log_ids'] ?? []) === 32, 'Admin audit count mismatch.');
    assertSameIds(intList($manifest['confirmed_admin_demo_transactions']['appointment_ids'] ?? []), [1,2,3], 'Admin demo appointment');
    assertSameIds(intList($manifest['confirmed_admin_demo_transactions']['complaint_ids'] ?? []), [1], 'Admin demo complaint');
    assertSameIds(intList($manifest['confirmed_admin_demo_transactions']['matching_notification_log_ids'] ?? []), [142,143], 'Admin demo notification');
    assertSameIds(intList($manifest['confirmed_admin_demo_transactions']['matching_user_notification_ids'] ?? []), [16], 'Admin demo inbox notification');

    $pdo = getDatabase();
    $identity = $pdo->query('SELECT DATABASE() AS db, @@hostname AS host, @@port AS port, @@server_id AS server_id, @@read_only AS read_only')->fetch(PDO::FETCH_ASSOC);
    cleanupRequire(($identity['db'] ?? '') === 'oroconnect_db' && (string) $identity['host'] === 'jennie'
        && (int) $identity['port'] === 3306 && (int) $identity['server_id'] === 1 && (int) $identity['read_only'] === 0,
        'Connected database is not the approved local XAMPP instance.');

    $otherConnections = (int) $pdo->query(
        "SELECT COUNT(*) FROM information_schema.PROCESSLIST
         WHERE DB = DATABASE() AND ID <> CONNECTION_ID()"
    )->fetchColumn();
    if ($otherConnections !== 0) {
        throw new RuntimeException('Other MySQL sessions are connected; cleanup is unsafe.');
    }

    $manifestCurrentCounts = $manifest['current_table_counts'] ?? [];
    $liveCounts = [];
    $tableRows = $pdo->query(
        "SELECT table_name FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name"
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tableRows as $table) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $table)) {
            throw new RuntimeException('Unexpected table name in database metadata.');
        }
        $liveCounts[$table] = countTable($pdo, (string) $table);
    }
    cleanupRequire($liveCounts === $manifestCurrentCounts, 'Current full table counts differ from the approved manifest.');

    $lockStmt = $pdo->prepare('SELECT GET_LOCK(:lock_name, 0)');
    $lockStmt->execute([':lock_name' => CLEANUP_LOCK_NAME]);
    cleanupRequire((int) $lockStmt->fetchColumn() === 1, 'Could not acquire cleanup advisory lock.');
    $lockHeld = true;
    $committed = false;

    try {
        $pdo->beginTransaction();
        foreach ($deleteSets as $table => $targetIds) {
            if (!array_key_exists($table, $expectedCounts)) {
                throw new RuntimeException('Unexpected deletion table in manifest: ' . $table);
            }
            $ids = intList($targetIds);
            assertSameIds(selectIds($pdo, (string) $table, $ids, true), $ids, 'Locked ' . $table);
        }

        $userRows = rowsForIds($pdo, 'users', $approvedUsers);
        cleanupRequire(count($userRows) === 24, 'Target resident account rows changed.');
        foreach ($userRows as $row) {
            cleanupRequire((string) $row['role'] === 'resident', 'Approved user ID is not a resident role.');
        }
        $adminBefore = $pdo->query(
            'SELECT id, role, email, password, verification_status, created_at FROM users WHERE id = 1 FOR UPDATE'
        )->fetch(PDO::FETCH_ASSOC);
        cleanupRequire(is_array($adminBefore) && (string) $adminBefore['role'] === 'admin', 'Admin ID 1 is missing or not an admin.');

        foreach ($manifestCurrentCounts as $table => $expectedCount) {
            cleanupRequire(countTable($pdo, (string) $table) === (int) $expectedCount,
                'Table count changed after lock for ' . $table . '.');
        }

        $actualReviewIds = selectIds($pdo, 'verification_review_logs', intList($manifest['preserve']['verification_review_log_ids']), true);
        assertSameIds($actualReviewIds, intList($manifest['preserve']['verification_review_log_ids']), 'Verification review log');
        $actualAuditIds = selectIds($pdo, 'admin_action_audit_logs', intList($manifest['preserve']['admin_action_audit_log_ids']), true);
        assertSameIds($actualAuditIds, intList($manifest['preserve']['admin_action_audit_log_ids']), 'Admin action audit');
        $reviewParentIds = intList($manifest['preserve']['face_verification_log_ids_required_by_review_audit']);
        assertSameIds(selectIds($pdo, 'face_verification_logs', $reviewParentIds, true), $reviewParentIds, 'Review parent face log');

        $targetUsers = intList($deleteSets['users']);
        $targetResidents = intList($deleteSets['residents']);
        $targetAppointments = intList($deleteSets['appointments']);
        $targetComplaints = intList($deleteSets['complaints']);
        $targetDocuments = intList($deleteSets['document_requests']);
        assertSameIds(
            array_map('intval', $pdo->query('SELECT id FROM appointments WHERE user_id IN (' . implode(',', $targetUsers) . ') OR resident_id IN (' . implode(',', $targetResidents) . ') OR id IN (1,2,3) ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)),
            $targetAppointments,
            'Appointment dependency'
        );
        assertSameIds(
            array_map('intval', $pdo->query('SELECT id FROM complaints WHERE user_id IN (' . implode(',', $targetUsers) . ') OR resident_id IN (' . implode(',', $targetResidents) . ') OR id = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)),
            $targetComplaints,
            'Complaint dependency'
        );
        assertSameIds(
            array_map('intval', $pdo->query('SELECT id FROM document_requests WHERE user_id IN (' . implode(',', $targetUsers) . ') OR resident_id IN (' . implode(',', $targetResidents) . ') ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)),
            $targetDocuments,
            'Document request dependency'
        );

        $targetNotificationIds = intList($deleteSets['notification_logs']);
        $targetNotificationRows = rowsForIds($pdo, 'notification_logs', $targetNotificationIds, 'id, retry_of_id', true);
        $notificationOrder = notificationDeleteOrder($pdo, $targetNotificationIds);
        assertSameIds($notificationOrder, $targetNotificationIds, 'Notification deletion order membership');

        $actualDeleted = [];
        $totalDeleted = 0;
        $order = $manifest['proposed_transaction_delete_order'];
        foreach ($order as $entry) {
            if ($entry === 'notification_logs_retry_descendants_first') {
                $deletedNotifications = 0;
                foreach ($notificationOrder as $notificationId) {
                    $deletedNotifications += deleteExplicitIds($pdo, 'notification_logs', [$notificationId]);
                }
                $actualDeleted['notification_logs'] = $deletedNotifications;
                $totalDeleted += $deletedNotifications;
                continue;
            }
            $table = $entry === 'face_verification_logs_without_review_history'
                ? 'face_verification_logs'
                : (string) $entry;
            $targetIds = intList($deleteSets[$table] ?? []);
            $affected = deleteExplicitIds($pdo, $table, $targetIds);
            cleanupRequire($affected === count($targetIds), 'Affected-row mismatch for ' . $table . '.');
            $actualDeleted[$table] = $affected;
            $totalDeleted += $affected;
        }

        foreach ($expectedCounts as $table => $expectedCount) {
            $actual = (int) ($actualDeleted[$table] ?? 0);
            cleanupRequire($actual === $expectedCount, 'Per-table deletion count mismatch for ' . $table . '.');
        }
        cleanupRequire($totalDeleted === 357, 'Total affected rows are not exactly 357.');

        foreach ($deleteSets as $table => $targetIds) {
            cleanupRequire(selectIds($pdo, (string) $table, intList($targetIds)) === [], 'Deletion targets remain in ' . $table . '.');
        }
        foreach ($manifest['preserve']['verification_review_log_ids'] as $reviewId) {
            cleanupRequire((int) $pdo->query('SELECT COUNT(*) FROM verification_review_logs WHERE id = ' . (int) $reviewId)->fetchColumn() === 1,
                'A verification review audit row was removed.');
        }
        foreach ($manifest['preserve']['admin_action_audit_log_ids'] as $auditId) {
            cleanupRequire((int) $pdo->query('SELECT COUNT(*) FROM admin_action_audit_logs WHERE id = ' . (int) $auditId)->fetchColumn() === 1,
                'An administrative audit row was removed.');
        }
        foreach ($reviewParentIds as $parentId) {
            cleanupRequire((int) $pdo->query('SELECT COUNT(*) FROM face_verification_logs WHERE id = ' . (int) $parentId)->fetchColumn() === 1,
                'A face-verification parent for review history is missing.');
        }

        foreach (intList($manifest['foreign_key_set_null_effects_on_preserved_face_logs']['user_id_cleared_on_face_log_ids']) as $faceId) {
            cleanupRequire($pdo->query('SELECT user_id FROM face_verification_logs WHERE id = ' . $faceId)->fetchColumn() === null,
                'Expected user_id SET NULL did not occur on face log ' . $faceId . '.');
        }
        foreach (intList($manifest['foreign_key_set_null_effects_on_preserved_face_logs']['matched_resident_id_cleared_on_face_log_ids']) as $faceId) {
            cleanupRequire($pdo->query('SELECT matched_resident_id FROM face_verification_logs WHERE id = ' . $faceId)->fetchColumn() === null,
                'Expected matched_resident_id SET NULL did not occur on face log ' . $faceId . '.');
        }

        $actualAfterCounts = tableCounts($pdo);
        cleanupRequire($actualAfterCounts === $manifest['expected_table_counts_after_approved_cleanup'],
            'Post-delete table counts differ from the approved remaining-count manifest.');
        $adminAfter = $pdo->query(
            'SELECT id, role, email, password, verification_status, created_at FROM users WHERE id = 1'
        )->fetch(PDO::FETCH_ASSOC);
        cleanupRequire($adminAfter === $adminBefore, 'Admin ID 1 changed during cleanup.');

        $pdo->commit();
        $committed = true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        if ($lockHeld) {
            $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)')->execute([':lock_name' => CLEANUP_LOCK_NAME]);
        }
    }

    $quarantine = [];
    $quarantineRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'oroconnect_cleanup_quarantine_20261008';
    if (!is_dir($quarantineRoot) && !mkdir($quarantineRoot, 0700, true) && !is_dir($quarantineRoot)) {
        $quarantine[] = ['status' => 'failed', 'reason' => 'could_not_create_quarantine_directory'];
    } else {
        $uploadsRoot = realpath(__DIR__ . '/../uploads');
        $repoRoot = realpath(dirname(__DIR__, 2));
        foreach ($manifest['files_proposed_for_post_commit_quarantine'] as $file) {
            $relativePath = str_replace('\\', '/', trim((string) ($file['path'] ?? '')));
            if (!str_starts_with($relativePath, 'uploads/') || $uploadsRoot === false) {
                $quarantine[] = ['path' => $relativePath, 'status' => 'skipped', 'reason' => 'path_outside_uploads'];
                continue;
            }
            $sourcePath = __DIR__ . '/../' . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            if (is_link($sourcePath) || !is_file($sourcePath)) {
                $quarantine[] = ['path' => $relativePath, 'status' => 'skipped', 'reason' => 'missing_or_symlink'];
                continue;
            }
            $resolvedSource = realpath($sourcePath);
            $uploadsPrefix = rtrim($uploadsRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if ($resolvedSource === false || !str_starts_with(strtolower($resolvedSource), strtolower($uploadsPrefix))) {
                $quarantine[] = ['path' => $relativePath, 'status' => 'skipped', 'reason' => 'resolved_path_outside_uploads'];
                continue;
            }
            if (countFileReferences($pdo, $relativePath) !== 0) {
                $quarantine[] = ['path' => $relativePath, 'status' => 'preserved', 'reason' => 'database_reference_still_exists'];
                continue;
            }
            $quarantineRelative = substr($relativePath, strlen('uploads/'));
            $destination = $quarantineRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $quarantineRelative);
            $destinationDirectory = dirname($destination);
            if (!is_dir($destinationDirectory) && !mkdir($destinationDirectory, 0700, true) && !is_dir($destinationDirectory)) {
                $quarantine[] = ['path' => $relativePath, 'status' => 'failed', 'reason' => 'could_not_create_quarantine_subdirectory'];
                continue;
            }
            $size = (int) filesize($resolvedSource);
            $sha256 = (string) hash_file('sha256', $resolvedSource);
            if (!rename($resolvedSource, $destination)) {
                $quarantine[] = ['path' => $relativePath, 'status' => 'failed', 'reason' => 'move_failed'];
                continue;
            }
            if (!is_file($destination) || (int) filesize($destination) !== $size || hash_file('sha256', $destination) !== $sha256) {
                $quarantine[] = ['path' => $relativePath, 'quarantine_path' => $destination, 'status' => 'failed', 'reason' => 'quarantine_integrity_check_failed'];
                continue;
            }
            $quarantine[] = [
                'path' => $relativePath,
                'quarantine_path' => $destination,
                'size_bytes' => $size,
                'sha256' => $sha256,
                'status' => 'quarantined',
            ];
        }
    }

    $remainingCounts = tableCounts($pdo);
    echo json_encode([
        'status' => 'committed',
        'database' => 'oroconnect_db',
        'total_deleted' => $totalDeleted,
        'deleted_by_table' => $actualDeleted,
        'remaining_counts' => $remainingCounts,
        'preserved_review_log_ids' => intList($manifest['preserve']['verification_review_log_ids']),
        'preserved_admin_audit_log_ids' => intList($manifest['preserve']['admin_action_audit_log_ids']),
        'preserved_face_verification_log_ids' => $reviewParentIds,
        'quarantine_directory' => $quarantineRoot,
        'files' => $quarantine,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;

    return ['deleted' => $actualDeleted, 'total' => $totalDeleted];
}

try {
    executeApprovedCleanup(cleanupArguments($argv));
} catch (Throwable $e) {
    fwrite(STDERR, 'Cleanup stopped: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

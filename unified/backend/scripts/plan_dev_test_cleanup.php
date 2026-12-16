<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/MaintenanceScript.php';
if (!MaintenanceScript::enter(__FILE__, false, true)) {
    return;
}

require_once __DIR__ . '/../config/database.php';

function rows(PDO $pdo, string $sql): array
{
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function ids(array $records): array
{
    return array_values(array_map(static fn (array $row): int => (int) $row['id'], $records));
}

function idList(array $values): string
{
    $values = array_values(array_unique(array_map('intval', $values)));

    return $values === [] ? '0' : implode(',', $values);
}

function recordIds(array $records): array
{
    return array_values(array_map(static fn (array $row): int => (int) $row['id'], $records));
}

function addFileReference(array &$references, mixed $path, string $table, int $rowId, bool $willDelete): void
{
    $path = trim((string) ($path ?? ''));
    if ($path === '') {
        return;
    }
    $path = str_replace('\\', '/', $path);
    $references[$path][] = [
        'table' => $table,
        'id' => $rowId,
        'will_delete' => $willDelete,
    ];
}

function pathIsWithinUploads(string $relativePath, string $uploadRoot): bool
{
    if (!str_starts_with($relativePath, 'uploads/')) {
        return false;
    }
    $fullPath = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR
        . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
    if ($fullPath === false) {
        return false;
    }
    $prefix = rtrim($uploadRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    return str_starts_with(strtolower($fullPath), strtolower($prefix));
}

try {
    $pdo = getDatabase();
    $residentAccounts = rows(
        $pdo,
        "SELECT id, email, phone_number, verification_status, profile_photo
         FROM users WHERE role = 'resident' ORDER BY id"
    );
    $residents = rows(
        $pdo,
        'SELECT id, user_id, record_source, masterlist_status, verification_status, face_image
         FROM residents ORDER BY id'
    );
    $residentAccountIds = ids($residentAccounts);
    $residentIds = ids($residents);
    $accountIdSet = array_fill_keys($residentAccountIds, true);
    $accountIdSql = idList($residentAccountIds);
    $residentIdSql = idList($residentIds);
    $adminAccountIds = ids(rows($pdo, "SELECT id FROM users WHERE role = 'admin' ORDER BY id"));
    $adminAccountIdSql = idList($adminAccountIds);
    $adminDemoAppointmentIdSql = idList(ids(rows($pdo, "SELECT id FROM appointments WHERE user_id IN ({$adminAccountIdSql}) ORDER BY id")));

    $appointments = rows($pdo, "SELECT id FROM appointments WHERE user_id IN ({$accountIdSql}) OR resident_id IN ({$residentIdSql}) ORDER BY id");
    $adminDemoAppointments = rows($pdo, "SELECT id FROM appointments WHERE user_id IN ({$adminAccountIdSql}) ORDER BY id");
    $complaints = rows($pdo, "SELECT id, image FROM complaints WHERE user_id IN ({$accountIdSql}) OR resident_id IN ({$residentIdSql}) ORDER BY id");
    $adminDemoComplaints = rows($pdo, "SELECT id, image FROM complaints WHERE user_id IN ({$adminAccountIdSql}) ORDER BY id");
    $adminDemoComplaintIdSet = array_fill_keys(ids($adminDemoComplaints), true);
    $documents = rows($pdo, "SELECT id FROM document_requests WHERE user_id IN ({$accountIdSql}) OR resident_id IN ({$residentIdSql}) ORDER BY id");
    $documentIds = ids($documents);
    $documentIdSql = idList($documentIds);
    $documentHistory = rows($pdo, "SELECT id, document_request_id FROM document_request_status_log WHERE document_request_id IN ({$documentIdSql}) ORDER BY id");
    $businessDetails = rows($pdo, "SELECT id, document_request_id FROM business_clearance_details WHERE document_request_id IN ({$documentIdSql}) ORDER BY id");

    $faceLogs = rows(
        $pdo,
        "SELECT id, user_id, matched_resident_id, selfie_path, government_id_path
         FROM face_verification_logs
         WHERE user_id IN ({$accountIdSql}) OR matched_resident_id IN ({$residentIdSql})
         ORDER BY id"
    );
    $faceIds = ids($faceLogs);
    $faceIdSql = idList($faceIds);
    $reviewRows = rows($pdo, 'SELECT id, verification_log_id FROM verification_review_logs ORDER BY id');
    $reviewedFaceIds = array_values(array_unique(array_map(
        static fn (array $row): int => (int) $row['verification_log_id'],
        $reviewRows
    )));
    $reviewedFaceIdSet = array_fill_keys($reviewedFaceIds, true);
    $faceLogsForRemoval = array_values(array_filter(
        $faceLogs,
        static fn (array $row): bool => isset($accountIdSet[(int) ($row['user_id'] ?? 0)])
            && !isset($reviewedFaceIdSet[(int) $row['id']])
    ));
    $faceRemovalIdSql = idList(ids($faceLogsForRemoval));
    $faceLogsPreservedForReview = array_values(array_filter(
        $faceLogs,
        static fn (array $row): bool => isset($reviewedFaceIdSet[(int) $row['id']])
    ));
    $faceLogsPreservedForNonTargetOwner = array_values(array_filter(
        $faceLogs,
        static fn (array $row): bool => !isset($accountIdSet[(int) ($row['user_id'] ?? 0)])
            && in_array((int) ($row['matched_resident_id'] ?? 0), $residentIds, true)
    ));
    $faceLogUserSetNullRows = array_values(array_filter(
        $faceLogsPreservedForReview,
        static fn (array $row): bool => isset($accountIdSet[(int) ($row['user_id'] ?? 0)])
    ));
    $faceLogResidentSetNullRows = array_values(array_filter(
        array_merge($faceLogsPreservedForReview, $faceLogsPreservedForNonTargetOwner),
        static fn (array $row): bool => in_array((int) ($row['matched_resident_id'] ?? 0), $residentIds, true)
    ));
    $faceRemovalIdSet = array_fill_keys(ids($faceLogsForRemoval), true);

    $timelines = rows(
        $pdo,
        "SELECT id FROM verification_timelines
         WHERE user_id IN ({$accountIdSql}) OR verification_log_id IN ({$faceRemovalIdSql})
         ORDER BY id"
    );
    $ocrLogs = rows($pdo, "SELECT id, image_path, user_id FROM ocr_logs WHERE user_id IN ({$accountIdSql}) ORDER BY id");
    $registrationSubmissions = rows($pdo, "SELECT id FROM registration_submissions WHERE user_id IN ({$accountIdSql}) ORDER BY id");
    $userNotifications = rows($pdo, "SELECT id FROM user_notifications WHERE user_id IN ({$accountIdSql}) ORDER BY id");
    $scheduledNotifications = rows($pdo, "SELECT id FROM scheduled_notifications WHERE user_id IN ({$accountIdSql}) ORDER BY id");
    $residentOtps = rows($pdo, "SELECT id FROM admin_login_otps WHERE user_id IN ({$accountIdSql}) ORDER BY id");
    $residentAuditRows = rows($pdo, "SELECT id, actor_user_id, target_user_id FROM admin_action_audit_logs WHERE actor_user_id IN ({$accountIdSql}) OR target_user_id IN ({$accountIdSql}) ORDER BY id");

    $contactSet = [];
    $userSubjects = [];
    foreach ($residentAccounts as $account) {
        $email = strtolower(trim((string) ($account['email'] ?? '')));
        $phone = trim((string) ($account['phone_number'] ?? ''));
        if ($email !== '') {
            $contactSet[$email] = true;
            $userSubjects[$email] = true;
        }
        if ($phone !== '') {
            $contactSet[$phone] = true;
            $userSubjects[$phone] = true;
        }
        $userSubjects['user:' . (int) $account['id']] = true;
    }

    $notificationRows = rows($pdo, 'SELECT id, user_id, recipient, retry_of_id FROM notification_logs ORDER BY id');
    $notificationIds = [];
    foreach ($notificationRows as $row) {
        $recipient = strtolower(trim((string) ($row['recipient'] ?? '')));
        if (
            (isset($row['user_id']) && isset($accountIdSet[(int) $row['user_id']]))
            || isset($contactSet[$recipient])
        ) {
            $notificationIds[(int) $row['id']] = true;
        }
    }
    do {
        $changed = false;
        foreach ($notificationRows as $row) {
            $id = (int) $row['id'];
            $retryOf = (int) ($row['retry_of_id'] ?? 0);
            if ($retryOf > 0 && isset($notificationIds[$retryOf]) && !isset($notificationIds[$id])) {
                $notificationIds[$id] = true;
                $changed = true;
            }
        }
    } while ($changed);
    $notificationIds = array_map('intval', array_keys($notificationIds));

    $adminAppointmentNotifications = rows(
        $pdo,
        "SELECT n.id FROM notification_logs n
         WHERE n.user_id IN ({$adminAccountIdSql})
           AND n.template_type = 'appointment_status'
           AND EXISTS (
               SELECT 1 FROM appointments a
               WHERE a.id IN ({$adminDemoAppointmentIdSql})
                 AND a.user_id = n.user_id
                 AND n.message LIKE CONCAT(
                     '%Your appointment on ', DATE_FORMAT(a.appointment_date, '%Y-%m-%d'),
                     ' at ', TIME_FORMAT(a.start_time, '%H:%i:%s'),
                     ' is now ', a.status, '.%'
                 )
           )
         ORDER BY n.id"
    );
    $adminAppointmentUserNotifications = rows(
        $pdo,
        "SELECT n.id FROM user_notifications n
         WHERE n.user_id IN ({$adminAccountIdSql})
           AND n.title = 'Appointment update'
           AND EXISTS (
               SELECT 1 FROM appointments a
               WHERE a.id IN ({$adminDemoAppointmentIdSql})
                 AND a.user_id = n.user_id
                 AND n.message LIKE CONCAT(
                     '%Your appointment on ', DATE_FORMAT(a.appointment_date, '%Y-%m-%d'),
                     ' at ', TIME_FORMAT(a.start_time, '%H:%i:%s'),
                     ' is now ', a.status, '.%'
                 )
           )
         ORDER BY n.id"
    );
        $userNotificationIds = array_values(array_unique(array_merge(ids($userNotifications), ids($adminAppointmentUserNotifications))));
    $notificationIds = array_values(array_unique(array_merge($notificationIds, ids($adminAppointmentNotifications))));

    $rateLimitRows = rows($pdo, 'SELECT id, scope, subject_key FROM rate_limit_events ORDER BY id');
    $rateLimitIds = [];
    foreach ($rateLimitRows as $row) {
        if (isset($userSubjects[strtolower(trim((string) $row['subject_key']))])) {
            $rateLimitIds[] = (int) $row['id'];
        }
    }

    $allFileReferences = [];
    foreach (rows($pdo, 'SELECT id, user_id, selfie_path, government_id_path FROM face_verification_logs') as $row) {
        $isTarget = isset($accountIdSet[(int) ($row['user_id'] ?? 0)]);
        $willDelete = $isTarget && isset($faceRemovalIdSet[(int) $row['id']]);
        addFileReference($allFileReferences, $row['selfie_path'], 'face_verification_logs.selfie_path', (int) $row['id'], $willDelete);
        addFileReference($allFileReferences, $row['government_id_path'], 'face_verification_logs.government_id_path', (int) $row['id'], $willDelete);
    }
    foreach (rows($pdo, 'SELECT id, user_id, image_path FROM ocr_logs') as $row) {
        addFileReference($allFileReferences, $row['image_path'], 'ocr_logs.image_path', (int) $row['id'], isset($accountIdSet[(int) ($row['user_id'] ?? 0)]));
    }
    foreach (rows($pdo, 'SELECT id, user_id, resident_id, image FROM complaints') as $row) {
        $isTarget = isset($accountIdSet[(int) ($row['user_id'] ?? 0)])
            || in_array((int) ($row['resident_id'] ?? 0), $residentIds, true)
            || isset($adminDemoComplaintIdSet[(int) $row['id']]);
        addFileReference($allFileReferences, $row['image'], 'complaints.image', (int) $row['id'], $isTarget);
    }
    foreach (rows($pdo, 'SELECT id, role, profile_photo FROM users') as $row) {
        addFileReference($allFileReferences, $row['profile_photo'], 'users.profile_photo', (int) $row['id'], $row['role'] === 'resident');
    }
    foreach (rows($pdo, 'SELECT id, face_image FROM residents') as $row) {
        addFileReference($allFileReferences, $row['face_image'], 'residents.face_image', (int) $row['id'], true);
    }

    $uploadRoot = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads');
    $fileCandidates = [];
    $fileRefsPreserved = [];
    foreach ($allFileReferences as $path => $references) {
        $targetReferences = array_values(array_filter($references, static fn (array $ref): bool => $ref['will_delete']));
        if ($targetReferences === []) {
            continue;
        }
        $survivingReferences = array_values(array_filter($references, static fn (array $ref): bool => !$ref['will_delete']));
        $withinUploads = $uploadRoot !== false && pathIsWithinUploads($path, $uploadRoot);
        if ($survivingReferences === [] && $withinUploads) {
            $fileCandidates[] = [
                'path' => $path,
                'exists' => is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path)),
                'referencing_rows' => $targetReferences,
                'recommended_handling' => 'quarantine_after_database_commit_and_reference_recheck',
            ];
        } else {
            $fileRefsPreserved[] = [
                'path' => $path,
                'reason' => $survivingReferences !== [] ? 'surviving_database_reference' : 'outside_uploads_or_unresolvable_path',
                'surviving_references' => $survivingReferences,
            ];
        }
    }

    $referencedPaths = array_fill_keys(array_keys($allFileReferences), true);
    $unreferencedFiles = [];
    if ($uploadRoot !== false) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploadRoot, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file->isFile() || in_array($file->getFilename(), ['.htaccess', '.gitkeep'], true)) {
                continue;
            }
            $relative = 'uploads/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($uploadRoot) + 1));
            if (!isset($referencedPaths[$relative])) {
                $unreferencedFiles[] = [
                    'path' => $relative,
                    'bytes' => $file->getSize(),
                    'handling' => 'manual_attribution_required',
                ];
            }
        }
    }

    $allTables = rows($pdo, "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name");
    $tableCounts = [];
    foreach ($allTables as $table) {
        $name = (string) $table['table_name'];
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
            continue;
        }
        $tableCounts[$name] = (int) $pdo->query('SELECT COUNT(*) FROM `' . $name . '`')->fetchColumn();
    }

    $adminDemoAppointmentIds = ids($adminDemoAppointments);
    $adminDemoComplaintIds = ids($adminDemoComplaints);
    $deleteCandidates = [
        'appointments' => array_values(array_unique(array_merge(ids($appointments), $adminDemoAppointmentIds))),
        'business_clearance_details' => ids($businessDetails),
        'complaints' => array_values(array_unique(array_merge(ids($complaints), $adminDemoComplaintIds))),
        'document_request_status_log' => ids($documentHistory),
        'document_requests' => ids($documents),
        'face_verification_logs' => ids($faceLogsForRemoval),
        'admin_login_otps' => ids($residentOtps),
        'notification_logs' => $notificationIds,
        'ocr_logs' => ids($ocrLogs),
        'rate_limit_events' => $rateLimitIds,
        'registration_submissions' => ids($registrationSubmissions),
        'residents' => $residentIds,
        'scheduled_notifications' => ids($scheduledNotifications),
        'user_notifications' => $userNotificationIds,
        'users' => $residentAccountIds,
        'verification_timelines' => ids($timelines),
    ];
    $deleteCounts = [];
    $expectedAfter = $tableCounts;
    foreach ($deleteCandidates as $table => $targetIds) {
        $deleteCounts[$table] = count($targetIds);
        $expectedAfter[$table] = max(0, ($tableCounts[$table] ?? 0) - count($targetIds));
    }
    foreach (['admin_action_audit_logs', 'verification_review_logs'] as $preservedTable) {
        $deleteCounts[$preservedTable] = 0;
    }
    $report = [
        'mode' => 'dry_run_only',
        'database_write_performed' => false,
        'backup_created' => false,
        'scope_basis' => 'all resident-role accounts and all resident profiles; user confirmed this is a local development database with no actual residents',
        'target_account_ids' => $residentAccountIds,
        'target_resident_ids' => $residentIds,
        'delete_candidate_ids_by_table' => $deleteCandidates,
        'preserve' => [
            'admin_accounts' => rows($pdo, "SELECT id FROM users WHERE role = 'admin' ORDER BY id"),
            'admin_action_audit_log_ids' => ids(rows($pdo, 'SELECT id FROM admin_action_audit_logs ORDER BY id')),
            'admin_action_audit_rows_referencing_target_accounts' => ids($residentAuditRows),
            'verification_review_log_ids' => ids($reviewRows),
            'face_verification_log_ids_required_by_review_audit' => $reviewedFaceIds,
            'resident_face_log_ids_preserved_for_review_audit' => ids($faceLogsPreservedForReview),
            'face_verification_logs_preserved_for_non_target_owner' => ids($faceLogsPreservedForNonTargetOwner),
            'configuration_table_counts' => array_intersect_key($tableCounts, array_flip([
                'announcements', 'appointment_announcements', 'appointment_settings', 'document_types',
            ])),
        ],
        'confirmed_admin_demo_transactions' => [
            'appointment_ids' => $adminDemoAppointmentIds,
            'complaint_ids' => $adminDemoComplaintIds,
            'matching_notification_log_ids' => ids($adminAppointmentNotifications),
            'matching_user_notification_ids' => ids($adminAppointmentUserNotifications),
            'evidence' => 'all three admin appointments and the sample complaint were created together on 2026-05-17; appointment update messages match appointment ID 2 cancellation date/time/status exactly',
        ],
        'foreign_key_set_null_effects_on_preserved_face_logs' => [
            'user_id_cleared_on_face_log_ids' => ids($faceLogUserSetNullRows),
            'matched_resident_id_cleared_on_face_log_ids' => ids($faceLogResidentSetNullRows),
        ],
        'rows_that_require_confirmation' => [
            'rate_limit_ip_or_unattributable_ocr_events_preserved' => array_values(array_map(
                static fn (array $row): int => (int) $row['id'],
                array_filter($rateLimitRows, static fn (array $row): bool => !in_array((int) $row['id'], $rateLimitIds, true))
            )),
            'unreferenced_upload_files' => $unreferencedFiles,
        ],
        'preserved_file_references_for_review_audit_or_other_records' => $fileRefsPreserved,
        'files_proposed_for_post_commit_quarantine' => $fileCandidates,
        'current_table_counts' => $tableCounts,
        'proposed_database_delete_counts' => $deleteCounts,
        'proposed_transaction_delete_order' => [
            'document_request_status_log',
            'business_clearance_details',
            'document_requests',
            'appointments',
            'complaints',
            'user_notifications',
            'scheduled_notifications',
            'registration_submissions',
            'ocr_logs',
            'notification_logs_retry_descendants_first',
            'verification_timelines',
            'face_verification_logs_without_review_history',
            'rate_limit_events',
            'residents',
            'users',
        ],
        'precommit_row_count_assertions' => $deleteCounts,
        'expected_table_counts_after_approved_cleanup' => $expectedAfter,
        'notes' => [
            'No SQL mutation statements are issued by this planner.',
            'All verification_review_logs and admin_action_audit_logs are preserved.',
            'Face verification logs referenced by review audit rows are retained as FK parents.',
            'Only files whose every database reference belongs to a planned removable row are proposed for post-commit quarantine.',
            'A fresh full backup is mandatory immediately before any approved deletion; no backup is created in dry-run mode.',
        ],
    ];

    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Cleanup plan stopped safely: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

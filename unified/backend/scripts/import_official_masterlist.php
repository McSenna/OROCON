<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/MaintenanceScript.php';
if (!MaintenanceScript::enter(__FILE__, in_array('--apply', $_SERVER['argv'] ?? [], true))) {
    return;
}
require_once __DIR__ . '/../services/OfficialMasterlistImportService.php';

/** @return array<string, string|bool> */
function importOptions(array $arguments): array
{
    $options = ['apply' => false, 'confirmed' => false, 'input' => ''];
    for ($index = 1; $index < count($arguments); $index++) {
        $argument = $arguments[$index];
        if ($argument === '--apply') {
            $options['apply'] = true;
        } elseif ($argument === '--confirm-live-import') {
            $options['confirmed'] = true;
        } elseif ($argument === '--input' && isset($arguments[$index + 1])) {
            $options['input'] = $arguments[++$index];
        } elseif ($argument !== '--dry-run') {
            throw new InvalidArgumentException('Unknown or incomplete option: ' . $argument);
        }
    }

    return $options;
}

/** @return list<array<string, mixed>> */
function readImportRows(string $path): array
{
    if ($path === '' || !is_file($path) || !is_readable($path)) {
        throw new RuntimeException('A readable --input JSON file is required.');
    }
    $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($decoded) || !array_is_list($decoded)) {
        throw new RuntimeException('Input must be a JSON list of worksheet rows.');
    }

    return $decoded;
}

/** @return list<array<string, mixed>> */
function loadResidentSnapshot(PDO $pdo, bool $forUpdate = false): array
{
    $sql = 'SELECT id, user_id, first_name, middle_name, last_name, suffix, purok,
                   record_source, masterlist_status FROM residents ORDER BY id';
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }

    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Create and verify a complete pre-import database dump before any import write.
 *
 * @return array{path:string, bytes:int, sha256:string}
 */
function createVerifiedDatabaseBackup(): array
{
    $target = MaintenanceScript::target(MaintenanceScript::environment());
    $dumpExecutable = getenv('OROCONNECT_MYSQLDUMP') ?: 'C:\\xampp\\mysql\\bin\\mysqldump.exe';
    if (!is_file($dumpExecutable)) {
        throw new RuntimeException('mysqldump was not found; refusing to apply import.');
    }

    $backupPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR
        . 'oroconnect_func_test_pre_masterlist_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.sql';
    $command = [
        $dumpExecutable,
        '--no-defaults',
        '--protocol=TCP',
        '--host=127.0.0.1',
        '--port=3307',
        '--user=' . $target['user'],
        '--single-transaction',
        '--routines',
        '--triggers',
        '--events',
        '--databases',
        'oroconnect_func_test',
    ];
    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['file', $backupPath, 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, null, array_merge(getenv(), ['MYSQL_PWD' => $target['pass']]));
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start mysqldump; refusing to apply import.');
    }
    fclose($pipes[0]);
    $errorOutput = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    $bytes = is_file($backupPath) ? (int) filesize($backupPath) : 0;
    $contents = $bytes > 0 ? (string) file_get_contents($backupPath, false, null, 0, 1048576) : '';
    if (
        $exitCode !== 0
        || $bytes < 1024
        || !str_contains($contents, 'oroconnect_func_test')
        || !str_contains($contents, 'CREATE TABLE')
    ) {
        throw new RuntimeException(
            'Database backup could not be verified; refusing to apply import.'
        );
    }

    return [
        'path' => $backupPath,
        'bytes' => $bytes,
        'sha256' => (string) hash_file('sha256', $backupPath),
    ];
}

/** @param array<string, mixed> $plan
 * @return array<string, mixed>
 */
function buildImportReport(array $plan, int $sourceRows, bool $dryRun, ?array $backup = null, ?int $applied = null): array
{
    $reviewRows = [];
    foreach ($plan['review_required'] as $item) {
        foreach ($item['source_rows'] ?? [] as $row) {
            $reviewRows[(int) $row] = true;
        }
    }

    $skipReasons = [];
    foreach ($plan['skips'] as $item) {
        $reason = (string) ($item['reason'] ?? 'unknown');
        $skipReasons[$reason] = ($skipReasons[$reason] ?? 0) + count($item['source_rows'] ?? []);
    }

    $reviewReasons = [];
    foreach ($plan['review_required'] as $item) {
        $reason = (string) ($item['reason'] ?? 'unknown');
        $reviewReasons[$reason] = ($reviewReasons[$reason] ?? 0) + 1;
    }

    return [
        'mode' => $dryRun ? 'dry_run' : 'applied',
        'database_write_performed' => !$dryRun,
        'source_rows' => $sourceRows,
        'proposed_insert_count' => count($plan['proposed_inserts']),
        'applied_insert_count' => $applied,
        'skip_count' => array_sum($skipReasons),
        'skip_reasons' => $skipReasons,
        'review_required_group_count' => count($plan['review_required']),
        'review_required_row_count' => count($reviewRows),
        'review_reasons' => $reviewReasons,
        'review_groups' => $plan['review_required'],
        'backup' => $backup,
    ];
}

try {
    $options = importOptions($argv);
    if ($options['apply'] && !$options['confirmed']) {
        throw new RuntimeException('Live import requires both --apply and --confirm-live-import.');
    }

    $sourceRows = readImportRows((string) $options['input']);
    $pdo = MaintenanceScript::database();
    $plan = OfficialMasterlistImportService::plan($sourceRows, loadResidentSnapshot($pdo));
    $dryRun = !$options['apply'];
    $backup = null;
    $applied = null;

    if ($dryRun) {
        echo json_encode(
            buildImportReport($plan, count($sourceRows), true),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . PHP_EOL;
        exit(0);
    }

    $backup = createVerifiedDatabaseBackup();
    if (!OfficialMasterlistImportService::acquireImportLock($pdo)) {
        throw new RuntimeException('Another official masterlist import is running; no rows were changed.');
    }

    try {
        $pdo->beginTransaction();
        $lockedPlan = OfficialMasterlistImportService::plan($sourceRows, loadResidentSnapshot($pdo, true));
        $applied = OfficialMasterlistImportService::insert($pdo, $lockedPlan['proposed_inserts']);
        $pdo->commit();
        $plan = $lockedPlan;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        OfficialMasterlistImportService::releaseImportLock($pdo);
    }

    echo json_encode(
        buildImportReport($plan, count($sourceRows), false, $backup, $applied),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Import stopped safely: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
